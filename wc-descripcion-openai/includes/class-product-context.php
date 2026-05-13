<?php

if (!defined('ABSPATH')) {
    exit;
}

final class WC_OpenAI_Product_Context
{
    public static function first_meta(int $post_id, array $meta_keys): string
    {
        foreach ($meta_keys as $key) {
            $key = (string) $key;
            if ($key === '') {
                continue;
            }
            $raw = get_post_meta($post_id, $key, true);
            if ($raw === '' || $raw === null) {
                continue;
            }
            $value = trim((string) $raw);
            if ($value !== '') {
                return $value;
            }
        }

        return '';
    }

    public static function part_number(int $post_id, WC_Product $product): string
    {
        $keys = apply_filters(
            'wc_openai_product_meta_keys_numero_parte',
            array('_sap_numero_parte', '_numero_parte', 'numero_parte', '_n_parte', '_part_number')
        );

        $from_meta = self::first_meta($post_id, (array) $keys);
        $part = $from_meta !== '' ? $from_meta : (string) $product->get_sku();

        return (string) apply_filters('wc_openai_product_part_number', $part, $post_id, $product);
    }

    public static function barcode(int $post_id, WC_Product $product): string
    {
        $keys = apply_filters(
            'wc_openai_product_meta_keys_codigo_barra',
            array('_sap_codigo_barra', '_codigo_barras', 'codigo_barras', '_barcode', '_ean', '_gtin')
        );

        $value = self::first_meta($post_id, (array) $keys);

        return (string) apply_filters('wc_openai_product_codigo_barra', $value, $post_id, $product);
    }

    public static function brand(int $post_id, WC_Product $product): string
    {
        $keys = apply_filters(
            'wc_openai_product_meta_keys_marca',
            array('_sap_marca', '_marca', 'marca', '_brand', '_fabricante')
        );

        $value = self::first_meta($post_id, (array) $keys);
        if ($value !== '') {
            return (string) apply_filters('wc_openai_product_marca', $value, $post_id, $product);
        }

        $taxonomies = apply_filters('wc_openai_product_marca_taxonomies', array('pa_marca', 'pa_brand', 'product_brand'));
        foreach ((array) $taxonomies as $tax) {
            if (!taxonomy_exists((string) $tax)) {
                continue;
            }
            $names = wc_get_product_terms($post_id, (string) $tax, array('fields' => 'names'));
            if (!empty($names) && is_array($names)) {
                return (string) apply_filters('wc_openai_product_marca', trim((string) $names[0]), $post_id, $product);
            }
        }

        return (string) apply_filters('wc_openai_product_marca', '', $post_id, $product);
    }

    public static function get(int $post_id, WC_Product $product): array
    {
        $ctx = array(
            'nombre' => trim((string) $product->get_name()),
            'sku' => trim((string) $product->get_sku()),
            'numero_parte' => trim(self::part_number($post_id, $product)),
            'codigo_barra' => trim(self::barcode($post_id, $product)),
            'marca' => trim(self::brand($post_id, $product)),
        );

        return (array) apply_filters('wc_openai_product_sap_context', $ctx, $post_id, $product);
    }

    public static function ready(array $ctx): bool
    {
        if (($ctx['nombre'] ?? '') === '') {
            return false;
        }

        $has_code = ($ctx['sku'] ?? '') !== ''
            || ($ctx['numero_parte'] ?? '') !== ''
            || ($ctx['codigo_barra'] ?? '') !== '';

        if ($has_code) {
            return true;
        }

        if ((bool) apply_filters('wc_openai_product_allow_generate_name_only', false, $ctx)) {
            return true;
        }

        return (bool) apply_filters('wc_openai_product_allow_generate_without_codes', false, $ctx);
    }

    public static function prompt_block(array $ctx): string
    {
        $lines = array('Datos del material (origen SAP / catalogo):');
        $map = array(
            'nombre' => 'Nombre',
            'sku' => 'SKU',
            'numero_parte' => 'Numero de parte',
            'codigo_barra' => 'Codigo de barras',
            'marca' => 'Marca',
        );

        foreach ($map as $key => $label) {
            if (!empty($ctx[$key])) {
                $lines[] = '- ' . $label . ': ' . $ctx[$key];
            }
        }

        return implode("\n", $lines);
    }
}

