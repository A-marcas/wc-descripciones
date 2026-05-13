<?php

if (!defined('ABSPATH')) {
    exit;
}

final class WC_OpenAI_Product_API_Key
{
    public static function get_env(string $name): string
    {
        $raw = getenv($name);
        if (is_string($raw) && trim($raw) !== '') {
            return trim($raw);
        }
        if (isset($_ENV[$name]) && is_string($_ENV[$name]) && trim($_ENV[$name]) !== '') {
            return trim($_ENV[$name]);
        }
        if (isset($_SERVER[$name]) && is_string($_SERVER[$name]) && trim($_SERVER[$name]) !== '') {
            return trim($_SERVER[$name]);
        }

        return '';
    }

    public static function get(): string
    {
        $key = self::get_env('OPENAI_WC_PRODUCT_KEY');
        if ($key === '') {
            $key = self::get_env('OPENAI_API_KEY');
        }
        if ($key === '' && defined('OPENAI_WC_PRODUCT_KEY') && OPENAI_WC_PRODUCT_KEY) {
            $key = (string) OPENAI_WC_PRODUCT_KEY;
        }

        if ($key === '') {
            $key = WC_OpenAI_Product_Settings::api_key_from_db();
        }

        return (string) apply_filters('wc_openai_product_api_key', $key);
    }

    public static function source_label(): string
    {
        if (self::get_env('OPENAI_WC_PRODUCT_KEY') !== '') {
            return 'variable de entorno OPENAI_WC_PRODUCT_KEY';
        }
        if (self::get_env('OPENAI_API_KEY') !== '') {
            return 'variable de entorno OPENAI_API_KEY';
        }
        if (defined('OPENAI_WC_PRODUCT_KEY') && OPENAI_WC_PRODUCT_KEY) {
            return 'constante OPENAI_WC_PRODUCT_KEY';
        }
        if (WC_OpenAI_Product_Settings::api_key_from_db() !== '') {
            return 'ajustes del plugin en WordPress';
        }

        return '';
    }
}
