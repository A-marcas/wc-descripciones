# WC Descripcion OpenAI - Manual de implementacion

## 1. Que hace

Este plugin genera una descripcion HTML para productos WooCommerce usando OpenAI cuando el producto se publica con imagen destacada. Tambien permite generar o regenerar manualmente desde la pantalla del producto.

## 2. Requisitos

- WordPress 6.0 o superior.
- PHP 7.4 o superior.
- WooCommerce activo.
- Una API key de OpenAI.
- El servidor debe poder hacer solicitudes HTTPS salientes a `https://api.openai.com`.

## 3. Instalacion recomendada

1. Comprime la carpeta `wc-descripcion-openai` en un archivo ZIP.
2. En WordPress entra a `Plugins > Anadir nuevo > Subir plugin`.
3. Sube el ZIP.
4. Activa el plugin.
5. Verifica que WooCommerce este activo.

## 4. Configurar la API key

Si no tienes acceso a cPanel ni a `wp-config.php`, usa la interfaz del plugin:

1. En WordPress entra a `WooCommerce > OpenAI Descripciones`.
2. Pega la API key en el campo `API key`.
3. Revisa endpoint, modelo y limite de caracteres.
4. Haz clic en `Guardar ajustes`.
5. Vuelve al producto y usa `Generar / regenerar`.

Por seguridad, despues de guardar la API key el plugin no la muestra completa. Si dejas el campo vacio, conserva la key anterior.

Esta opcion guarda la clave en la base de datos de WordPress. Usa HTTPS, usuarios administradores confiables y backups protegidos.

## 5. Configuracion mas segura si tienes acceso al servidor

La opcion mas segura es usar una variable de entorno del hosting:

```text
OPENAI_WC_PRODUCT_KEY=sk-...
```

Como alternativa, puedes definirla en `wp-config.php`, antes de la linea que dice que no edites mas:

```php
define('OPENAI_WC_PRODUCT_KEY', 'sk-...');
```

No se recomienda guardar la API key dentro del plugin, en WPCode, en GitHub, ni en archivos que se suban a repositorios o backups compartidos.

## 6. Endpoint, proveedor y modelo

La pantalla `WooCommerce > OpenAI Descripciones` permite configurar:

- Proveedor.
- Endpoint.
- Modelo.
- Limite de caracteres.
- Modo de salida HTML/CSS.

Endpoint OpenAI por defecto:

```text
https://api.openai.com/v1/chat/completions
```

Ejemplos de modelos:

```text
gpt-4o-mini
gpt-4o
deepseek-chat
```

La version actual usa formato Chat Completions compatible con OpenAI. DeepSeek u otros servicios compatibles pueden funcionar cambiando endpoint y modelo. Claude y Gemini normalmente requieren adaptadores especificos si no exponen un endpoint compatible con OpenAI.

## 7. Flujo normal de uso

1. SAP o el usuario crea el producto en borrador.
2. El producto debe tener nombre y al menos uno de estos datos: SKU, numero de parte o codigo de barras.
3. Sube la imagen destacada.
4. Publica el producto.
5. El plugin pone la generacion en cola si Action Scheduler esta disponible; si no, genera en el mismo proceso.
6. La descripcion se guarda en el contenido largo del producto.

Si intentas publicar sin imagen destacada, el producto vuelve a borrador y WordPress muestra un aviso.

## 8. Boton manual

En la pantalla de edicion del producto aparece una caja lateral llamada `Descripcion OpenAI`.

Botones disponibles:

- `Generar / regenerar`: reemplaza la descripcion actual usando OpenAI.
- `Borrar marca de generado`: permite que el producto vuelva a considerarse pendiente para futuras automatizaciones.

## 9. Datos SAP reconocidos

Numero de parte:

```text
_sap_numero_parte
_numero_parte
numero_parte
_n_parte
_part_number
```

Codigo de barras:

```text
_sap_codigo_barra
_codigo_barras
codigo_barras
_barcode
_ean
_gtin
```

Marca:

```text
_sap_marca
_marca
marca
_brand
_fabricante
```

Tambien revisa taxonomias `pa_marca`, `pa_brand` y `product_brand`.

## 10. Personalizaciones comunes

Cambiar modelo:

```php
add_filter('wc_openai_product_model', function () {
    return 'gpt-4o-mini';
});
```

Permitir publicar sin imagen:

```php
add_filter('wc_openai_product_require_image_to_publish', '__return_false');
```

Activar generacion cuando WooCommerce REST crea un producto:

```php
add_filter('wc_openai_product_generate_on_rest_create', '__return_true');
```

Permitir generar solo con nombre:

```php
add_filter('wc_openai_product_allow_generate_name_only', '__return_true');
```

Agregar una meta personalizada para numero de parte:

```php
add_filter('wc_openai_product_meta_keys_numero_parte', function ($keys) {
    array_unshift($keys, '_mi_numero_parte_sap');
    return $keys;
});
```

## 11. Seguridad operativa

- Usa una API key dedicada para este sitio.
- No compartas la key por chat, correo o capturas.
- Si la key se expuso, revocala y crea otra.
- Limita el acceso administrativo de WordPress.
- Mantiene backups protegidos, porque `wp-config.php` puede contener secretos.
- Si usas Cloudflare, firewall o proxy, permite salida HTTPS hacia OpenAI.

## 12. Diagnostico

Si no genera descripcion, revisa:

- WooCommerce activo.
- API key configurada.
- Producto con imagen destacada.
- Producto con nombre y SKU, numero de parte o codigo de barras.
- Caja `Descripcion OpenAI` dentro del producto.
- Meta `_wc_openai_description_error` si hubo error.
- Cola de Action Scheduler en WooCommerce, si esta disponible.
