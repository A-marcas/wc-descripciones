<?php

if (!defined('ABSPATH')) {
    exit;
}

final class WC_OpenAI_Product_Admin
{
    public static function init(): void
    {
        add_action('admin_menu', array(__CLASS__, 'add_settings_page'));
        add_action('admin_init', array(__CLASS__, 'register_settings'));
        add_action('admin_notices', array(__CLASS__, 'notice_publish_blocked'));
        add_action('admin_notices', array(__CLASS__, 'notice_missing_api_key'));
        add_action('add_meta_boxes_product', array(__CLASS__, 'add_meta_box'));
        add_action('admin_post_wc_openai_product_generate', array(__CLASS__, 'handle_generate'));
        add_action('admin_post_wc_openai_product_reset', array(__CLASS__, 'handle_reset'));
    }

    public static function add_settings_page(): void
    {
        add_submenu_page(
            'woocommerce',
            'OpenAI Descripciones',
            'OpenAI Descripciones',
            'manage_woocommerce',
            'wc-openai-product-settings',
            array(__CLASS__, 'render_settings_page')
        );
    }

    public static function register_settings(): void
    {
        register_setting(
            WC_OpenAI_Product_Settings::OPTION_GROUP,
            WC_OpenAI_Product_Settings::OPTION_PROVIDER,
            array('type' => 'string', 'sanitize_callback' => 'sanitize_key', 'default' => 'openai')
        );
        register_setting(
            WC_OpenAI_Product_Settings::OPTION_GROUP,
            WC_OpenAI_Product_Settings::OPTION_ENDPOINT,
            array('type' => 'string', 'sanitize_callback' => 'esc_url_raw', 'default' => 'https://api.openai.com/v1/chat/completions')
        );
        register_setting(
            WC_OpenAI_Product_Settings::OPTION_GROUP,
            WC_OpenAI_Product_Settings::OPTION_MODEL,
            array('type' => 'string', 'sanitize_callback' => 'sanitize_text_field', 'default' => 'gpt-4o-mini')
        );
        register_setting(
            WC_OpenAI_Product_Settings::OPTION_GROUP,
            WC_OpenAI_Product_Settings::OPTION_MAX_CHARS,
            array('type' => 'integer', 'sanitize_callback' => array(__CLASS__, 'sanitize_max_chars'), 'default' => 1800)
        );
        register_setting(
            WC_OpenAI_Product_Settings::OPTION_GROUP,
            WC_OpenAI_Product_Settings::OPTION_OUTPUT_MODE,
            array('type' => 'string', 'sanitize_callback' => array(__CLASS__, 'sanitize_output_mode'), 'default' => 'html_inline_css')
        );
        register_setting(
            WC_OpenAI_Product_Settings::OPTION_GROUP,
            WC_OpenAI_Product_Settings::OPTION_API_KEY,
            array('type' => 'string', 'sanitize_callback' => array(__CLASS__, 'sanitize_api_key'), 'default' => '')
        );
    }

    public static function sanitize_max_chars($value): int
    {
        $value = absint($value);
        if ($value < 500) {
            return 500;
        }
        if ($value > 8000) {
            return 8000;
        }

        return $value;
    }

    public static function sanitize_output_mode($value): string
    {
        $value = sanitize_key((string) $value);

        return in_array($value, array('html_inline_css', 'html_no_css'), true) ? $value : 'html_inline_css';
    }

    public static function sanitize_api_key($value): string
    {
        if (isset($_POST['wc_openai_product_delete_api_key'])) {
            return '';
        }

        $value = is_string($value) ? trim($value) : '';
        if ($value === '') {
            return WC_OpenAI_Product_Settings::api_key_from_db();
        }

        return sanitize_text_field($value);
    }

    public static function render_settings_page(): void
    {
        if (!current_user_can('manage_woocommerce')) {
            wp_die(esc_html('No tienes permisos para configurar este plugin.'));
        }

        $api_saved = WC_OpenAI_Product_Settings::api_key_from_db() !== '';
        $provider = WC_OpenAI_Product_Settings::provider();
        $endpoint = WC_OpenAI_Product_Settings::endpoint();
        $model = WC_OpenAI_Product_Settings::model();
        $max_chars = WC_OpenAI_Product_Settings::max_chars();
        $output_mode = WC_OpenAI_Product_Settings::output_mode();

        echo '<div class="wrap">';
        echo '<h1>' . esc_html('OpenAI Descripciones WooCommerce') . '</h1>';
        echo '<form method="post" action="options.php">';
        settings_fields(WC_OpenAI_Product_Settings::OPTION_GROUP);

        echo '<table class="form-table" role="presentation"><tbody>';

        echo '<tr><th scope="row"><label for="wc_openai_product_api_key">' . esc_html('API key') . '</label></th><td>';
        echo '<input type="password" id="wc_openai_product_api_key" name="' . esc_attr(WC_OpenAI_Product_Settings::OPTION_API_KEY) . '" value="" class="regular-text" autocomplete="new-password" placeholder="' . esc_attr($api_saved ? 'API key guardada. Deja vacio para conservarla.' : 'Pega aqui tu API key') . '">';
        echo '<p class="description">' . esc_html($api_saved ? 'Hay una API key guardada. Por seguridad no se muestra completa.' : 'La API key se guarda en la base de datos de WordPress. Usa HTTPS y limita usuarios administradores.') . '</p>';
        if ($api_saved) {
            echo '<label><input type="checkbox" name="wc_openai_product_delete_api_key" value="1"> ' . esc_html('Eliminar API key guardada') . '</label>';
        }
        echo '</td></tr>';

        echo '<tr><th scope="row"><label for="wc_openai_product_provider">' . esc_html('Proveedor') . '</label></th><td>';
        echo '<select id="wc_openai_product_provider" name="' . esc_attr(WC_OpenAI_Product_Settings::OPTION_PROVIDER) . '">';
        $providers = array(
            'openai' => 'OpenAI',
            'deepseek' => 'DeepSeek / compatible OpenAI',
            'custom' => 'Endpoint compatible personalizado',
            'future' => 'Claude/Gemini futuro adaptador',
        );
        foreach ($providers as $key => $label) {
            echo '<option value="' . esc_attr($key) . '"' . selected($provider, $key, false) . '>' . esc_html($label) . '</option>';
        }
        echo '</select>';
        echo '<p class="description">' . esc_html('La version actual usa formato Chat Completions compatible con OpenAI. DeepSeek y otros endpoints compatibles pueden funcionar cambiando endpoint y modelo. Claude/Gemini requieren adaptador si no ofrecen compatibilidad OpenAI.') . '</p>';
        echo '</td></tr>';

        echo '<tr><th scope="row"><label for="wc_openai_product_endpoint">' . esc_html('Endpoint') . '</label></th><td>';
        echo '<input type="url" id="wc_openai_product_endpoint" name="' . esc_attr(WC_OpenAI_Product_Settings::OPTION_ENDPOINT) . '" value="' . esc_attr($endpoint) . '" class="large-text">';
        echo '<p class="description">' . esc_html('OpenAI por defecto: https://api.openai.com/v1/chat/completions') . '</p>';
        echo '</td></tr>';

        echo '<tr><th scope="row"><label for="wc_openai_product_model_option">' . esc_html('Modelo') . '</label></th><td>';
        echo '<input type="text" id="wc_openai_product_model_option" name="' . esc_attr(WC_OpenAI_Product_Settings::OPTION_MODEL) . '" value="' . esc_attr($model) . '" class="regular-text">';
        echo '<p class="description">' . esc_html('Ejemplos: gpt-4o-mini, gpt-4o, deepseek-chat.') . '</p>';
        echo '</td></tr>';

        echo '<tr><th scope="row"><label for="wc_openai_product_max_chars">' . esc_html('Limite de caracteres') . '</label></th><td>';
        echo '<input type="number" min="500" max="8000" step="100" id="wc_openai_product_max_chars" name="' . esc_attr(WC_OpenAI_Product_Settings::OPTION_MAX_CHARS) . '" value="' . esc_attr((string) $max_chars) . '" class="small-text">';
        echo '<p class="description">' . esc_html('Limite aproximado de caracteres visibles en la descripcion generada. Rango permitido: 500 a 8000.') . '</p>';
        echo '</td></tr>';

        echo '<tr><th scope="row">' . esc_html('Salida HTML/CSS') . '</th><td>';
        echo '<label><input type="radio" name="' . esc_attr(WC_OpenAI_Product_Settings::OPTION_OUTPUT_MODE) . '" value="html_inline_css"' . checked($output_mode, 'html_inline_css', false) . '> ' . esc_html('HTML limpio con CSS inline minimo para justificar parrafos') . '</label><br>';
        echo '<label><input type="radio" name="' . esc_attr(WC_OpenAI_Product_Settings::OPTION_OUTPUT_MODE) . '" value="html_no_css"' . checked($output_mode, 'html_no_css', false) . '> ' . esc_html('HTML limpio sin CSS inline') . '</label>';
        echo '</td></tr>';

        echo '</tbody></table>';
        submit_button('Guardar ajustes');
        echo '</form>';
        echo '</div>';
    }

    public static function notice_publish_blocked(): void
    {
        $uid = (string) get_current_user_id();
        if ($uid === '0' || !get_transient('wc_openai_product_publish_blocked_' . $uid)) {
            return;
        }
        delete_transient('wc_openai_product_publish_blocked_' . $uid);

        echo '<div class="notice notice-warning is-dismissible"><p>';
        echo esc_html('Este producto no se publico porque falta la imagen destacada. Sube una imagen y vuelve a publicar.');
        echo '</p></div>';
    }

    public static function notice_missing_api_key(): void
    {
        if (!current_user_can('manage_options') || !class_exists('WooCommerce')) {
            return;
        }
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (!$screen || $screen->post_type !== 'product') {
            return;
        }
        if (WC_OpenAI_Product_API_Key::get() !== '') {
            return;
        }

        echo '<div class="notice notice-error"><p>';
        echo esc_html('WC Descripcion OpenAI: falta la API key. Configura OPENAI_WC_PRODUCT_KEY como variable de entorno o define OPENAI_WC_PRODUCT_KEY en wp-config.php. Por seguridad, la opcion de base de datos esta desactivada por defecto.');
        echo '</p></div>';
    }

    public static function add_meta_box(): void
    {
        add_meta_box(
            'wc-openai-product-box',
            'Descripcion OpenAI',
            array(__CLASS__, 'render_meta_box'),
            'product',
            'side',
            'default'
        );
    }

    public static function render_meta_box(WP_Post $post): void
    {
        $generated = get_post_meta($post->ID, WC_OpenAI_Product_Generator::META_GENERATED, true);
        $pending = get_post_meta($post->ID, WC_OpenAI_Product_Generator::META_PENDING, true);
        $error = get_post_meta($post->ID, WC_OpenAI_Product_Generator::META_ERROR, true);
        $error_at = get_post_meta($post->ID, WC_OpenAI_Product_Generator::META_ERROR_AT, true);
        $last_run = get_post_meta($post->ID, WC_OpenAI_Product_Generator::META_LAST_RUN, true);
        $api_source = WC_OpenAI_Product_API_Key::source_label();

        echo '<p><strong>Estado:</strong> ';
        if ($pending) {
            echo esc_html('pendiente/en cola');
        } elseif ($generated) {
            echo esc_html('generada');
        } else {
            echo esc_html('sin generar');
        }
        echo '</p>';

        if ($last_run) {
            echo '<p><strong>Ultima generacion:</strong><br>' . esc_html((string) $last_run) . '</p>';
        }
        if ($api_source !== '') {
            echo '<p><strong>API key:</strong><br>' . esc_html($api_source) . '</p>';
        }
        if ($error) {
            echo '<p style="color:#b32d2e;"><strong>Error:</strong><br>' . esc_html((string) $error) . '</p>';
            if ($error_at) {
                echo '<p><small>' . esc_html((string) $error_at) . '</small></p>';
            }
        }

        $generate_url = wp_nonce_url(
            admin_url('admin-post.php?action=wc_openai_product_generate&post_id=' . (string) $post->ID),
            'wc_openai_product_generate_' . (string) $post->ID
        );
        $reset_url = wp_nonce_url(
            admin_url('admin-post.php?action=wc_openai_product_reset&post_id=' . (string) $post->ID),
            'wc_openai_product_reset_' . (string) $post->ID
        );

        echo '<p><a class="button button-primary" href="' . esc_url($generate_url) . '">' . esc_html('Generar / regenerar') . '</a></p>';
        echo '<p><a class="button" href="' . esc_url($reset_url) . '">' . esc_html('Borrar marca de generado') . '</a></p>';
        echo '<p><small>' . esc_html('Regenerar reemplaza la descripcion actual del producto.') . '</small></p>';
    }

    public static function handle_generate(): void
    {
        $post_id = isset($_GET['post_id']) ? absint($_GET['post_id']) : 0;
        if (!$post_id || !current_user_can('edit_post', $post_id)) {
            wp_die(esc_html('No tienes permisos para este producto.'));
        }
        check_admin_referer('wc_openai_product_generate_' . (string) $post_id);

        WC_OpenAI_Product_Generator::reset_generated_flag($post_id);
        WC_OpenAI_Product_Generator::enqueue_generation($post_id, true);

        wp_safe_redirect(get_edit_post_link($post_id, 'raw'));
        exit;
    }

    public static function handle_reset(): void
    {
        $post_id = isset($_GET['post_id']) ? absint($_GET['post_id']) : 0;
        if (!$post_id || !current_user_can('edit_post', $post_id)) {
            wp_die(esc_html('No tienes permisos para este producto.'));
        }
        check_admin_referer('wc_openai_product_reset_' . (string) $post_id);

        WC_OpenAI_Product_Generator::reset_generated_flag($post_id);

        wp_safe_redirect(get_edit_post_link($post_id, 'raw'));
        exit;
    }
}
