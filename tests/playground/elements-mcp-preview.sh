#!/usr/bin/env bash
# Enlace de vista previa de create-preview-link (DIGITALÍSIMO Elements) de punta a punta en WordPress Playground (con
# Chrome para comparar el pintado): el MCP del sitio con contraseñas de aplicación (administradora y autora) y JSON-RPC real desde
# elements-mcp-preview/run.mjs.
#   C  la página del enlace carga las mismas hojas y scripts que la publicada (tema, constructor y widgets)
#   A  pinta el contenido más reciente (el autoguardado más nuevo que la página, también con una revisión posterior; la
#      página si el autoguardado es viejo) y un enlace emitido es una instantánea fija, también tras publicar
#   B  vigencia de 24 h por defecto, `expires_in_minutes` con tope de 7 días
#   S  token alterado, de otra página o con la caducidad alargada; autora sin permiso; cabeceras privadas
# Uso: bash tests/playground/elements-mcp-preview.sh   (siempre como unidad systemd digi-*: ver /var/tmp/digi-wt/capacidad.sh)
#   PHPS           versiones de PHP de Playground (por defecto «7.4 8.2»)
#   OUT, TMPDIR    resultados (por defecto /var/tmp/digi-mcp-preview) y temporales de Playground
#   PORT           puerto (9891); el bloque 9890–9899 es de este arnés
#   ELEMENTS_DIR   DIGITALÍSIMO Elements a probar (por defecto digitalisimo-elements/ del repositorio; se copia fijo)
#   ELEMENTS_ZIP   o un ZIP publicado (p. ej. dist/digitalisimo-elements-4.3.0.229.zip) para ver qué falla antes
#   HELLO_ZIP      Hello 3.5.1 (reference/hello-elementor.3.5.1.zip del worktree o del principal); sin él, el tema por defecto
#   EXPECT_FAIL=1 BEFORE_FIX=id,id…  con el código anterior: termina bien si fallan exactamente esas comprobaciones
# Deja $OUT/php-<versión>/result.txt, result.json y pages/ (el token de cada enlace, tapado). Al terminar borra las
# contraseñas de aplicación del ensayo y la copia del plugin.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
D="$ROOT/tests/playground/elements-mcp-preview"
export OUT="${OUT:-/var/tmp/digi-mcp-preview}"
export TMPDIR="${TMPDIR:-/var/tmp/digi-mcp-preview/tmp}"
mkdir -p "$OUT" "$TMPDIR"
. "$ROOT/tests/playground/playground-cleanup.sh"
CLI="${PLAYGROUND_CLI:-npx --yes @wp-playground/cli@3.1.56}"
PORT="${PORT:-9891}"
case "$PORT" in 989[0-9]) ;; *) echo "elements-mcp-preview.sh usa el bloque 9890–9899: $PORT es de otro arnés"; exit 1;; esac
SERVER=''
stop_server() {
  [ -n "$SERVER" ] && kill "$SERVER" 2>/dev/null || true
  for i in 1 2 3; do fuser -k -n tcp "$PORT" >/dev/null 2>&1 || break; sleep 1; done
  SERVER=''
}
scrub() { rm -rf "$OUT"/php-*/probe/secrets.json "$OUT"/php-*/probe/token.txt "$OUT/src"; }
trap 'stop_server; scrub; playground_cleanup' EXIT
trap 'exit 130' INT TERM

rm -rf "$OUT/src" && mkdir -p "$OUT/src"
if [ -n "${ELEMENTS_ZIP:-}" ]; then
  [ -f "$ELEMENTS_ZIP" ] || { echo "No existe ELEMENTS_ZIP: $ELEMENTS_ZIP"; exit 1; }
  unzip -q "$ELEMENTS_ZIP" -d "$OUT/src/zip"
  mv "$OUT/src/zip/digitalisimo-elements" "$OUT/src/digitalisimo-elements" && rm -rf "$OUT/src/zip"
else
  cp -a "${ELEMENTS_DIR:-$ROOT/digitalisimo-elements}" "$OUT/src/digitalisimo-elements"
fi
[ -f "$OUT/src/digitalisimo-elements/pro-elements.php" ] || { echo "La copia de Elements no contiene pro-elements.php"; exit 1; }
ELEMENTS_VERSION="$(sed -n 's/^[[:space:]]*\*[[:space:]]*Version:[[:space:]]*\([0-9.]*\).*/\1/p' "$OUT/src/digitalisimo-elements/pro-elements.php" | head -1)"
# Hello 3.5.1, el tema del sitio del incidente (copia oficial anotada en reference/OFFICIAL-SOURCES.txt).
HELLO_ZIP="${HELLO_ZIP:-$ROOT/reference/hello-elementor.3.5.1.zip}"
if [ ! -f "$HELLO_ZIP" ] && git -C "$ROOT" rev-parse --git-common-dir >/dev/null 2>&1; then
  HELLO_ZIP="$(dirname "$(git -C "$ROOT" rev-parse --path-format=absolute --git-common-dir)")/reference/hello-elementor.3.5.1.zip"
fi
MOUNTS=()
if [ -f "$HELLO_ZIP" ]; then
  sha256sum "$HELLO_ZIP" | grep -q '^c166fdcb091a38897f4f3339f83645e9747234fbc961560027d5563e3efd6447 ' || { echo "$HELLO_ZIP no es Hello Elementor 3.5.1 (sha256)"; exit 1; }
  unzip -q "$HELLO_ZIP" -d "$OUT/src/themes"
  MOUNTS+=(--mount="$OUT/src/themes/hello-elementor:/wordpress/wp-content/themes/hello-elementor")
fi

# Chrome para comparar el pintado: puppeteer-core de PUPPETEER_PATH, de la caché de npx o instalado; CHROME=0 lo omite.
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
host="127.0.0.1:$PORT"
for php in ${PHPS:-7.4 8.2}; do
  dir="$OUT/php-$php"
  rm -rf "$dir"; mkdir -p "$dir/probe"
  cp "$D/setup.php" "$D/probe.php" "$dir/probe/"
  head -c 24 /dev/urandom | od -An -tx1 | tr -d ' \n' > "$dir/probe/token.txt"
  cat > "$dir/blueprint.json" <<JSON
{"preferredVersions":{"php":"$php","wp":"latest"},"steps":[{"step":"defineWpConfigConsts","method":"rewrite-wp-config","consts":{"WP_ENVIRONMENT_TYPE":"local"}},
{"step":"runPHP","code":"<?php require '/digi-probe/setup.php';"}]}
JSON
  if fuser -n tcp "$PORT" >/dev/null 2>&1; then echo "== PHP $php: el puerto $PORT está ocupado; usa PORT=…"; fail=1; continue; fi
  begun=$(date +%s)
  $CLI server --php="$php" --port="$PORT" --workers=1 --site-url="http://$host" --blueprint="$dir/blueprint.json" \
    --mount="$OUT/src/digitalisimo-elements:/wordpress/wp-content/plugins/digitalisimo-elements" \
    --mount="$dir/probe:/digi-probe" "${MOUNTS[@]}" > "$dir/server.log" 2>&1 &
  SERVER=$!
  ready=0
  for i in $(seq 1 400); do
    sleep 3
    kill -0 "$SERVER" 2>/dev/null || break
    [ -f "$dir/probe/setup-error.txt" ] && break
    if [ -s "$dir/probe/setup.json" ] && [ "$(curl -s -o /dev/null -w '%{http_code}' -m 60 "http://$host/?rest_route=%2F")" = 200 ]; then ready=1; break; fi
  done
  if [ "$ready" != 1 ]; then
    echo "== PHP $php: el sitio no quedó listo"; cat "$dir/probe/setup-error.txt" 2>/dev/null || true; tail -20 "$dir/server.log"
    stop_server; fail=1; continue
  fi
  echo "== PHP $php: sitio listo en $(( $(date +%s) - begun )) s (puerto $PORT) · Elements $ELEMENTS_VERSION · $(cat "$dir/probe/setup.json")"
  status=0
  EXPECT_FAIL="${EXPECT_FAIL:-0}" BEFORE_FIX="${BEFORE_FIX:-}" node "$D/run.mjs" "$PORT" "$host" "$dir" || status=1
  if [ -s "$dir/probe/fatal.log" ]; then echo "== PHP $php: errores fatales"; cat "$dir/probe/fatal.log"; status=1; fi
  if grep -qE 'PHP Fatal error|Uncaught' "$dir/server.log"; then echo "== PHP $php: errores de PHP en el servidor"; grep -E 'PHP Fatal error|Uncaught' "$dir/server.log" | head -5; status=1; fi
  if [ -s "$dir/probe/php-errors.log" ]; then echo "== PHP $php: avisos de PHP del módulo"; sort "$dir/probe/php-errors.log" | uniq -c | head -10; status=1; fi
  [ "$status" = 0 ] || fail=1
  stop_server
  sleep 2
done
[ $fail -eq 0 ] || { echo "Enlace de vista previa: ensayo con fallos ($(( $(date +%s) - start )) s)"; exit 1; }
echo "Enlace de vista previa validado en Playground en $(( $(date +%s) - start )) s."
