<?php
/**
 * Módulo «Comentarios» de DIGITALÍSIMO Seguridad: antispam, detección y limpieza (docs/SEGURIDAD.md, fase 1).
 * Encendido de fábrica: la protección trabaja desde que el plugin se activa o se actualiza.
 */
defined( 'ABSPATH' ) || exit;

foreach ( array( 'class-rules.php', 'class-settings.php', 'class-cache.php', 'class-guard.php', 'class-stats.php', 'class-cleaner.php', 'class-admin.php', 'class-abilities.php', 'class-cli.php', 'class-module.php' ) as $digitalisimo_security_file ) {
	require_once __DIR__ . '/' . $digitalisimo_security_file;
}
unset( $digitalisimo_security_file );
\Digitalisimo\Security\Comments\Module::boot();
