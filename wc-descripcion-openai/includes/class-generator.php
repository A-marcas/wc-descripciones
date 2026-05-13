<?php

if (!defined('ABSPATH')) {
    exit;
}

final class WC_OpenAI_Product_Generator
{
    const META_GENERATED = '_wc_openai_description_generated';
    const META_ERROR = '_wc_openai_description_error';
    const META_ERROR_AT = '_wc_openai_description_error_at';
    const META_LAST_RUN = '_wc_openai_description_last_run';
    const META_PENDING = '_wc_openai_description_pending';
    const ACTION_GENERATE = 'wc_openai_product_generate_async';

    public static function init(): void
    {
        add_action('transition_post_status', array(__CLASS__, 'on_transition_publish'), 5, 3);
        add_action('transition_post_status', array(__CLASS__, 'block_publish_without_image'), 25, 3);
        add_action('save_post_product', array(__CLASS__, 'on_save_new'), 99, 3);
        add_action('woocommerce_rest_insert_product_object', array(__CLASS__, 'on_rest_insert'), 99, 3);
        add_action('wc_openai_product_generate_if_new', array(__CLASS__, 'manual_action'), 10, 1);
        add_action(self::ACTION_GENERATE, array(__CLASS__, 'run_generation'), 10, 2);
    }

    public static function has_featured_image(int $post_id): bool
    {
        return (bool) get_post_thumbnail_id($post_id);
    }

    public static function require_image_to_publish(): bool
    {
        return (bool) apply_filters('wc_openai_product_require_image_to_publish', true);
    }

    public static function block_publish_without_image(string $new_status, string $old_status, WP_Post $post): void
    {
        if (!self::require_image_to_publish()) {
            return;
        }
        if ($new_status !== 'publish' || $post->post_type !== 'product') {
            return;
        }
        if (self::has_featured_image($post->ID)) {
            return;
        }

        remove_action('transition_post_status', array(__CLASS__, 'block_publish_without_image'), 25);
        wp_update_post(array('ID' => $post->ID, 'post_status' => 'draft'));
        add_action('transition_post_status', array(__CLASS__, 'block_publish_without_image'), 25, 3);

        set_transient('wc_openai_product_publish_blocked_' . (string) get_current_user_id(), '1', 120);
    }

    public static function on_transition_publish(string $new_status, string $old_status, WP_Post $post): void
    {
        if ($new_status !== 'publish' || $post->post_type !== 'product') {
            return;
        }
        if (!apply_filters('wc_openai_product_generate_on_publish', true, $post)) {
            return;
        }
        if (!self::has_featured_image($post->ID)) {
            return;
        }
        if (get_post_meta($post->ID, self::META_GENERATED, true)) {
            return;
        }

        self::enqueue_generation($post->ID, false);
    }

    public static function on_save_new(int $post_id, WP_Post $post, bool $update): void
    {
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }
        if (wp_is_post_revision($post_id) || $update) {
            return;
        }
        if (!apply_filters('wc_openai_product_generate_on_first_save', false, $post)) {
            return;
        }

        self::enqueue_generation($post_id, false);
    }

    public static function on_rest_insert($product, $request, $creating): void
    {
        if (!$creating || !$product instanceof WC_Product) {
            return;
        }
        if (!apply_filters('wc_openai_product_generate_on_rest_create', false, $product, $request)) {
            return;
        }

        self::enqueue_generation((int) $product->get_id(), false);
    }

    public static function manual_action(int $post_id): void
    {
        self::enqueue_generation($post_id, false);
    }

    public static function enqueue_generation(int $post_id, bool $force = false): void
    {
        update_post_meta($post_id, self::META_PENDING, '1');

        if (function_exists('as_enqueue_async_action')) {
            as_enqueue_async_action(self::ACTION_GENERATE, array($post_id, $force), 'wc-descripcion-openai');
            return;
        }

        self::run_generation($post_id, $force);
    }

    public static function run_generation(int $post_id, bool $force = false): void
    {
        if (!class_exists('WooCommerce') || !function_exists('wc_get_product')) {
            return;
        }

        static $lock = array();
        if (!empty($lock[$post_id])) {
            return;
        }

        if (!$force && get_post_meta($post_id, self::META_GENERATED, true)) {
            delete_post_meta($post_id, self::META_PENDING);
            return;
        }

        $product = wc_get_product($post_id);
        if (!$product instanceof WC_Product) {
            delete_post_meta($post_id, self::META_PENDING);
            return;
        }

        $post = get_post($post_id);
        if (!$post instanceof WP_Post || $post->post_type !== 'product') {
            delete_post_meta($post_id, self::META_PENDING);
            return;
        }

        if (!$force && trim(wp_strip_all_tags((string) $post->post_content)) !== '') {
            self::save_error($post_id, 'El producto ya tenia descripcion. No se sobrescribio automaticamente.');
            delete_post_meta($post_id, self::META_PENDING);
            return;
        }

        if (!apply_filters('wc_openai_product_should_generate', true, $post_id, $product, $post, $force)) {
            delete_post_meta($post_id, self::META_PENDING);
            return;
        }

        $ctx = WC_OpenAI_Product_Context::get($post_id, $product);
        if (!WC_OpenAI_Product_Context::ready($ctx)) {
            self::save_error($post_id, 'Faltan datos minimos: nombre y al menos SKU, numero de parte o codigo de barras.');
            delete_post_meta($post_id, self::META_PENDING);
            return;
        }

        $api_key = WC_OpenAI_Product_API_Key::get();
        if ($api_key === '') {
            self::save_error($post_id, 'Falta la API key de OpenAI.');
            delete_post_meta($post_id, self::META_PENDING);
            return;
        }

        $lock[$post_id] = true;
        $html = WC_OpenAI_Product_Client::request_description($api_key, $ctx, $post_id);

        if (is_wp_error($html)) {
            unset($lock[$post_id]);
            self::save_error($post_id, $html->get_error_message());
            delete_post_meta($post_id, self::META_PENDING);
            return;
        }

        $safe_html = wp_kses_post((string) $html);
        if (trim(wp_strip_all_tags($safe_html)) === '') {
            unset($lock[$post_id]);
            self::save_error($post_id, 'La respuesta quedo vacia despues de sanitizar HTML.');
            delete_post_meta($post_id, self::META_PENDING);
            return;
        }

        remove_action('save_post_product', array(__CLASS__, 'on_save_new'), 99);
        remove_action('transition_post_status', array(__CLASS__, 'on_transition_publish'), 5);

        wp_update_post(array('ID' => $post_id, 'post_content' => $safe_html));

        add_action('save_post_product', array(__CLASS__, 'on_save_new'), 99, 3);
        add_action('transition_post_status', array(__CLASS__, 'on_transition_publish'), 5, 3);

        update_post_meta($post_id, self::META_GENERATED, '1');
        update_post_meta($post_id, self::META_LAST_RUN, current_time('mysql'));
        delete_post_meta($post_id, self::META_ERROR);
        delete_post_meta($post_id, self::META_ERROR_AT);
        delete_post_meta($post_id, self::META_PENDING);

        unset($lock[$post_id]);
    }

    public static function save_error(int $post_id, string $message): void
    {
        update_post_meta($post_id, self::META_ERROR, sanitize_text_field($message));
        update_post_meta($post_id, self::META_ERROR_AT, current_time('mysql'));
    }

    public static function reset_generated_flag(int $post_id): void
    {
        delete_post_meta($post_id, self::META_GENERATED);
    }
}

