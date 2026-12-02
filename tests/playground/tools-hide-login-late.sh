#!/usr/bin/env bash
# «Ocultar acceso» de DIGITALÍSIMO Tools con las constantes de la caché definidas DESPUÉS de wp-settings.php, en
# WordPress Playground (servidor real, peticiones HTTP): el caso del .lat del 2026-12-02. wp-config.php define
# WP_REDIS_PREFIX después del require de wp-settings.php y un drop-in de prueba (tools-hide-login-late/object-cache.php),
# como Redis Object Cache, lee la constante en cada clave: lo que corre dentro de wp-settings.php va a un espacio y lo de
# después, a otro. Antes de entrar, las metas de la cuenta 1 están en los dos (como en el .lat).
#  1. /wp-login.php da 404, /wp-admin sin sesión va a la portada y /entrar/ muestra el formulario.
#  2. Entrar por /entrar/ y abrir /wp-admin/: el escritorio, no 302 a /entrar/?…&reauth=1 (el fallo del .lat).
#  3. Esa misma carga del escritorio mueve las constantes antes de «That's all» (copia previa, PHP válido) y la siguiente
#     ya arranca con ellas; el registro queda «done»; nunca un vaciado global.
#  4. Salir, /wp-admin sin sesión otra vez a la portada, volver a entrar, contraseña olvidada y contraseña equivocada.
# Uso: bash tests/playground/tools-hide-login-late.sh   (PHPV=8.2|7.4; TOOLS=<otra copia de Tools> para ver el fallo de antes)
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
export TMPDIR="${TMPDIR:-/tmp}"
. "$ROOT/tests/playground/playground-cleanup.sh"
PHPV="${PHPV:-8.2}"
CLI="${PLAYGROUND_CLI:-npx --yes @wp-playground/cli@3.1.56}"
PORT="${PORT:-9521}"
TOOLS="${TOOLS:-$ROOT/digitalisimo-tools}"
RUN="$(mktemp -d)"; mkdir -p "$RUN/x" "$RUN/cache"; cp "$ROOT/tests/playground/tools-hide-login-late/"*.php "$RUN/x/"
SERVER=''
stop_server() { [ -n "$SERVER" ] && kill "$SERVER" 2>/dev/null || true; fuser -k -n tcp "$PORT" >/dev/null 2>&1 || true; SERVER=''; }
trap 'stop_server; playground_cleanup; rm -rf "$RUN"' EXIT
for try in $(seq "$PORT" $(( PORT + 40 ))); do fuser -n tcp "$try" >/dev/null 2>&1 || { PORT="$try"; break; }; done
steps=''
for step in site cache prime; do steps="$steps,{\"step\":\"runPHP\",\"code\":\"<?php putenv('DIGI_STEP=$step'); require '/digi-x/setup.php';\"}"; done
cat > "$RUN/blueprint.json" <<JSON
{"preferredVersions":{"php":"$PHPV","wp":"latest"},"steps":[
{"step":"activatePlugin","pluginPath":"digitalisimo-tools/digitalisimo-tools.php"},
{"step":"runPHP","code":"<?php putenv('DIGI_STEP=config'); require '/digi-x/setup.php';"}$steps]}
JSON
$CLI server --port="$PORT" --workers=2 --php="$PHPV" --site-url="http://127.0.0.1:$PORT" --blueprint="$RUN/blueprint.json" \
  --mount="$TOOLS:/wordpress/wp-content/plugins/digitalisimo-tools" --mount="$RUN/x:/digi-x" --mount="$RUN/cache:/digi-cache" \
  > "$RUN/server.log" 2>&1 &
SERVER=$!
ready=0
for i in $(seq 1 200); do
  sleep 3
  kill -0 "$SERVER" 2>/dev/null || break
  [ -f "$RUN/x/setup-error.txt" ] && break
  if [ -s "$RUN/x/setup.json" ] && [ "$(curl -s -o /dev/null -w '%{http_code}' -m 60 "http://127.0.0.1:$PORT/?digi_probe=1")" = 200 ]; then ready=1; break; fi
done
if [ "$ready" != 1 ]; then echo "FALLA: Playground no quedó listo"; cat "$RUN/x/setup-error.txt" 2>/dev/null || true; tail -30 "$RUN/server.log"; exit 1; fi
fail=0
node "$ROOT/tests/playground/tools-hide-login-late/check.mjs" "$PORT" "$RUN" || fail=1
if grep -qE 'Fatal error|Uncaught' "$RUN/server.log"; then echo "FALLA: errores de PHP en el servidor"; grep -E 'Fatal error|Uncaught' "$RUN/server.log" | head -5; fail=1; fi
exit $fail
