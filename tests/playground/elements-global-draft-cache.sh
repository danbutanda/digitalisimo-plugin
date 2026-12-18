#!/usr/bin/env bash
# Widget global con la caché de elementos en WordPress Playground, sin navegador (bug de producción del 2026-12-17: en un
# pie publicado, el vídeo de un widget global medía 1 500 px de alto y los demás widgets globales salían sin su estilo).
# El sitio: dos plantillas de widget (un titular y un vídeo 16:9), un pie para todo el sitio cuyas instancias (la de PRO,
# `global`, y la propia, `digitalisimo-global`) llevan `draft`, como las deja un autoguardado del editor promovido al
# documento publicado, y una página con las mismas instancias sin `draft`. El conductor
# (elements-global-draft-cache/run.mjs) visita la página como visitante anónimo y mira el envoltorio de cada instancia:
#   antes    con el ZIP anterior (OLD_ZIP), el pie sale con el defecto (sin `elementor-global-<plantilla>`) y su caché
#            guarda los códigos cortos con el tipo de la plantilla;
#   después  se cambia el código por el de este árbol sin tocar la base de datos, como una actualización: la primera
#            visita ya lleva la clase (la caché vieja del pie se vació sola, una vez; la de la página sin `draft` no se
#            tocó), el CSS del pie usa ese selector, la segunda visita (desde la caché) y la caché apagada dan lo mismo.
# Uso: bash tests/playground/elements-global-draft-cache.sh   (en el servidor, dentro del semáforo digi-pg-slot.sh)
#   OLD_ZIP       ZIP anterior (por omisión rollback/digitalisimo-elements-4.3.0.233.zip); ANTES=0 lo salta y prueba
#                 sólo este árbol en un sitio nuevo
#   ELEMENTS_DIR  otra copia de Elements (también un paquete transformado ya descomprimido; entonces OLD_ZIP tiene que
#                 ser otro paquete transformado: aquí el código se cambia en caliente, sin el puente del actualizador)
#   PHP 8.2 · OUT /var/tmp/digi-gdc · PORT 9971 (bloque 9970–9979) · HOLD=1 deja el sitio levantado
# Deja $OUT/result.txt y el HTML de cada visita; sale 0 si todo cuadra.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
D="$ROOT/tests/playground/elements-global-draft-cache"
export OUT="${OUT:-/var/tmp/digi-gdc}"
export TMPDIR="${TMPDIR:-$OUT/tmp}"
mkdir -p "$OUT" "$TMPDIR"
. "$ROOT/tests/playground/playground-cleanup.sh"
CLI="${PLAYGROUND_CLI:-npx --yes @wp-playground/cli@3.1.56}"
PHPV="${PHP:-8.2}"
PORT="${PORT:-9971}"
case "$PORT" in 997[0-9]) ;; *) echo "elements-global-draft-cache.sh usa el bloque 9970–9979: $PORT es de otro arnés"; exit 1;; esac
ELEMENTS_DIR="${ELEMENTS_DIR:-$ROOT/digitalisimo-elements}"
[ -f "$ELEMENTS_DIR/pro-elements.php" ] || { echo "ELEMENTS_DIR no contiene pro-elements.php: $ELEMENTS_DIR"; exit 1; }
OLD_ZIP="${OLD_ZIP:-$ROOT/rollback/digitalisimo-elements-4.3.0.233.zip}"
ANTES="${ANTES:-1}"
if [ "$ANTES" = 1 ] && [ ! -f "$OLD_ZIP" ]; then echo "No está el ZIP anterior ($OLD_ZIP): exportar OLD_ZIP o ANTES=0"; exit 1; fi
SERVER=''
stop_server() {
  [ -n "$SERVER" ] && kill "$SERVER" 2>/dev/null || true
  for i in 1 2 3; do fuser -k -n tcp "$PORT" >/dev/null 2>&1 || break; sleep 1; done
  SERVER=''
}
scrub() { rm -rf "${OUT:?}/src" "${OUT:?}/old" "${OUT:?}/probe/token.txt"; }
trap 'stop_server; scrub; playground_cleanup' EXIT
trap 'exit 130' INT TERM

rm -rf "${OUT:?}/src" "${OUT:?}/old" "${OUT:?}/probe"
rm -f "${OUT:?}"/result*.txt "${OUT:?}"/result*.json "${OUT:?}"/*.html
mkdir -p "$OUT/src" "$OUT/probe"
if [ "$ANTES" = 1 ]; then
  mkdir -p "$OUT/old" && unzip -q "$OLD_ZIP" -d "$OUT/old"
  [ -f "$OUT/old/digitalisimo-elements/pro-elements.php" ] || { echo "El ZIP anterior no trae digitalisimo-elements/pro-elements.php"; exit 1; }
  for core in elementor motor; do
    if [ -d "$OUT/old/digitalisimo-elements/$core" ] && [ ! -d "$ELEMENTS_DIR/$core" ]; then echo "OLD_ZIP trae el núcleo en $core/ y ELEMENTS_DIR no: tienen que ser el mismo tipo de paquete"; exit 1; fi
  done
  mv "$OUT/old/digitalisimo-elements" "$OUT/src/digitalisimo-elements"
else
  cp -a "$ELEMENTS_DIR" "$OUT/src/digitalisimo-elements"
fi
cp -a "$ROOT/digitalisimo-theme" "$OUT/src/"
cp "$D/setup.php" "$D/probe.php" "$OUT/probe/"
head -c 24 /dev/urandom | od -An -tx1 | tr -d ' \n' > "$OUT/probe/token.txt"
TOKEN="$(cat "$OUT/probe/token.txt")"
host="127.0.0.1:$PORT"
start=$(date +%s)
cat > "$OUT/blueprint.json" <<JSON
{"preferredVersions":{"php":"$PHPV","wp":"latest"},"steps":[{"step":"defineWpConfigConsts","method":"rewrite-wp-config","consts":{"WP_ENVIRONMENT_TYPE":"local","DISABLE_WP_CRON":true}},
{"step":"runPHP","code":"<?php require '/digi-probe/setup.php';"}]}
JSON
if fuser -n tcp "$PORT" >/dev/null 2>&1; then echo "El puerto $PORT está ocupado por otro proceso; usa PORT=…"; exit 1; fi
$CLI server --php="$PHPV" --port="$PORT" --workers=1 --site-url="http://$host" --blueprint="$OUT/blueprint.json" \
  --mount="$OUT/src/digitalisimo-elements:/wordpress/wp-content/plugins/digitalisimo-elements" \
  --mount="$OUT/src/digitalisimo-theme:/wordpress/wp-content/themes/digitalisimo-theme" \
  --mount="$OUT/probe:/digi-probe" > "$OUT/server.log" 2>&1 &
SERVER=$!
ready=0
for i in $(seq 1 400); do
  sleep 3
  kill -0 "$SERVER" 2>/dev/null || break
  [ -f "$OUT/probe/setup-error.txt" ] && break
  if [ -s "$OUT/probe/setup.json" ] && [ "$(curl -s -o /dev/null -w '%{http_code}' -m 60 "http://$host/?rest_route=%2F")" = 200 ]; then ready=1; break; fi
done
if [ "$ready" != 1 ]; then
  echo "El sitio no quedó listo"; cat "$OUT/probe/setup-error.txt" 2>/dev/null || true; tail -20 "$OUT/server.log"
  exit 1
fi
curl -s -m 120 "http://$host/?digi_gdc=seed&token=$TOKEN" > "$OUT/probe/seed.json"
grep -q '"footer":[0-9]' "$OUT/probe/seed.json" || { echo "No se creó el contenido"; head -c 600 "$OUT/probe/seed.json"; exit 1; }
echo "== Sitio listo en $(( $(date +%s) - start )) s (puerto $PORT, PHP $PHPV)"
status=0
upgraded=0
page_timeout=0
if [ "$ANTES" = 1 ]; then
  node "$D/run.mjs" antes "$host" "$OUT" || status=1
  page="$(sed -n 's/.*"page":\([0-9]*\).*/\1/p' "$OUT/probe/seed.json")"
  page_timeout="$(curl -s -m 60 "http://$host/?digi_gdc=state&token=$TOKEN&id=$page" | sed -n 's/.*"timeout":\([0-9]*\).*/\1/p')"
  # La actualización: el código de este árbol en la misma carpeta, con la misma base de datos.
  rsync -a --delete "$ELEMENTS_DIR/" "$OUT/src/digitalisimo-elements/"
  sleep 3
  upgraded=1
  echo "== Código cambiado por el de este árbol"
fi
if [ -n "${HOLD:-}" ]; then echo "== HOLD: sitio en http://$host (token en $OUT/probe/token.txt)"; wait "$SERVER"; exit 0; fi
DIGI_GDC_UPGRADED="$upgraded" DIGI_GDC_PAGE_TIMEOUT="${page_timeout:-0}" node "$D/run.mjs" despues "$host" "$OUT" || status=1
if grep -qE 'PHP Fatal error|Uncaught' "$OUT/server.log"; then echo "== Errores de PHP en el servidor"; grep -E 'PHP Fatal error|Uncaught' "$OUT/server.log" | head -5; status=1; fi
[ $status -eq 0 ] || { echo 'Widget global con la caché de elementos: ensayo con fallos'; exit 1; }
echo "Widget global con la caché de elementos validado en Playground en $(( $(date +%s) - start )) s."
