#!/usr/bin/env bash
# Las herramientas de administración de WordPress del Asistente (IA Tools: admin-settings, admin-profile, admin-system,
# admin-site-tools y admin-theme) en un WordPress de verdad con Playground, sin servidor ni Chrome (run-blueprint) y sin
# red: ajustes de cada pantalla y su deshacer, el correo de administración pendiente, la dirección del sitio que no
# responde; perfil, correo propio pendiente y contraseñas de aplicación (el valor sólo en su pantalla, una vez); borrar
# un complemento (con su uninstall.php) y un tema locales de prueba, y lo que nunca se borra; actualizaciones
# automáticas; opciones del tema por el Personalizador real, CSS adicional, y en un tema de bloques estilos globales y
# plantillas; exportar, salud del sitio sin secretos y solicitudes de datos personales (crear, completar el borrado y la
# exportación, quitar). Cada cosa irreversible: la primera llamada no hace nada (pide el segundo paso). Lo que necesita
# red (instalar, actualizar de verdad, traducciones) no se prueba aquí: va simulado en tests/ia-admin-*.php. Con RED=1
# convierte el sitio en una red (como Herramientas → Configuración de la red) y prueba admin-network.
# Uso: [RED=1] bash tests/playground/ia-admin-wp.sh   → resultados en $OUT (por defecto $TMPDIR/digi-admin-wp)
#   IA_DIR   el plugin a probar (por defecto el del repositorio); se monta una COPIA, nunca el original
#   WP       versión de WordPress (por defecto el zip de la 7.2 por su dirección: así sale de la caché sin consultar la red)
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
. "$ROOT/tests/playground/playground-cleanup.sh"
trap playground_cleanup EXIT
OUT="${OUT:-${TMPDIR:-/var/tmp}/digi-admin-wp}"
CLI="${PLAYGROUND_CLI:-npx --yes @wp-playground/cli@3.1.56}"
mkdir -p "$OUT" && rm -rf "$OUT/result.json" "$OUT/ia-tools"
cp -a "${IA_DIR:-$ROOT/digitalisimo-ia-tools}" "$OUT/ia-tools"
cp "$ROOT"/tests/playground/ia-admin-wp/*.php "$OUT/"
q="'"
if [ -n "${RED:-}" ]; then
STEPS="$(cat <<JSON
{"step":"runPHP","code":"<?php require ${q}/wordpress/wp-content/probe/red-instalar.php${q};"},
{"step":"runPHP","code":"<?php require ${q}/wordpress/wp-content/probe/red-activar.php${q};"},
{"step":"runPHP","code":"<?php require ${q}/wordpress/wp-content/probe/red.php${q};"}
JSON
)"
else
STEPS="$(cat <<JSON
{"step":"runPHP","code":"<?php require ${q}/wordpress/wp-load.php${q}; require_once ABSPATH . ${q}wp-admin/includes/plugin.php${q}; \$r = activate_plugin( ${q}digitalisimo.chatbot/digitalisimo-chatbot.php${q} ); if ( is_wp_error( \$r ) ) { echo \$r->get_error_message(); }"},
{"step":"runPHP","code":"<?php require ${q}/wordpress/wp-content/probe/probe.php${q};"}
JSON
)"
fi
cat > "$OUT/blueprint.json" <<JSON
{"preferredVersions":{"php":"${PHP:-8.3}","wp":"${WP:-https://wordpress.org/wordpress-7.2.zip}"},"features":{"networking":false},"steps":[
$STEPS]}
JSON
node -e 'JSON.parse(require("fs").readFileSync(process.argv[1], "utf8"))' "$OUT/blueprint.json" || { echo "blueprint.json no es JSON válido"; exit 1; }
$CLI run-blueprint --site-url=http://playground.test --blueprint="$OUT/blueprint.json" \
  --mount="$OUT/ia-tools:/wordpress/wp-content/plugins/digitalisimo.chatbot" \
  --mount="$OUT:/wordpress/wp-content/probe" > "$OUT/playground.log" 2>&1 || { tail -20 "$OUT/playground.log"; exit 1; }
[ -s "$OUT/result.json" ] || { echo "La sonda no dejó result.json"; tail -20 "$OUT/playground.log"; exit 1; }
node -e '
const r = require(process.argv[1]);
for (const f of r.failed) console.log("FALLA  " + f);
console.log(r.failures ? `\n${r.failures} de ${r.checks} comprobaciones fallan (WordPress ${r.wp}).` : `\nAdministración de WordPress desde el Asistente: ${r.checks} comprobaciones correctas (WordPress ${r.wp}).`);
process.exit(r.failures ? 1 : 0);
' "$OUT/result.json"
