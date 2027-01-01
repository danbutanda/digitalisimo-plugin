#!/usr/bin/env bash
# La sección que se actualiza sola del Asistente (`digitalisimo-ia/dynamic-list`, IA Tools) de punta a punta en WordPress
# Playground, con el constructor real de DIGITALÍSIMO Elements, el modelo SIMULADO (`digitalisimo_ai_assistant_pre_model`;
# la sonda corta y anota cualquier petición a un proveedor de IA: no usa ninguna API de pago) y Chrome para ver cómo
# queda en escritorio y en celular. Vale para cualquier sitio, así que se prueba en tres:
#   chico   el blog de un negocio (14 entradas, 3 categorías), con el tema DIGITALÍSIMO, páginas clásicas y el kit con los
#           colores y las letras del negocio;
#   grande  un sitio grande con 20 000 entradas de prueba (POSTS), el tema por defecto de WordPress, la portada hecha con
#           contenedores atómicos (V4) por las herramientas reales del constructor y el kit de fábrica (los colores del
#           sitio están en sus páginas);
#   red     el blog chico como sitio 2 de una red (Multisite): todo queda en ese sitio y nada en el principal.
# Lo que comprueba (ia-dynamic-list/run.mjs):
#   A  el chat con el modelo simulado: la herramienta está en el catálogo y la regla en las instrucciones; la tarjeta en
#      llano; nada antes del «sí»; después queda sin publicar (lo que ven los visitantes no cambia) y, al publicar, el
#      HTML público muestra las N últimas de la categoría, con su foto y su enlace
#   B  se publica una entrada nueva y aparece sola, sin tocar la página; una de otra categoría no entra
#   C  dos secciones que no repiten entradas cuando se pidió así (y sí las repiten cuando no)
#   D  la página no queda vacía: sus contenedores (también los atómicos) conservan sus hijos y su texto
#   E  categoría mal escrita o vacía, o una página que no es del constructor: no crea nada y dice las parecidas
#   F  cambiar una sección en su lugar y deshacer
#   K  convertir tarjetas hechas a mano en listas (una tarjeta, su acomodo, el color y el peso de su título, deshacer)
#   S  (chico, red) una persona sin permiso de HTML libre agrega y convierte, en borrador y publicada, y el CSS público
#      trae las reglas de cada sección nueva
#   W  (chico) pestañas, acordeón y carrusel REALES del constructor con tarjetas dentro: convert no cruza la frontera
#      de un widget; las deja idénticas, las nombra con su motivo y cambia sólo la sección normal
#   G  las cuatro variantes en Chrome, en escritorio y en celular: columnas, la destacada, sin desbordes, fotos
#      cargadas y los colores y las letras del sitio (capturas en $OUT/capturas/)
#   P  (grande) rendimiento: cada listado pide sus N entradas con LIMIT y sin contar las 20 000; sin IA Tools acotándola,
#      la misma página cuenta todas (se mide la diferencia)
#   M  (grande, notas) qué expone hoy el MCP del constructor para crear un listado: nada
# Uso: bash tests/playground/ia-dynamic-list.sh   (siempre como unidad systemd digi-*: ver /var/tmp/digi-wt/capacidad.sh)
#   SITES          «chico grande red» por defecto
#   POSTS          entradas del sitio grande (20000)
#   OUT, TMPDIR    resultados (por defecto /var/tmp/digi-dynamic-list) y temporales de Playground
#   PORT           puerto (9961); el bloque 9960–9969 es de este arnés
#   WP             versión de WordPress o la URL de su zip (latest). Sin salida a wordpress.org sirve la URL de un zip
#                  que ya esté en ~/.wordpress-playground como custom-<8 primeros del sha1 de la URL>.zip: no descarga nada
#   ELEMENTS_DIR, IA_DIR   las copias a probar (por defecto las del repositorio; IA_DIR de main para ver que falla)
#   CHROME=0       sin Chrome (sin G ni capturas)
#   EXPECT_FAIL=1  con el código anterior: termina bien si falla la primera comprobación de cada sitio (la herramienta no existe)
# Los plugins y el tema se montan desde una COPIA ($OUT/src) y el sitio no puede salir a internet ni actualizarse solo:
# con la carpeta del repositorio montada, la actualización automática de WordPress borró digitalisimo-elements/ del
# árbol de trabajo cuando se publicó una versión nueva a mitad de un ensayo (2026-12-22).
# Deja $OUT/<sitio>/result.txt y result.json, $OUT/capturas/<sitio>-<variante>-{escritorio,celular}.png y
# $OUT/<sitio>/perf.json (grande).
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
D="$ROOT/tests/playground/ia-dynamic-list"
export OUT="${OUT:-/var/tmp/digi-dynamic-list}"
export TMPDIR="${TMPDIR:-$OUT/tmp}"
mkdir -p "$OUT" "$TMPDIR" "$OUT/capturas"
. "$ROOT/tests/playground/playground-cleanup.sh"
CLI="${PLAYGROUND_CLI:-npx --yes @wp-playground/cli@3.1.56}"
PORT="${PORT:-9961}"
case "$PORT" in 996[0-9]) ;; *) echo "ia-dynamic-list.sh usa el bloque 9960–9969: $PORT es de otro arnés"; exit 1;; esac
SERVER=''
stop_server() {
  [ -n "$SERVER" ] && kill "$SERVER" 2>/dev/null || true
  for i in 1 2 3; do fuser -k -n tcp "$PORT" >/dev/null 2>&1 || break; sleep 1; done
  SERVER=''
}
scrub() { rm -f "$OUT"/*/probe/token.txt; rm -rf "$OUT"/*/chrome "$OUT/src"; }
trap 'stop_server; scrub; playground_cleanup' EXIT
trap 'exit 130' INT TERM
ELEMENTS_DIR="${ELEMENTS_DIR:-$ROOT/digitalisimo-elements}"
IA_DIR="${IA_DIR:-$ROOT/digitalisimo-ia-tools}"
[ -f "$ELEMENTS_DIR/pro-elements.php" ] || { echo "ELEMENTS_DIR no contiene pro-elements.php: $ELEMENTS_DIR"; exit 1; }
[ -f "$IA_DIR/digitalisimo-chatbot.php" ] || { echo "IA_DIR no contiene digitalisimo-chatbot.php: $IA_DIR"; exit 1; }
rm -rf "$OUT/src" && mkdir -p "$OUT/src"
cp -a "$ELEMENTS_DIR" "$OUT/src/digitalisimo-elements"
cp -a "$IA_DIR" "$OUT/src/digitalisimo-ia-tools"
[ -d "$ROOT/digitalisimo-theme" ] && cp -a "$ROOT/digitalisimo-theme" "$OUT/src/digitalisimo-theme"

# Chrome: puppeteer-core de PUPPETEER_PATH, de la caché de npx o instalado; CHROME=0 lo omite.
if [ "${CHROME:-1}" != 0 ] && [ -z "${PUPPETEER_PATH:-}" ]; then
  PUPPETEER_PATH=$(ls -d "$HOME"/.npm/_npx/*/node_modules 2>/dev/null | while read -r d; do [ -d "$d/puppeteer-core" ] && echo "$d" && break; done || true)
  if [ -z "$PUPPETEER_PATH" ]; then
    mkdir -p "$TMPDIR/pptr"
    npm install --silent --no-audit --no-fund --prefix "$TMPDIR/pptr" puppeteer-core@25.12.0 >/dev/null 2>&1 && PUPPETEER_PATH="$TMPDIR/pptr/node_modules" || PUPPETEER_PATH=''
  fi
fi
export PUPPETEER_PATH="${PUPPETEER_PATH:-}"

start=$(date +%s)
fail=0
for site in ${SITES:-chico grande red}; do
  host="127.0.0.1:$PORT"
  dir="$OUT/$site"
  rm -rf "$dir"; mkdir -p "$dir/probe"
  cp "$D/setup.php" "$D/probe.php" "$dir/probe/"
  head -c 24 /dev/urandom | od -An -tx1 | tr -d ' \n' > "$dir/probe/token.txt"
  kind="$site"; multi=''; base=''
  # Una red de Playground no admite un puerto en su dirección: se le habla por 127.0.0.1 con su nombre en la cabecera.
  if [ "$site" = red ]; then kind=chico; multi='{"step":"enableMultisite"},'; base='/sitio2'; host=playground.test; fi
  printf '{"site":"%s","posts":%s}\n' "$kind" "${POSTS:-20000}" > "$dir/probe/config.json"
  cat > "$dir/blueprint.json" <<JSON
{"preferredVersions":{"php":"${PHP:-8.3}","wp":"${WP:-latest}"},"steps":[{"step":"defineWpConfigConsts","method":"rewrite-wp-config","consts":{"WP_ENVIRONMENT_TYPE":"local","AUTOMATIC_UPDATER_DISABLED":true,"WP_AUTO_UPDATE_CORE":false,"WP_HTTP_BLOCK_EXTERNAL":true,"WP_ACCESSIBLE_HOSTS":"127.0.0.1,localhost,playground.test"}},$multi
{"step":"runPHP","code":"<?php require '/digi-probe/setup.php';"}]}
JSON
  if fuser -n tcp "$PORT" >/dev/null 2>&1; then echo "== $site: el puerto $PORT está ocupado; usa PORT=…"; fail=1; continue; fi
  begun=$(date +%s)
  MOUNTS=()
  [ "$kind" = chico ] && [ -d "$OUT/src/digitalisimo-theme" ] && MOUNTS+=(--mount="$OUT/src/digitalisimo-theme:/wordpress/wp-content/themes/digitalisimo-theme")
  $CLI server --php="${PHP:-8.3}" --wp="${WP:-latest}" --port="$PORT" --workers=1 --site-url="http://$host" --blueprint="$dir/blueprint.json" \
    --mount="$OUT/src/digitalisimo-elements:/wordpress/wp-content/plugins/digitalisimo-elements" \
    --mount="$OUT/src/digitalisimo-ia-tools:/wordpress/wp-content/plugins/digitalisimo.chatbot" \
    --mount="$dir/probe:/digi-probe" "${MOUNTS[@]}" > "$dir/server.log" 2>&1 &
  SERVER=$!
  ready=0
  for i in $(seq 1 400); do
    sleep 3
    kill -0 "$SERVER" 2>/dev/null || break
    [ -f "$dir/probe/setup-error.txt" ] && break
    if [ -s "$dir/probe/setup.json" ] && [ "$(curl -s -o /dev/null -w '%{http_code}' -m 60 -H "Host: $host" "http://127.0.0.1:$PORT/?rest_route=%2F")" = 200 ]; then ready=1; break; fi
  done
  if [ "$ready" != 1 ]; then
    echo "== $site: el sitio no quedó listo"; cat "$dir/probe/setup-error.txt" 2>/dev/null || true; tail -20 "$dir/server.log"
    stop_server; fail=1; continue
  fi
  echo "== $site: sitio listo en $(( $(date +%s) - begun )) s (puerto $PORT) · $(cat "$dir/probe/setup.json")"
  status=0
  EXPECT_FAIL="${EXPECT_FAIL:-0}" SHOTS="$OUT/capturas" node "$D/run.mjs" "$PORT" "$host" "$dir" "$site" "$kind" "$base" || status=1
  if [ -s "$dir/probe/fatal.log" ]; then echo "== $site: errores fatales"; cat "$dir/probe/fatal.log"; status=1; fi
  if [ -s "$dir/probe/llamadas-reales.log" ]; then echo "== $site: ¡el ensayo intentó llamar a un proveedor de IA! (cortado)"; sort -u "$dir/probe/llamadas-reales.log"; status=1; fi
  if grep -qE 'PHP Fatal error|Uncaught' "$dir/server.log"; then echo "== $site: errores de PHP en el servidor"; grep -E 'PHP Fatal error|Uncaught' "$dir/server.log" | head -5; status=1; fi
  [ "$status" = 0 ] || fail=1
  stop_server
  sleep 2
done
[ $fail -eq 0 ] || { echo "Sección que se actualiza sola: ensayo con fallos ($(( $(date +%s) - start )) s)"; exit 1; }
echo "Sección que se actualiza sola validada en Playground en $(( $(date +%s) - start )) s. Capturas: $OUT/capturas"
