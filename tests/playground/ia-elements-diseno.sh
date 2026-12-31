#!/usr/bin/env bash
# El diseño general del constructor desde el Asistente (docs/ASSISTANT.md, «El diseño general»), con WordPress y DIGITALÍSIMO
# Elements de verdad, por el CHAT COMPLETO (proponer, tarjeta, sí, deshacer) y por el MCP, y la página pública como visitante:
#   pendiente     lo confirmado sin publicar cuando alguien guarda la página («Actualizar», update-page-settings), y recuperarlo
#   contenedores  contenedores, secciones y columnas; globales, widgets globales; kit, colores, letras, CSS, puntos de quiebre,
#                 ajustes de página y mantenimiento; variables (con ATOMIC=1); codigo, código propio; archivos, fuentes e íconos
# Es el mismo sitio de ia-page-widgets.sh (sus opciones valen aquí), con otra sonda y otro conductor. Uso:
#   WP=https://wordpress.org/wordpress-7.2.zip [ATOMIC=1] [MODE="kit codigo"] bash tests/playground/ia-elements-diseno.sh
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
export MAS="$HERE/ia-elements-diseno" WOO="${WOO:-0}" OUT="${OUT:-/var/tmp/digi-elements-diseno}" PORT="${PORT:-9868}"
export MODE="${MODE:-pendiente contenedores globales kit variables codigo archivos sinpermiso}"
exec bash "$HERE/ia-page-widgets.sh"
