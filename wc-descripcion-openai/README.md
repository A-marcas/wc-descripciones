# WC Descripcion OpenAI

Plugin para generar descripciones de productos WooCommerce con OpenAI al publicar productos nuevos con imagen destacada.

Incluye:

- API key fuera del codigo.
- Pantalla `WooCommerce > OpenAI Descripciones` para configurar API key, endpoint, modelo, proveedor y limite de caracteres.
- Generacion en cola con Action Scheduler cuando WooCommerce lo tiene disponible.
- Boton manual de generar/regenerar.
- Proteccion contra sobrescritura automatica de descripciones existentes.
- Sanitizacion con `wp_kses_post`.
- Logs simples por producto.
- Filtros para adaptar metas SAP, modelo, prompt y reglas de ejecucion.

Consulta `INSTALACION.md` para el manual completo.
