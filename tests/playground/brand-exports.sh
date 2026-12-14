#!/usr/bin/env bash
# Marca propia (docs/MARCA_PROPIA.md, «Exportaciones»): con la marca en vigor, el kit (por la App y por WP-CLI) y el ZIP
# de varias plantillas salen con los nombres propios; con la marca apagada, ese kit y ese ZIP se importan con los del
# motor. En WordPress Playground (run-blueprint, sin servidor), nunca en producción. Manual: no corre en CI.
#
# Cuenta las apariciones de «elementor» que quedan en cada entrada de los ZIP y muestra su contexto: el contenido del
# cliente («Guía de Elementor (texto del cliente)») es la única que se espera.
#
# Uso: bash tests/playground/brand-exports.sh   (OUT=/var/tmp/digi-brand-exports por defecto)
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
export OUT="${OUT:-/var/tmp/digi-brand-exports}"
export TMPDIR="${TMPDIR:-$OUT/tmp}"
rm -rf "$OUT/probe" "$OUT/src" && mkdir -p "$OUT/probe" "$OUT/src" "$TMPDIR"
. "$ROOT/tests/playground/playground-cleanup.sh"
trap 'rm -rf "$OUT/src"; playground_cleanup' EXIT
CLI="${PLAYGROUND_CLI:-npx --yes @wp-playground/cli@3.1.56}"
cp -a "${ELEMENTS_DIR:-$ROOT/digitalisimo-elements}" "$OUT/src/digitalisimo-elements"
rm -rf "$OUT/src/digitalisimo-elements/bdthemes-element-pack"
cp "$ROOT/tests/playground/brand-exports/probe.php" "$ROOT/tests/playground/brand-exports/edit-php.php" "$OUT/probe/"
step() { printf '{"step":"runPHP","code":"<?php $GLOBALS[\\"digi_step\\"] = \\"%s\\"; require \\"/digi-probe/%s\\";"}' "$1" "${2:-probe.php}"; }
cat > "$OUT/blueprint.json" <<JSON
{"preferredVersions":{"php":"${PHP:-8.2}","wp":"latest"},"steps":[{"step":"defineWpConfigConsts","method":"rewrite-wp-config","consts":{"WP_ENVIRONMENT_TYPE":"local"}},$(step preparar),$(step kits),$(step sesion),$(step edit-lista edit-php.php),$(step edit-lote edit-php.php),$(step importar),$(step plantillas),$(step importar-plantillas)]}
JSON
$CLI run-blueprint --site-url=http://playground.test --blueprint="$OUT/blueprint.json" \
  --mount="$OUT/src/digitalisimo-elements:/wordpress/wp-content/plugins/digitalisimo-elements" \
  --mount="$OUT/probe:/digi-probe" > "$OUT/playground.log" 2>&1 || { echo "Playground terminó con error"; tail -20 "$OUT/playground.log"; }
cat "$OUT/probe/result.txt" 2>/dev/null || true
status=0
grep -qE '^FALLA' "$OUT/probe/result.txt" 2>/dev/null && status=1
grep -qE 'Fatal error|Uncaught' "$OUT/playground.log" && { grep -E 'Fatal error|Uncaught' "$OUT/playground.log" | head -5; status=1; }
# La pantalla de Plantillas con la capa del escritorio: el desplegable de acciones en lote conserva el valor que atiende
# el servidor (la capa sólo renombra `<input name="action">`).
if grep -q 'value="elementor_export_multiple_templates"' "$OUT/probe/lista.html" 2>/dev/null; then
  echo 'OK edit.php: el desplegable «Exportar» llega con elementor_export_multiple_templates'
else
  echo "FALLA edit.php: el desplegable no trae elementor_export_multiple_templates ($(grep -o 'value="[a-z_]*export[a-z_]*"' "$OUT/probe/lista.html" 2>/dev/null | sort -u | tr '\n' ' '))"; status=1
fi
grep -q 'name="_wpnonce"' "$OUT/probe/lista.html" 2>/dev/null || { echo 'FALLA edit.php: la pantalla no trae el nonce de la tabla'; status=1; }
rm -f "$OUT/probe/sesion.json"
for zip in kit-app kit-cli plantillas plantillas-edit; do
  f="$OUT/probe/$zip.zip"
  [ -s "$f" ] || { echo "FALLA no hay $zip.zip"; status=1; continue; }
  python3 -I - "$f" <<'PY' || status=1
import re, sys, zipfile
path = sys.argv[1]
z = zipfile.ZipFile(path)
total = 0
for name in z.namelist():
    if name.startswith('digitalisimo/media/') or name.startswith('digitalisimo/files/'):
        continue
    text = z.read(name).decode('utf-8', 'replace')
    clean = text.replace('Guía de Elementor (texto del cliente)', '').replace('Gu\\u00eda de Elementor (texto del cliente)', '')
    hits = [m.start() for m in re.finditer('elementor', clean + ' ' + name, re.I)]
    if hits:
        total += len(hits)
        ctx = sorted({(clean + ' ' + name)[max(0, h - 40):h + 40].replace('\n', ' ') for h in hits})
        print('  %s: %d · %s' % (name, len(hits), ' | '.join(ctx[:6])))
print('%s %s: %d entradas, %d apariciones fuera del contenido del cliente' % ('OK' if total == 0 else 'FALLA', path.split('/')[-1], len(z.namelist()), total))
sys.exit(0 if total == 0 else 1)
PY
done
exit $status
