#!/usr/bin/env bash
# La consulta WHOIS de DIGITALÍSIMO Hosting de punta a punta en WordPress Playground (sin servidor web real): WooCommerce
# 11.2.1 fijado, DIGITALÍSIMO Hosting y DIGITALÍSIMO Elements del repositorio (copias) y el editor atómico activo. Una
# sonda (mu-plugin) simula los registros con las respuestas de tests/fixtures/whois/ y Namecheap (nada sale a internet).
# hosting-whois/run.mjs comprueba la página del shortcode y la del elemento atómico, noindex con ?dominio=, el permiso y
# el límite, y con Chrome hace consultas y deja capturas de escritorio y celular.
# Uso: bash tests/playground/hosting-whois.sh
#   OUT, TMPDIR    resultados (por defecto /var/tmp/digi-hosting-whois) y temporales de Playground
#   PORT           puerto (9851; el bloque 9850–9859 es de este arnés)
#   SHOTS          carpeta de las capturas (por defecto $OUT/capturas)
#   REAL=1         además consulta de verdad a los registros con unos pocos dominios (REAL_DOMAINS, separados por espacios),
#                  uno cada 4 s. PHP.wasm no resuelve nombres: el arnés le da las IP con dig (el plugin las comprueba igual)
#   PLAYGROUND_WP  versión o URL del zip de WordPress; PHP_VERSION (8.2 por defecto); WOO_ZIP (woocommerce-pin.sh)
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
D="$ROOT/tests/playground/hosting-whois"
export OUT="${OUT:-/var/tmp/digi-hosting-whois}"
export TMPDIR="${TMPDIR:-/var/tmp/digi-hosting-whois/tmp}"
export SHOTS="${SHOTS:-$OUT/capturas}"
export REAL="${REAL:-}" REAL_DOMAINS="${REAL_DOMAINS:-}"
mkdir -p "$OUT" "$TMPDIR" "$SHOTS"
. "$ROOT/tests/playground/playground-cleanup.sh"
CLI="${PLAYGROUND_CLI:-npx --yes @wp-playground/cli@3.1.56}"
PORT="${PORT:-9851}"
case "$PORT" in 985[0-9]) ;; *) echo "hosting-whois.sh usa el bloque 9850–9859: $PORT es de otro arnés"; exit 1;; esac
SERVER=''
stop_server() {
  [ -n "$SERVER" ] && kill "$SERVER" 2>/dev/null || true
  for i in 1 2 3; do fuser -k -n tcp "$PORT" >/dev/null 2>&1 || break; sleep 1; done
  SERVER=''
}
trap 'stop_server; rm -rf "$OUT/src" "$OUT/woocommerce" "$OUT/probe/token.txt"; playground_cleanup' EXIT
trap 'exit 130' INT TERM

. "$ROOT/tests/playground/woocommerce-pin.sh"
WOO_REQUIRE=1 woo_pin "$OUT/woocommerce" "$OUT/woocommerce.json" || exit 1
rm -rf "$OUT/src" "$OUT/probe" "$OUT/result.txt" && mkdir -p "$OUT/src" "$OUT/probe"
cp -a "$ROOT/digitalisimo-hosting" "$ROOT/digitalisimo-elements" "$OUT/src/"
cp "$D/setup.php" "$D/probe.php" "$OUT/probe/"
cp -a "$ROOT/tests/fixtures/whois" "$OUT/probe/samples"
head -c 24 /dev/urandom | od -An -tx1 | tr -d ' \n' > "$OUT/probe/token.txt"
if [ "$REAL" = 1 ]; then
  : > "$OUT/probe/ips.txt"
  for h in data.iana.org rdap.verisign.com rdap.centralnic.com whois.mx rdap.publicinterestregistry.org rdap.registry.co rdap.nic.us; do
    for t in 1 2 3; do ips="$(dig +short +time=3 +tries=1 A "$h" 2>/dev/null | grep -E '^[0-9.]+$' | head -3 | paste -sd, || true)"; [ -n "$ips" ] && break; done
    echo "$h $ips" >> "$OUT/probe/ips.txt"
  done
fi
host="127.0.0.1:$PORT"
cat > "$OUT/blueprint.json" <<JSON
{"preferredVersions":{"php":"${PHP_VERSION:-8.2}","wp":"${PLAYGROUND_WP:-latest}"},"features":{"networking":true},"steps":[{"step":"defineWpConfigConsts","method":"rewrite-wp-config","consts":{"WP_ENVIRONMENT_TYPE":"local"}},
{"step":"runPHP","code":"<?php require '/digi-probe/setup.php';"}]}
JSON
if fuser -n tcp "$PORT" >/dev/null 2>&1; then echo "El puerto $PORT está ocupado por otro proceso; usa PORT=…"; exit 1; fi
begun=$(date +%s)
$CLI server --port="$PORT" --workers=1 --site-url="http://$host" --blueprint="$OUT/blueprint.json" \
  --mount="$OUT/src/digitalisimo-hosting:/wordpress/wp-content/plugins/digitalisimo-hosting" \
  --mount="$OUT/src/digitalisimo-elements:/wordpress/wp-content/plugins/digitalisimo-elements" \
  --mount="$OUT/probe:/digi-probe" \
  "$(woo_mount)" > "$OUT/server.log" 2>&1 &
SERVER=$!
ready=0
for i in $(seq 1 400); do
  sleep 3
  kill -0 "$SERVER" 2>/dev/null || break
  [ -f "$OUT/probe/setup-error.txt" ] && break
  if [ -s "$OUT/probe/setup.json" ] && [ "$(curl -s -o /dev/null -w '%{http_code}' -m 60 "http://$host/?rest_route=%2F")" = 200 ]; then ready=1; break; fi
done
if [ "$ready" != 1 ]; then echo "El sitio no quedó listo"; cat "$OUT/probe/setup-error.txt" 2>/dev/null || true; tail -20 "$OUT/server.log"; exit 1; fi
echo "== sitio listo en $(( $(date +%s) - begun )) s (puerto $PORT) · WooCommerce $WOO_VERSION · $(cat "$OUT/probe/setup.json")"
status=0
node "$D/run.mjs" "$PORT" "$OUT" || status=1
if [ -s "$OUT/probe/fatal.log" ]; then echo "== errores fatales"; cat "$OUT/probe/fatal.log"; status=1; fi
if [ -s "$OUT/probe/php-errors.log" ]; then echo "== avisos de PHP de Hosting"; sort "$OUT/probe/php-errors.log" | uniq -c | head -10; status=1; else echo "== ningún aviso de PHP de DIGITALÍSIMO Hosting"; fi
[ $status -eq 0 ] || { echo 'Consulta WHOIS: ensayo con fallos'; exit 1; }
echo "Consulta WHOIS validada en Playground en $(( $(date +%s) - begun )) s."
