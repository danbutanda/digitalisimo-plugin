#!/usr/bin/env bash
# Fuentes locales de otro dominio y widgets globales con `draft` en WordPress Playground, sin navegador.
# El sitio: una familia de Google Fonts local cuya hoja pide los archivos a OTRO dominio (un sitio que cambió de dominio)
# y una página que la usa; una plantilla de widget global y páginas con tres instancias (dos guardan lo mismo que la
# plantilla y una un cambio pendiente); y un bucle de colección V4 con una instancia marcada `draft` en su plantilla de
# elemento. El conductor (elements-fonts-globals/run.mjs) comprueba:
#   F  tras la primera visita la hoja pide los archivos con direcciones relativas a ella, la opción del núcleo sube de
#      versión, la página encola la hoja con esa versión, cada fuente se resuelve en el host de la página y responde,
#      y las visitas siguientes no cambian nada;
#   P  `publish-document` del MCP (la herramienta real, por la Abilities API) promueve un autoguardado con marcas y el
#      documento publicado queda sin ellas donde no hay cambio pendiente; R lo mismo al restaurar la revisión; T al
#      publicar desde WordPress un borrador guardado en el editor; S un guardado del MCP (`Document_Mutator`) deja las
#      instancias como globales, nunca con el tipo de su plantilla; V lo que ve un visitante no cambia;
#   L  cada vuelta del bucle pinta la instancia con `draft` con su envoltorio `elementor-global-<plantilla>`.
# Uso: bash tests/playground/elements-fonts-globals.sh   (en el servidor, dentro del semáforo digi-pg-slot.sh)
#   ELEMENTS_DIR  otra copia de Elements, o ELEMENTS_ZIP un ZIP publicado (dist/digitalisimo-elements-4.3.0.235.zip);
#                 con el código anterior, EXPECT_FAIL="F1 F2 F3 F4 F7 P1 R1 T1 S1 L1" comprueba que fallan exactamente ésas
#   PHP 8.2 · OUT $TMPDIR/digi-fyg (nunca el disco del sistema: exportar OUT o TMPDIR) · PORT 9981 (bloque 9980–9989)
#   HOLD=1 deja el sitio levantado
# Deja $OUT/result.txt y el HTML de cada visita; sale 0 si todo cuadra.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
D="$ROOT/tests/playground/elements-fonts-globals"
export OUT="${OUT:-${TMPDIR:-/tmp}/digi-fyg}"
export TMPDIR="${TMPDIR:-$OUT/tmp}"
mkdir -p "$OUT" "$TMPDIR"
. "$ROOT/tests/playground/playground-cleanup.sh"
CLI="${PLAYGROUND_CLI:-npx --yes @wp-playground/cli@3.1.56}"
PHPV="${PHP:-8.2}"
PORT="${PORT:-9981}"
case "$PORT" in 998[0-9]) ;; *) echo "elements-fonts-globals.sh usa el bloque 9980–9989: $PORT es de otro arnés"; exit 1;; esac
ELEMENTS_DIR="${ELEMENTS_DIR:-$ROOT/digitalisimo-elements}"
ELEMENTS_ZIP="${ELEMENTS_ZIP:-}"
if [ -n "$ELEMENTS_ZIP" ]; then
  case "$ELEMENTS_ZIP" in /*) ;; *) ELEMENTS_ZIP="$ROOT/$ELEMENTS_ZIP";; esac
  [ -f "$ELEMENTS_ZIP" ] || { echo "No está ELEMENTS_ZIP: $ELEMENTS_ZIP"; exit 1; }
else
  [ -f "$ELEMENTS_DIR/pro-elements.php" ] || { echo "ELEMENTS_DIR no contiene pro-elements.php: $ELEMENTS_DIR"; exit 1; }
fi
SERVER=''
stop_server() {
  [ -n "$SERVER" ] && kill "$SERVER" 2>/dev/null || true
  for i in 1 2 3; do fuser -k -n tcp "$PORT" >/dev/null 2>&1 || break; sleep 1; done
  SERVER=''
}
scrub() { rm -rf "${OUT:?}/src" "${OUT:?}/probe/token.txt"; }
trap 'stop_server; scrub; playground_cleanup' EXIT
trap 'exit 130' INT TERM

rm -rf "${OUT:?}/src" "${OUT:?}/probe"
rm -f "${OUT:?}"/result*.txt "${OUT:?}"/*.html
mkdir -p "$OUT/src" "$OUT/probe"
if [ -n "$ELEMENTS_ZIP" ]; then
  unzip -q "$ELEMENTS_ZIP" -d "$OUT/src"
  [ -f "$OUT/src/digitalisimo-elements/pro-elements.php" ] || { echo "El ZIP no trae digitalisimo-elements/pro-elements.php"; exit 1; }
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
curl -s -m 180 "http://$host/?digi_fyg=seed&token=$TOKEN" > "$OUT/probe/seed.json"
grep -q '"template":[0-9]' "$OUT/probe/seed.json" || { echo "No se creó el contenido"; head -c 800 "$OUT/probe/seed.json"; exit 1; }
echo "== Sitio listo en $(( $(date +%s) - start )) s (puerto $PORT, PHP $PHPV)"
if [ -n "${HOLD:-}" ]; then echo "== HOLD: sitio en http://$host (token en $OUT/probe/token.txt)"; wait "$SERVER"; exit 0; fi
status=0
node "$D/run.mjs" "$host" "$OUT" || status=1
if grep -qE 'PHP Fatal error|Uncaught' "$OUT/server.log"; then echo "== Errores de PHP en el servidor"; grep -E 'PHP Fatal error|Uncaught' "$OUT/server.log" | head -5; status=1; fi
[ $status -eq 0 ] || { echo 'Fuentes locales y widgets globales con draft: ensayo con fallos'; exit 1; }
if [ -n "${EXPECT_FAIL:-}" ]; then echo "Con esa copia fallan sólo las comprobaciones esperadas ($(( $(date +%s) - start )) s)."; exit 0; fi
echo "Fuentes locales y widgets globales con draft validados en Playground en $(( $(date +%s) - start )) s."
