#!/usr/bin/env bash
# Carga de DIGITALÍSIMO Seguridad · Comentarios en WordPress Playground (servidor real, peticiones HTTP), el caso de
# producción del 2026-12-03 (579 mil comentarios de spam auto-aprobados en un sitio):
#  1. Siembra COUNT (600 mil de fábrica) comentarios de spam publicados en una entrada (cirílico y dos enlaces; uno de
#     cada diez con una meta), 30 comentarios legítimos, 20 reseñas legítimas de un producto y 50 notas de pedido con
#     texto de spam a propósito.
#  2. «No rompe SEO»: con la protección activa, un Googlebot entra con 200 a la portada, a una entrada, al sitemap y a
#     robots.txt.
#  3. Un robot que manda directo a wp-comments-post.php (sin ficha) recibe 403 y no se guarda nada; uno que llena el campo
#     trampa queda en spam; una lectora real (abre la entrada, espera y envía con la ficha del HTML) se publica.
#  4. Limpiar «los que no pasan las reglas»: una petición por tramo, como la barra de progreso, con memory_limit=128M y
#     max_execution_time=30. Ninguna petición pasa de 30 s ni se queda sin memoria; al final no queda spam, siguen las
#     notas, las reseñas y los legítimos, y comment_count es el real.
#  5. Deshacer: vuelve todo (mismo total, mismas metas, misma suma de IDs) y comment_count otra vez el real.
# Uso: bash tests/playground/security-comments-load.sh   (PHPV=8.2|7.4|8.5, COUNT=600000, SEED=50000 por petición)
# Pesada: correrla en la PC de pruebas con security-comments-load-pc.sh (copia sólo lo que usa, ~1 MB, en lugar del
# repositorio entero) y, larga, con systemd-run. La base SQLite y los respaldos viven en la memoria de Playground: con
# 600 mil, unos 1–1.5 GB de RAM en la PC y casi nada de disco.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
export TMPDIR="${TMPDIR:-/tmp}"
. "$ROOT/tests/playground/playground-cleanup.sh"
PHPV="${PHPV:-8.2}"
COUNT="${COUNT:-600000}"
SEED="${SEED:-50000}"
CLI="${PLAYGROUND_CLI:-npx --yes @wp-playground/cli@3.1.56}"
PORT="${PORT:-9561}"
RUN="$(mktemp -d)"; mkdir -p "$RUN/x"; cp "$ROOT/tests/playground/security-comments-load/probe.php" "$RUN/x/"
SERVER=''
stop_server() { [ -n "$SERVER" ] && kill "$SERVER" 2>/dev/null || true; fuser -k -n tcp "$PORT" >/dev/null 2>&1 || true; SERVER=''; }
trap 'stop_server; playground_cleanup; rm -rf "$RUN"' EXIT
for try in $(seq "$PORT" $(( PORT + 40 ))); do fuser -n tcp "$try" >/dev/null 2>&1 || { PORT="$try"; break; }; done
URL="http://127.0.0.1:$PORT"
cat > "$RUN/blueprint.json" <<JSON
{"preferredVersions":{"php":"$PHPV","wp":"latest"},"steps":[
{"step":"activatePlugin","pluginPath":"digitalisimo-security/digitalisimo-security.php"},
{"step":"runPHP","code":"<?php @mkdir('/wordpress/wp-content/mu-plugins'); copy('/digi-x/probe.php', '/wordpress/wp-content/mu-plugins/digi-probe.php'); file_put_contents('/digi-x/setup.json', '{\"ok\":true}');"}]}
JSON
$CLI server --port="$PORT" --workers=1 --php="$PHPV" --site-url="$URL" --blueprint="$RUN/blueprint.json" \
  --mount="$ROOT/digitalisimo-security:/wordpress/wp-content/plugins/digitalisimo-security" --mount="$RUN/x:/digi-x" \
  > "$RUN/server.log" 2>&1 &
SERVER=$!
ready=0
for i in $(seq 1 200); do
  sleep 3
  kill -0 "$SERVER" 2>/dev/null || break
  if [ -s "$RUN/x/setup.json" ] && curl -s -m 60 "$URL/?digi_probe=ping" | grep -q '"ready":true'; then ready=1; break; fi
done
if [ "$ready" != 1 ]; then echo "FALLA: Playground no quedó listo"; tail -30 "$RUN/server.log"; exit 1; fi
probe() { curl -s -m 900 "$URL/?digi_probe=$1"; }
json() { php -r '$d=json_decode(stream_get_contents(STDIN),true); $k=explode(".",$argv[1]); foreach($k as $p){ $d=is_array($d)&&array_key_exists($p,$d)?$d[$p]:null; } echo is_scalar($d)?(is_bool($d)?($d?"true":"false"):$d):json_encode($d);' "$1"; }
fail=0
bad() { echo "FALLA $*"; fail=1; }

# 1. Siembra.
t0=$(date +%s); from=1; clean=''
while [ "$from" -le "$COUNT" ]; do
  n=$SEED; [ $(( from + n - 1 )) -gt "$COUNT" ] && n=$(( COUNT - from + 1 ))
  out="$(probe "seed&from=$from&n=$n")"
  [ "$(echo "$out" | json seeded)" = "$n" ] || { echo "FALLA: siembra desde $from: $out"; tail -20 "$RUN/server.log"; exit 1; }
  [ -z "$clean" ] && clean="$(echo "$out" | json clean)"
  from=$(( from + n ))
done
before="$(probe verify)"
echo "Sembrados $COUNT en $(( $(date +%s) - t0 )) s: $(echo "$before" | json total) comentarios, $(echo "$before" | json metas) metas, comment_count $(echo "$before" | json counts)"

# 2. «No rompe SEO»: Googlebot con 200.
UA='Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'
for path in "/" "/?p=$clean" "/wp-sitemap.xml" "/robots.txt"; do
  code="$(curl -s -L -o /dev/null -w '%{http_code}' -m 120 -A "$UA" "$URL$path")"
  [ "$code" = 200 ] || bad "2: Googlebot en $path dio $code"
done

# 3. Robots y una lectora real.
code="$(curl -s -o "$RUN/bot.html" -w '%{http_code}' -m 120 -d "comment_post_ID=$clean&author=Robot%20directo&email=r1@bot.example&comment=Gran%20sitio%20visita%20mi%20web" "$URL/wp-comments-post.php")"
[ "$code" = 403 ] || bad "3: el POST directo sin ficha dio $code (se esperaba 403)"
page="$(curl -s -L -m 120 "$URL/?p=$clean" || true)"
token="$(printf '%s' "$page" | grep -o 'name="digi_cmt_ficha" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"$//' || true)"
[ -n "$token" ] || bad "3: la entrada no trae la ficha en su formulario"
grep -q 'name="digi_cmt_hp"' <<<"$page" || bad "3: la entrada no trae el campo trampa"
sleep 4
curl -s -o /dev/null -m 120 -d "comment_post_ID=$clean&author=Robot%20trampa&email=r2@bot.example&comment=Hola%20que%20tal&digi_cmt_hp=http://x.example&digi_cmt_ficha=$token" "$URL/wp-comments-post.php"
sleep 16   # WordPress frena dos comentarios desde la misma IP en menos de 15 s (check_comment_flood).
code="$(curl -s -o /dev/null -w '%{http_code}' -m 120 -d "comment_post_ID=$clean&author=Lectora%20real&email=lectora@example.com&comment=Muy%20clara%20la%20explicaci%C3%B3n%2C%20gracias.&digi_cmt_hp=&digi_cmt_ficha=$token" "$URL/wp-comments-post.php")"
[ "$code" = 302 ] || bad "3: la lectora real dio $code (se esperaba 302)"
v="$(probe verify)"
[ "$(echo "$v" | json bots)" = 1 ] && [ "$(echo "$v" | json bot_spam)" = 1 ] || bad "3: el robot directo no debe guardarse y el de la trampa debe quedar en spam: $(echo "$v" | json bots) / $(echo "$v" | json bot_spam)"
[ "$(echo "$v" | json human)" = 1 ] || bad "3: la lectora real debe quedar publicada: '$(echo "$v" | json human)'"
before="$v"

# Avanza un trabajo tramo a tramo y anota el peor tiempo y la memoria máxima.
drive() {
  local steps=0 maxs=0 maxm=0 out running secs peak
  while :; do
    out="$(probe step)" || { bad "$1: una petición falló"; break; }
    secs="$(echo "$out" | json secs)"; peak="$(echo "$out" | json peak)"
    [ -n "$peak" ] || { bad "$1: respuesta inválida (¿sin memoria o sin tiempo?): ${out:0:300}"; tail -20 "$RUN/server.log"; break; }
    steps=$(( steps + 1 ))
    php -r 'exit($argv[1] > $argv[2] ? 0 : 1);' "$secs" "$maxs" && maxs="$secs"
    [ "$peak" -gt "$maxm" ] && maxm="$peak"
    err="$(echo "$out" | json progress.error)"
    if [ -n "$err" ] || [ "$(echo "$out" | json progress.busy)" = true ]; then
      stuck=$(( ${stuck:-0} + 1 ))
      [ "$stuck" -le 3 ] && echo "  $1: tramo sin avance (ocupado=$(echo "$out" | json progress.busy), candado=$(echo "$out" | json lock)): $err"
      [ "$stuck" -lt 40 ] || { bad "$1: 40 tramos seguidos sin avanzar: $err"; break; }
    else stuck=0; fi
    running="$(echo "$out" | json progress.running)"
    [ $(( steps % 25 )) = 0 ] && echo "  $1: $(echo "$out" | json progress.percent)% $(echo "$out" | json progress.message)"
    [ "$running" = true ] || { echo "  $1: $(echo "$out" | json progress.message) ($steps peticiones, la más lenta ${maxs} s, memoria máxima $(( maxm / 1048576 )) MB)"; break; }
    [ "$steps" -lt 5000 ] || { bad "$1: no terminó en 5000 tramos"; break; }
  done
  php -r 'exit($argv[1] <= 30 ? 0 : 1);' "$maxs" || bad "$1: una petición tardó ${maxs} s (máximo 30)"
  [ "$maxm" -lt $(( 128 * 1048576 )) ] || bad "$1: memoria $maxm"
}

# 4. Limpiar.
t0=$(date +%s)
s="$(probe "start&kind=clean&filter=rules")"; [ -z "$(echo "$s" | json error)" ] || bad "4: no empezó: $s"
run="$(echo "$s" | json id)"
drive limpiar
echo "  limpiar: $(( $(date +%s) - t0 )) s"
a="$(probe verify)"
[ "$(echo "$a" | json spam)" = 0 ] || bad "4: queda spam: $(echo "$a" | json spam)"
[ "$(echo "$a" | json notes)" = 50 ] && [ "$(echo "$a" | json reviews)" = 20 ] && [ "$(echo "$a" | json legit)" = 30 ] || bad "4: notas, reseñas o legítimos tocados: $a"
[ "$(echo "$a" | json counts)" = "$(echo "$a" | json real)" ] || bad "4: comment_count $(echo "$a" | json counts) y reales $(echo "$a" | json real)"
[ "$(echo "$a" | json metas)" = 70 ] || bad "4: deben quedar sólo las 70 metas de reseñas y notas: $(echo "$a" | json metas)"

# 5. Deshacer.
t0=$(date +%s)
s="$(probe "start&kind=undo&run=$run")"; [ -z "$(echo "$s" | json error)" ] || bad "5: no empezó: $s"
drive deshacer
echo "  deshacer: $(( $(date +%s) - t0 )) s"
u="$(probe verify)"
for k in total metas id_sum notes reviews legit spam; do
  [ "$(echo "$u" | json $k)" = "$(echo "$before" | json $k)" ] || bad "5: $k antes $(echo "$before" | json $k) y después $(echo "$u" | json $k)"
done
[ "$(echo "$u" | json counts)" = "$(echo "$u" | json real)" ] || bad "5: comment_count $(echo "$u" | json counts) y reales $(echo "$u" | json real)"
probe "forget&run=$run" > /dev/null || true
if grep -qE 'Fatal error|Uncaught|Allowed memory' "$RUN/server.log"; then bad "errores de PHP en el servidor"; grep -E 'Fatal error|Uncaught|Allowed memory' "$RUN/server.log" | head -5; fi
[ "$fail" = 0 ] && echo "OK security-comments-load (Playground PHP $PHPV): $COUNT comentarios limpiados y restaurados; robots rechazados, lectora real publicada, Googlebot con 200"
exit $fail
