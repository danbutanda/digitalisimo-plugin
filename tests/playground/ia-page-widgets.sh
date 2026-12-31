#!/usr/bin/env bash
# «Cualquier widget» del Asistente (`digitalisimo-ia/page-widgets`, IA Tools; docs/ASSISTANT.md) con WordPress, el
# constructor real de DIGITALÍSIMO Elements y WooCommerce 11.2.1 fijado (woocommerce-pin.sh), sin Chrome y sin llamar a
# ningún modelo de IA. Tres cosas:
#   medir    lo que pesan de verdad las definiciones de las herramientas que ve el Asistente, por grupo (Tools::GROUPS):
#            con qué se calibran los pesos de C6 de tests/ia-assistant-contexto.php
#   barrido  TODOS los widgets registrados en el sitio, uno por uno, por la herramienta real: su esquema completo (por
#            partes), crearlo en una página con sus valores de fábrica, cambiarle un ajuste de cada tipo de control que
#            tenga, guardar, publicar, pintar la página pública como visitante y comprobar que no hay errores ni avisos
#            de PHP y que el widget salió en el HTML. Deja la tabla en $OUT/barrido-<estructura>.md y .json.
#   menu     «el menú del encabezado en una sola línea»: 11 enlaces en la plantilla del encabezado, con los ajustes del
#            widget y sin CSS; con CHROME_PATH mide las filas antes, después y al deshacer.
#   chat     el camino de la persona, por las rutas del Asistente: proponer, tarjeta, sí y deshacer, en las seis acciones, y
#            lo que no debe pasar (nada corre antes del sí, nada de otra pieza ni de otra persona se pierde).
# Uso: bash tests/playground/ia-page-widgets.sh      (un solo Playground a la vez en el servidor)
#   MODE           «medir menu chat barrido» por defecto
#   WOO=0          sin WooCommerce (con él hace falta reference/woocommerce.11.2.1.zip)
#   ATOMIC=1       con el editor atómico encendido (por defecto apagado: páginas con contenedores clásicos)
#   ONLY           sólo los widgets cuyo nombre cumple esa expresión regular, para repetir unos
#   ESTRUCTURA     en qué página se prueban: container (por defecto), section o empty
#   PARTE          2/4: sólo esa parte de los widgets, para correr varias a la vez (cada una con su PORT y su OUT); con los
#                  .json de todas en una carpeta: MODE=unir node tests/playground/ia-page-widgets/run.mjs 0 0 <carpeta>
#   LOTE           widgets por petición (10); REANUDAR=0 empieza de cero aunque haya una corrida a medias
#   OUT, TMPDIR    resultados (por defecto /var/tmp/digi-page-widgets) y temporales de Playground
#   PORT           puerto (9861); el bloque 9860–9869 es de este arnés
#   WP             versión de WordPress o la URL de su zip (latest). Sin salida a wordpress.org sirve la URL de un zip
#                  que ya esté en ~/.wordpress-playground como custom-<8 primeros del sha1 de la URL>.zip
#   ELEMENTS_DIR, IA_DIR   las copias a probar (por defecto las del repositorio)
#   HOLD=1         deja el sitio encendido (para desarrollar la sonda) hasta que exista $OUT/stop
# Los plugins se montan desde una COPIA ($OUT/src) y el sitio no puede salir a internet ni actualizarse solo: con la
# carpeta del repositorio montada, la actualización automática de WordPress borró una vez un módulo del árbol de trabajo.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
D="$ROOT/tests/playground/ia-page-widgets"
export OUT="${OUT:-/var/tmp/digi-page-widgets}"
export TMPDIR="${TMPDIR:-$OUT/tmp}"
mkdir -p "$OUT" "$TMPDIR"
. "$ROOT/tests/playground/playground-cleanup.sh"
CLI="${PLAYGROUND_CLI:-npx --yes @wp-playground/cli@3.1.56}"
PORT="${PORT:-9861}"
case "$PORT" in 986[0-9]) ;; *) echo "ia-page-widgets.sh usa el bloque 9860–9869: $PORT es de otro arnés"; exit 1;; esac
SERVER=''
stop_server() {
  [ -n "$SERVER" ] && kill "$SERVER" 2>/dev/null || true
  for i in 1 2 3; do fuser -k -n tcp "$PORT" >/dev/null 2>&1 || break; sleep 1; done
  SERVER=''
}
trap 'stop_server; rm -f "$OUT/probe/token.txt"; rm -rf "$OUT/src" "$OUT/woocommerce"; playground_cleanup' EXIT
trap 'exit 130' INT TERM
ELEMENTS_DIR="${ELEMENTS_DIR:-$ROOT/digitalisimo-elements}"
IA_DIR="${IA_DIR:-$ROOT/digitalisimo-ia-tools}"
[ -f "$ELEMENTS_DIR/pro-elements.php" ] || { echo "ELEMENTS_DIR no contiene pro-elements.php: $ELEMENTS_DIR"; exit 1; }
[ -f "$IA_DIR/digitalisimo-chatbot.php" ] || { echo "IA_DIR no contiene digitalisimo-chatbot.php: $IA_DIR"; exit 1; }
rm -rf "$OUT/src" "$OUT/probe" && mkdir -p "$OUT/src" "$OUT/probe"
cp -a "$ELEMENTS_DIR" "$OUT/src/digitalisimo-elements"
cp -a "$IA_DIR" "$OUT/src/digitalisimo.chatbot"
MOUNTS=(--mount="$OUT/src/digitalisimo-elements:/wordpress/wp-content/plugins/digitalisimo-elements" --mount="$OUT/src/digitalisimo.chatbot:/wordpress/wp-content/plugins/digitalisimo.chatbot")
for p in digitalisimo-seo digitalisimo-tools digitalisimo-hosting digitalisimo-store digitalisimo-security digitalisimo-migration; do
  [ -d "$ROOT/$p" ] || continue
  cp -a "$ROOT/$p" "$OUT/src/$p"
  MOUNTS+=(--mount="$OUT/src/$p:/wordpress/wp-content/plugins/$p")
done
woo='sin WooCommerce'
if [ "${WOO:-1}" != 0 ]; then
  . "$ROOT/tests/playground/woocommerce-pin.sh"
  WOO_REQUIRE=1 woo_pin "$OUT/woocommerce" "$OUT/woocommerce.json" || exit 1
  MOUNTS+=("$(woo_mount)")
  woo="WooCommerce $WOO_VERSION"
fi
cp "$D/setup.php" "$D/probe.php" "$OUT/probe/"
# Otro ensayo sobre el mismo sitio (ia-elements-diseno.sh): su sonda se suma a ésta y su conductor la reemplaza.
[ -z "${MAS:-}" ] || cp "$MAS/probe.php" "$OUT/probe/mas.php"
head -c 24 /dev/urandom | od -An -tx1 | tr -d ' \n' > "$OUT/probe/token.txt"
printf '{"atomic":%s}\n' "$([ "${ATOMIC:-0}" = 1 ] && echo true || echo false)" > "$OUT/probe/config.json"
host="127.0.0.1:$PORT"
cat > "$OUT/blueprint.json" <<JSON
{"preferredVersions":{"php":"${PHP:-8.3}","wp":"${WP:-latest}"},"steps":[{"step":"defineWpConfigConsts","method":"rewrite-wp-config","consts":{"WP_ENVIRONMENT_TYPE":"local","AUTOMATIC_UPDATER_DISABLED":true,"WP_AUTO_UPDATE_CORE":false,"WP_HTTP_BLOCK_EXTERNAL":true,"WP_ACCESSIBLE_HOSTS":"127.0.0.1,localhost,playground.test","WP_DEBUG":true,"WP_DEBUG_DISPLAY":false,"WP_DEBUG_LOG":"/digi-pw/debug.log"}},
{"step":"runPHP","code":"<?php require '/digi-pw/setup.php';"}]}
JSON
if fuser -n tcp "$PORT" >/dev/null 2>&1; then echo "El puerto $PORT está ocupado; usa PORT=…"; exit 1; fi
start=$(date +%s)
$CLI server --php="${PHP:-8.3}" --wp="${WP:-latest}" --port="$PORT" --workers=1 --site-url="http://$host" --blueprint="$OUT/blueprint.json" \
  "${MOUNTS[@]}" --mount="$OUT/probe:/digi-pw" > "$OUT/server.log" 2>&1 &
SERVER=$!
ready=0
for i in $(seq 1 400); do
  sleep 3
  kill -0 "$SERVER" 2>/dev/null || break
  [ -f "$OUT/probe/setup-error.txt" ] && break
  if [ -s "$OUT/probe/setup.json" ] && [ "$(curl -s -o /dev/null -w '%{http_code}' -m 120 "http://$host/?rest_route=%2F")" = 200 ]; then ready=1; break; fi
done
if [ "$ready" != 1 ]; then
  echo "El sitio no quedó listo"; cat "$OUT/probe/setup-error.txt" 2>/dev/null || true; tail -20 "$OUT/server.log"; exit 1
fi
echo "Sitio listo en $(( $(date +%s) - start )) s (puerto $PORT, $woo) · $(cat "$OUT/probe/setup.json")"
if [ "${HOLD:-0}" = 1 ]; then
  # Para desarrollar la sonda: el sitio se queda encendido hasta que aparezca $OUT/stop (el conductor se corre aparte:
  # MODE=… node tests/playground/ia-page-widgets/run.mjs $PORT $host $OUT). La sonda se lee de $OUT/probe en cada petición.
  rm -f "$OUT/stop"; echo "HOLD=1: sitio encendido; para apagarlo, crea $OUT/stop"
  while [ ! -f "$OUT/stop" ] && kill -0 "$SERVER" 2>/dev/null; do sleep 2; done
  exit 0
fi
status=0
MODE="${MODE:-medir menu chat barrido}" ONLY="${ONLY:-}" ESTRUCTURA="${ESTRUCTURA:-container}" PARTE="${PARTE:-1/1}" node "${MAS:-$D}/run.mjs" "$PORT" "$host" "$OUT" || status=1
if grep -qE 'PHP Fatal error|Uncaught' "$OUT/server.log"; then echo "Errores de PHP en el servidor"; grep -E 'PHP Fatal error|Uncaught' "$OUT/server.log" | head -5; status=1; fi
[ $status -eq 0 ] || { echo "Cualquier widget: ensayo con fallos ($(( $(date +%s) - start )) s)"; exit 1; }
echo "Cualquier widget validado en Playground en $(( $(date +%s) - start )) s. Tablas: $OUT/barrido-*.md"
