<?php

if (!defined('ABSPATH')) {
    exit;
}

final class WC_OpenAI_Product_Settings
{
    const OPTION_GROUP = 'wc_openai_product_settings';
    const OPTION_API_KEY = 'wc_openai_product_api_key';
    const OPTION_PROVIDER = 'wc_openai_product_provider';
    const OPTION_ENDPOINT = 'wc_openai_product_endpoint';
    const OPTION_MODEL = 'wc_openai_product_model_option';
    const OPTION_MAX_CHARS = 'wc_openai_product_max_chars';
    const OPTION_OUTPUT_MODE = 'wc_openai_product_output_mode';

    public static function defaults(): array
    {
        return array(
            self::OPTION_PROVIDER => 'openai',
            self::OPTION_ENDPOINT => 'https://api.openai.com/v1/chat/completions',
            self::OPTION_MODEL => 'gpt-4o-mini',
            self::OPTION_MAX_CHARS => 1800,
            self::OPTION_OUTPUT_MODE => 'html_inline_css',
        );
    }

    public static function get(string $option)
    {
        $defaults = self::defaults();
        $default = array_key_exists($option, $defaults) ? $defaults[$option] : '';

        return get_option($option, $default);
    }

    public static function provider(): string
    {
        return sanitize_key((string) self::get(self::OPTION_PROVIDER));
    }

    public static function endpoint(): string
    {
        $endpoint = esc_url_raw((string) self::get(self::OPTION_ENDPOINT));

        return $endpoint !== '' ? $endpoint : (string) self::defaults()[self::OPTION_ENDPOINT];
    }

    public static function model(): string
    {
        $model = sanitize_text_field((string) self::get(self::OPTION_MODEL));

        return $model !== '' ? $model : (string) self::defaults()[self::OPTION_MODEL];
    }

    public static function max_chars(): int
    {
        $value = absint(self::get(self::OPTION_MAX_CHARS));
        if ($value < 500) {
            return 500;
        }
        if ($value > 8000) {
            return 8000;
        }

        return $value;
    }

    public static function output_mode(): string
    {
        $mode = sanitize_key((string) self::get(self::OPTION_OUTPUT_MODE));
        $allowed = array('html_inline_css', 'html_no_css');

        return in_array($mode, $allowed, true) ? $mode : 'html_inline_css';
    }

    public static function api_key_from_db(): string
    {
        $key = get_option(self::OPTION_API_KEY, '');

        return is_string($key) ? trim($key) : '';
    }
}

