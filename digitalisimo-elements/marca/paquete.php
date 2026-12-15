<?php
/**
 * Qué paquete de DIGITALÍSIMO Elements está instalado (Digitalisimo_Elements_Core::package_kind()): «normal» en el ZIP de
 * siempre; el paquete transformado de la versión B lo publica con «b» (scripts/marca-empaquetar.mjs). Cada ZIP lo
 * sobrescribe: extraer el ZIP de siempre por FTP encima de la B deja `motor/` y `marca/indice.php`, pero manda este archivo.
 * Pedido por URL no devuelve nada.
 */
defined( 'ABSPATH' ) || exit;
return 'normal';
