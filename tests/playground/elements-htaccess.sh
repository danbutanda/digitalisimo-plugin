#!/usr/bin/env bash
# .htaccess de DIGITALÍSIMO Elements en un Apache 2.4 de verdad (sin Playground ni root): baja apache2-bin y sus
# bibliotecas con `apt-get download` (o usa APACHE_ROOT, la carpeta donde ya están extraídos), lo levanta en
# 127.0.0.1:$PORT con el Elements de un ZIP (ZIP, por defecto el más nuevo de dist/) y recorre combinaciones de
# AllowOverride, Options y mod_rewrite. En cada una pide un .css del plugin, uno del núcleo, una guía .md del MCP del
# núcleo y la guía del kit de ventas, y un .css junto al .htaccess estándar de WordPress (enlaces permanentes).
# Comprueba:
#  - donde el .htaccess se aplica, los .css dan 200 y los .md 403;
#  - el .htaccess nunca rompe un sitio que el de WordPress no rompa ya: si un .css del plugin no da 200, el de junto al
#    .htaccess de WordPress tampoco (revisión del 2026-12-10: con `Require` daba 500 con «AllowOverride FileInfo» y con
#    «Limit Options FileInfo», la configuración del paquete wordpress de Ubuntu).
# Uso: bash tests/playground/elements-htaccess.sh   (ZIP=… APACHE_ROOT=… OUT=… PORT=18765)  → sale 0 si todo cuadra.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
OUT="${OUT:-$(mktemp -d)}"; PORT="${PORT:-18765}"
ZIP="${ZIP:-$(ls -t "$ROOT"/dist/digitalisimo-elements-[0-9]*.zip 2>/dev/null | head -1)}"
[ -f "$ZIP" ] || { echo "Falta el ZIP de Elements (ZIP=…)"; exit 1; }
if [ -z "${APACHE_ROOT:-}" ]; then
  APACHE_ROOT="$OUT/apache"; mkdir -p "$APACHE_ROOT" "$OUT/deb"
  ( cd "$OUT/deb" && apt-get download apache2-bin libapr1t64 libaprutil1t64 >/dev/null )
  for d in "$OUT"/deb/*.deb; do dpkg -x "$d" "$APACHE_ROOT"; done
fi
export LD_LIBRARY_PATH="$APACHE_ROOT/usr/lib/x86_64-linux-gnu"
BIN="$APACHE_ROOT/usr/sbin/apache2"; M="$APACHE_ROOT/usr/lib/apache2/modules"
WWW="$OUT/www"; rm -rf "$WWW"; mkdir -p "$WWW/wp-content/plugins" "$WWW/wp"
unzip -q "$ZIP" -d "$WWW/wp-content/plugins"
E="$WWW/wp-content/plugins/digitalisimo-elements"
[ -f "$E/.htaccess" ] || { echo "FALLA el ZIP no lleva digitalisimo-elements/.htaccess"; exit 1; }
printf '# BEGIN WordPress\n<IfModule mod_rewrite.c>\nRewriteEngine On\nRewriteBase /wp/\nRewriteRule ^index\\.php$ - [L]\nRewriteCond %%{REQUEST_FILENAME} !-f\nRewriteCond %%{REQUEST_FILENAME} !-d\nRewriteRule . /wp/index.php [L]\n</IfModule>\n# END WordPress\n' > "$WWW/wp/.htaccess"
echo 'a{}' > "$WWW/wp/a.css"
problems=0
run() { # run <AllowOverride> <Options> <rewrite 0|1>
  local rw=''; [ "$3" = 1 ] && rw="LoadModule rewrite_module $M/mod_rewrite.so"
  cat > "$OUT/httpd.conf" <<CONF
ServerRoot "$OUT"
Listen 127.0.0.1:$PORT
PidFile "$OUT/httpd.pid"
ErrorLog "$OUT/error.log"
LoadModule mpm_event_module $M/mod_mpm_event.so
LoadModule authz_core_module $M/mod_authz_core.so
LoadModule authz_host_module $M/mod_authz_host.so
LoadModule authn_core_module $M/mod_authn_core.so
LoadModule access_compat_module $M/mod_access_compat.so
LoadModule mime_module $M/mod_mime.so
$rw
TypesConfig /dev/null
AddType text/css .css
ServerName localhost
DocumentRoot "$WWW"
<Directory "$WWW">
  AllowOverride $1
  Options $2
  Require all granted
</Directory>
CONF
  "$BIN" -f "$OUT/httpd.conf" -k start
  for _ in $(seq 1 20); do curl -s -o /dev/null "http://127.0.0.1:$PORT/" && break; sleep 0.2; done
  local b="http://127.0.0.1:$PORT/wp-content/plugins/digitalisimo-elements" c=()
  for u in assets/css/fancy-list.css elementor/assets/css/frontend.min.css elementor/modules/mcp/static-resources/wordpress/best-practices.md modules/digitalisimo-sales/guide.md; do c+=("$(curl -s -o /dev/null -w '%{http_code}' "$b/$u")"); done
  local wp; wp="$(curl -s -o /dev/null -w '%{http_code}' "http://127.0.0.1:$PORT/wp/a.css")"
  "$BIN" -f "$OUT/httpd.conf" -k stop; for _ in $(seq 1 20); do [ -f "$OUT/httpd.pid" ] || break; sleep 0.2; done
  local line="AllowOverride=«$1» Options=«$2» rewrite=$3 → css ${c[0]} ${c[1]} · md ${c[2]} ${c[3]} · css junto a WordPress $wp"
  if [ "${c[0]}" != 200 ] || [ "${c[1]}" != 200 ]; then
    if [ "$wp" = 200 ]; then echo "FALLA $line (rompe lo que WordPress no rompe)"; problems=$((problems + 1)); else echo "ok    $line (WordPress tampoco sirve con esta configuración)"; fi
  elif [ "${c[2]}" = 403 ] && [ "${c[3]}" = 403 ]; then echo "ok    $line"
  elif [ "$1" = None ] || [ "$3" = 0 ]; then echo "ok    $line (Apache no lee el .htaccess o no tiene mod_rewrite: sin protección, sin error)"
  else echo "FALLA $line (los .md deberían dar 403)"; problems=$((problems + 1)); fi
}
run All FollowSymLinks 1
run All SymLinksIfOwnerMatch 1
run FileInfo FollowSymLinks 1
run "Limit Options FileInfo" FollowSymLinks 1
run "FileInfo Options Indexes" SymLinksIfOwnerMatch 1
run "AuthConfig Limit" FollowSymLinks 1
run All None 1
run None FollowSymLinks 1
run All FollowSymLinks 0
[ "$problems" = 0 ] && echo "El .htaccess de Elements protege los documentos y nunca rompe lo que el de WordPress no rompe." || exit 1
