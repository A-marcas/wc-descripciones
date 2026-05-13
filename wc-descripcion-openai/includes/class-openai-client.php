<?php

if (!defined('ABSPATH')) {
    exit;
}

final class WC_OpenAI_Product_Client
{
    public static function request_description(string $api_key, array $sap_context, int $post_id = 0)
    {
        $model = apply_filters('wc_openai_product_model', WC_OpenAI_Product_Settings::model());
        $style = apply_filters('wc_openai_product_style_instructions', self::style_instructions());
        $sap_block = WC_OpenAI_Product_Context::prompt_block($sap_context);
        $max_chars = WC_OpenAI_Product_Settings::max_chars();

        $user_core = "Tarea: genera UNA sola descripcion en HTML.\n"
            . "Decide Modo A cuando el numero de parte, SKU, EAN o el tipo de producto permitan fundamentar datos tecnicos; "
            . "decide Modo B si el producto es sencillo o no hay referencia fiable. No inventes fichas tecnicas.\n"
            . "Si SKU y numero de parte son redundantes, no repitas la misma informacion dos veces.\n"
            . "Usa solo los datos del bloque SAP; no inventes EAN, SKU o numeros de parte.\n\n"
            . "Limite maximo: no superes " . (string) $max_chars . " caracteres visibles aproximados.\n\n"
            . $style;

        $examples = self::prompt_examples();
        if ($examples !== '') {
            $user_core .= "\n\nEjemplos de referencia (imita forma y nivel de detalle; no copies datos):\n" . $examples;
        }

        $full_text = (string) apply_filters(
            'wc_openai_product_user_message',
            $sap_block . "\n\n" . $user_core,
            $sap_context,
            $post_id
        );

        $img_url = $post_id > 0 ? self::featured_image_url($post_id) : '';
        if ($img_url !== '' && !apply_filters('wc_openai_product_include_featured_image_in_openai', true, $post_id, $sap_context)) {
            $img_url = '';
        }

        $has_vision = $img_url !== '';
        $system = apply_filters('wc_openai_product_system_prompt', self::system_prompt($has_vision), $post_id, $has_vision);

        $user_content = $full_text;
        if ($has_vision) {
            $user_content = array(
                array('type' => 'text', 'text' => $full_text . "\n\nLa siguiente imagen es la miniatura del producto en la tienda."),
                array('type' => 'image_url', 'image_url' => array('url' => $img_url)),
            );
        }

        $messages = apply_filters(
            'wc_openai_product_openai_messages',
            array(
                array('role' => 'system', 'content' => $system),
                array('role' => 'user', 'content' => $user_content),
            ),
            $sap_context,
            $post_id
        );

        $body = array(
            'model' => $model,
            'messages' => $messages,
            'temperature' => (float) apply_filters('wc_openai_product_openai_temperature', 0.45),
            'max_tokens' => (int) apply_filters('wc_openai_product_openai_max_tokens', 1100),
        );

        $response = wp_remote_post(
            apply_filters('wc_openai_product_openai_endpoint', WC_OpenAI_Product_Settings::endpoint()),
            array(
                'headers' => array(
                    'Authorization' => 'Bearer ' . $api_key,
                    'Content-Type' => 'application/json',
                ),
                'body' => wp_json_encode($body),
                'timeout' => (int) apply_filters('wc_openai_product_openai_timeout', 120),
            )
        );

        if (is_wp_error($response)) {
            return $response;
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        $raw = (string) wp_remote_retrieve_body($response);
        $data = json_decode($raw, true);

        if ($code !== 200 || !is_array($data)) {
            return new WP_Error('openai_http', 'Respuesta no valida de OpenAI. HTTP ' . (string) $code);
        }

        if (!empty($data['error']['message'])) {
            return new WP_Error('openai_api', (string) $data['error']['message']);
        }

        $text = isset($data['choices'][0]['message']['content']) ? trim((string) $data['choices'][0]['message']['content']) : '';
        $text = self::clean_model_html($text);

        if ($text === '') {
            return new WP_Error('openai_empty', 'OpenAI devolvio contenido vacio.');
        }

        return $text;
    }

    public static function featured_image_url(int $post_id): string
    {
        $aid = (int) get_post_thumbnail_id($post_id);
        if ($aid <= 0) {
            return '';
        }

        $url = wp_get_attachment_image_url($aid, 'large');
        if (!$url) {
            $url = wp_get_attachment_image_url($aid, 'full');
        }
        if (!$url) {
            $url = wp_get_attachment_url($aid);
        }

        return (string) apply_filters('wc_openai_product_vision_image_url', (string) $url, $post_id, $aid);
    }

    private static function clean_model_html(string $html): string
    {
        $html = trim($html);
        $html = preg_replace('/^```(?:html)?\s*/i', '', $html);
        $html = preg_replace('/\s*```$/', '', (string) $html);

        return trim((string) $html);
    }

    private static function prompt_examples(): string
    {
        $examples = apply_filters('wc_openai_product_prompt_examples', '');

        return is_string($examples) ? trim($examples) : '';
    }

    private static function system_prompt(bool $include_image_hint = false): string
    {
        $lines = array(
            'Eres redactor tecnico-comercial para una tienda en espanol. Debes devolver solo el HTML pedido en el mensaje del usuario.',
            'Elige UNA estrategia segun el caso:',
            'A) Referencia identificable: si el numero de parte, SKU, EAN o el tipo de producto permiten fundamentar datos tecnicos de forma razonable, redacta especificaciones precisas. No inventes cifras, normas ISO, voltajes o medidas no justificadas.',
            'B) Sin ficha verificable o articulo sencillo: no inventes especificaciones falsas. Apoyate en nombre, marca y datos SAP; explica uso, publico y beneficios plausibles.',
            'No mezcles datos de otro producto. No inventes codigos distintos a los dados. No cites URLs.',
        );

        if ($include_image_hint) {
            $lines[] = 'Si se incluye una imagen: describe acabados, colores y elementos visibles solo cuando se distingan con claridad. No inventes medidas ni textos ilegibles.';
        }

        return implode("\n", $lines);
    }

    private static function style_instructions(): string
    {
        $output_mode = WC_OpenAI_Product_Settings::output_mode();
        $css_line = $output_mode === 'html_no_css'
            ? 'No uses CSS, clases nuevas, <style>, scripts ni atributos style; solo HTML semantico limpio.'
            : 'Usa HTML limpio. Puedes usar unicamente CSS inline minimo para justificar parrafos; no uses <style>, scripts, URLs externas ni clases nuevas salvo product-description.';

        return implode(
            "\n",
            array(
                'Salida: solo HTML para el editor de WordPress/WooCommerce.',
                'Estructura: <div class="product-description">',
                $css_line,
                $output_mode === 'html_no_css' ? 'Usa parrafos <p>...</p>.' : 'Todos los parrafos deben usar exactamente: <p style="text-align: justify;">...</p>.',
                'Opcional: <h3>Caracteristicas destacadas</h3> con <ul><li> breve antes de especificaciones tecnicas.',
                'En cada <li>, comienza con un emoji o simbolo Unicode alusivo al contenido.',
                'Luego <h3>Especificaciones tecnicas</h3> con <ul><li>.',
                'Sin H1; no repitas el nombre como titulo principal.',
                'Idioma: espanol. Longitud orientativa: 100-240 palabras.',
                'Cierra con </div>.',
            )
        );
    }
}
