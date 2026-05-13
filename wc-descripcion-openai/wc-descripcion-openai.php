<?php
/**
 * Plugin Name: WC Descripcion OpenAI
 * Description: Genera descripciones de productos WooCommerce al publicar con imagen destacada. Incluye cola, vision opcional, boton manual y manejo seguro de API key.
 * Version: 2.1.0
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author: Equipo interno
 * Text Domain: wc-descripcion-openai
 */

if (!defined('ABSPATH')) {
    exit;
}

define('WC_OPENAI_PRODUCT_VERSION', '2.1.0');
define('WC_OPENAI_PRODUCT_FILE', __FILE__);
define('WC_OPENAI_PRODUCT_DIR', plugin_dir_path(__FILE__));

require_once WC_OPENAI_PRODUCT_DIR . 'includes/class-settings.php';
require_once WC_OPENAI_PRODUCT_DIR . 'includes/class-api-key.php';
require_once WC_OPENAI_PRODUCT_DIR . 'includes/class-product-context.php';
require_once WC_OPENAI_PRODUCT_DIR . 'includes/class-openai-client.php';
require_once WC_OPENAI_PRODUCT_DIR . 'includes/class-generator.php';
require_once WC_OPENAI_PRODUCT_DIR . 'includes/class-admin.php';

if (!function_exists('wc_openai_product_get_api_key')) {
    function wc_openai_product_get_api_key(): string
    {
        return WC_OpenAI_Product_API_Key::get();
    }
}

if (!function_exists('wc_openai_product_has_featured_image')) {
    function wc_openai_product_has_featured_image(int $post_id): bool
    {
        return WC_OpenAI_Product_Generator::has_featured_image($post_id);
    }
}

if (!function_exists('wc_openai_product_run_generation')) {
    function wc_openai_product_run_generation(int $post_id): void
    {
        WC_OpenAI_Product_Generator::run_generation($post_id, false);
    }
}

function wc_openai_product_boot(): void
{
    WC_OpenAI_Product_Generator::init();
    WC_OpenAI_Product_Admin::init();
}

add_action('plugins_loaded', 'wc_openai_product_boot');
