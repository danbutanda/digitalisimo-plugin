#!/usr/bin/env bash
# «Plantillas, condiciones y ventanas emergentes» del Asistente (`digitalisimo-ia/site-templates`, IA Tools;
# docs/ASSISTANT.md) con WordPress, el constructor real de DIGITALÍSIMO Elements, el tema de DIGITALÍSIMO y sin llamar a
# ningún modelo de IA. Por el CHAT completo, como la persona: proponer, tarjeta, sí y deshacer, y por el MCP con su segundo
# paso; después de cada cambio se abre la página pública como visitante y se comprueba que la plantilla sale donde debe y no
# donde no, y que deshacer deja todo lo guardado idéntico. Con Chrome (CHROME_PATH) se abre la página y se mira que la
# ventana emergente sale cuando toca: al abrir, al bajar, al hacer clic, al salir, en qué dispositivo, cuántas veces.
# Uso: bash tests/playground/ia-site-templates.sh      (un solo Playground a la vez en el servidor)
#   CHROME_PATH    Chrome para las ventanas emergentes (por defecto google-chrome si está; sin él esa parte se salta y se dice)
#   ONLY           sólo las partes cuyo nombre cumple esa expresión regular
#   WHO=restringida   todo el ensayo como quien administra el sitio pero no tiene HTML libre (sin ella, esa persona sale en
#                  la parte «sinhtml»)
#   WOO=1          también con WooCommerce (hace falta reference/woocommerce.11.2.1.zip)
#   OUT, TMPDIR    resultados (por defecto /var/tmp/digi-site-templates) y temporales de Playground
#   PORT           puerto (9901); el bloque 9900–9909 es de este arnés
#   WP o PLAYGROUND_WP   versión de WordPress o la URL de su zip (latest)
#   ELEMENTS_DIR, IA_DIR   las copias a probar (por defecto las del repositorio)
#   HOLD=1         deja el sitio encendido hasta que exista $OUT/stop
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
D="$ROOT/tests/playground/ia-site-templates"
export OUT="${OUT:-/var/tmp/digi-site-templates}"
export TMPDIR="${TMPDIR:-$OUT/tmp}"
mkdir -p "$OUT" "$TMPDIR"
. "$ROOT/tests/playground/playground-cleanup.sh"
CLI="${PLAYGROUND_CLI:-npx --yes @wp-playground/cli@3.1.56}"
PORT="${PORT:-9901}"
case "$PORT" in 990[0-9]) ;; *) echo "ia-site-templates.sh usa el bloque 9900–9909: $PORT es de otro arnés"; exit 1;; esac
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
cp -a "$ROOT/digitalisimo-theme" "$OUT/src/digitalisimo-theme"
MOUNTS+=(--mount="$OUT/src/digitalisimo-theme:/wordpress/wp-content/themes/digitalisimo-theme")
woo='sin WooCommerce'
if [ "${WOO:-0}" != 0 ]; then
  . "$ROOT/tests/playground/woocommerce-pin.sh"
  WOO_REQUIRE=1 woo_pin "$OUT/woocommerce" "$OUT/woocommerce.json" || exit 1
  MOUNTS+=("$(woo_mount)")
  woo="WooCommerce $WOO_VERSION"
fi
cp "$D/setup.php" "$D/probe.php" "$OUT/probe/"
head -c 24 /dev/urandom | od -An -tx1 | tr -d ' \n' > "$OUT/probe/token.txt"
host="127.0.0.1:$PORT"
cat > "$OUT/blueprint.json" <<JSON
{"preferredVersions":{"php":"${PHP:-8.3}","wp":"${WP:-${PLAYGROUND_WP:-latest}}"},"steps":[{"step":"defineWpConfigConsts","method":"rewrite-wp-config","consts":{"WP_ENVIRONMENT_TYPE":"local","AUTOMATIC_UPDATER_DISABLED":true,"WP_AUTO_UPDATE_CORE":false,"DISABLE_WP_CRON":true,"WP_HTTP_BLOCK_EXTERNAL":true,"WP_ACCESSIBLE_HOSTS":"127.0.0.1,localhost,playground.test","WP_DEBUG":true,"WP_DEBUG_DISPLAY":false,"WP_DEBUG_LOG":"/digi-tpl/debug.log"}},
{"step":"runPHP","code":"<?php require '/digi-tpl/setup.php';"}]}
JSON
if fuser -n tcp "$PORT" >/dev/null 2>&1; then echo "El puerto $PORT está ocupado; usa PORT=…"; exit 1; fi
start=$(date +%s)
$CLI server --php="${PHP:-8.3}" --wp="${WP:-${PLAYGROUND_WP:-latest}}" --port="$PORT" --workers=1 --site-url="http://$host" --blueprint="$OUT/blueprint.json" \
  "${MOUNTS[@]}" --mount="$OUT/probe:/digi-tpl" > "$OUT/server.log" 2>&1 &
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
  # MODE=… node tests/playground/ia-site-templates/run.mjs $PORT $host $OUT). La sonda se lee de $OUT/probe en cada petición.
  rm -f "$OUT/stop"; echo "HOLD=1: sitio encendido; para apagarlo, crea $OUT/stop"
  while [ ! -f "$OUT/stop" ] && kill -0 "$SERVER" 2>/dev/null; do sleep 2; done
  exit 0
fi
status=0
export CHROME_PATH="${CHROME_PATH:-$(command -v google-chrome || true)}"
ONLY="${ONLY:-}" node "$D/run.mjs" "$PORT" "$host" "$OUT" || status=1
if grep -qE 'PHP Fatal error|Uncaught' "$OUT/server.log" "$OUT/probe/debug.log" 2>/dev/null; then echo "Errores de PHP en el servidor"; grep -hE 'PHP Fatal error|Uncaught' "$OUT/server.log" "$OUT/probe/debug.log" | head -5; status=1; fi
[ $status -eq 0 ] || { echo "Plantillas: ensayo con fallos ($(( $(date +%s) - start )) s)"; exit 1; }
echo "Plantillas y ventanas emergentes validadas en Playground en $(( $(date +%s) - start )) s"
