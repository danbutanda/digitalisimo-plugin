#!/usr/bin/env bash
# `digitalisimo-ia/classic-content` (IA Tools) con el constructor real de DIGITALÍSIMO Elements en WordPress Playground,
# sin servidor ni Chrome (run-blueprint): un pie con una lista de íconos, un título, otra lista, una imagen y un widget de
# un complemento apagado; read con los controles reales; cambiar el texto y el enlace de un elemento de la lista (sólo
# esas claves, los hermanos byte por byte, revisión con el diseño nuevo, CSS y caché de elementos borrados, el pie se
# pinta con lo nuevo); javascript: y claves inventadas o de estilo no pasan; wp_kses_post real; la imagen por la de la
# biblioteca; deshacer; una persona colaboradora no lo cambia ni lo lee. Y lo de la revisión crítica: cerrado con los
# controles optimizados del frente; nada avanzado, de diseño ni de formularios; el & tal cual; texto largo recortado y
# find/replace; un mapa (iframe) no se pierde; otro elemento con JSON raro byte por byte; sección con condiciones;
# condición del pie de foto; editor abierto por la misma persona; papelera al deshacer; sin HTML libre, lo de fuera de
# settings y las claves de CSS, JS, webhooks, redirecciones, correos y direcciones de otros widgets no cambian en silencio,
# y una página típica sigue pasando (fallan con a6d4b2ca). Lo de
# tests/ia-assistant-contenido-clasico.php, pero con WordPress y el constructor de verdad.
# Uso: bash tests/playground/ia-classic-content.sh   → resultados en $OUT (por defecto /var/tmp/digi-classic-content)
#      (en la PC: bash /var/tmp/digi-wt/pc-run.sh <worktree> -- bash tests/playground/ia-classic-content.sh)
#   ELEMENTS_DIR, IA_DIR   las copias a probar (por defecto las del repositorio; IA_DIR de main para ver que falla)
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
. "$ROOT/tests/playground/playground-cleanup.sh"
trap playground_cleanup EXIT
OUT="${OUT:-/var/tmp/digi-classic-content}"
CLI="${PLAYGROUND_CLI:-npx --yes @wp-playground/cli@3.1.56}"
mkdir -p "$OUT" && rm -f "$OUT/result.json"
cp "$ROOT/tests/playground/ia-classic-content/probe.php" "$OUT/probe.php"
q="'"
cat > "$OUT/blueprint.json" <<JSON
{"preferredVersions":{"php":"${PHP:-8.3}","wp":"latest"},"steps":[
{"step":"runPHP","code":"<?php require ${q}/wordpress/wp-load.php${q}; require_once ABSPATH . ${q}wp-admin/includes/plugin.php${q}; activate_plugin( ${q}digitalisimo-elements/pro-elements.php${q} ); activate_plugin( ${q}digitalisimo.chatbot/digitalisimo-chatbot.php${q} ); update_option( ${q}elementor_onboarded${q}, true );"},
{"step":"runPHP","code":"<?php require ${q}/wordpress/wp-content/probe/probe.php${q};"}]}
JSON
node -e 'JSON.parse(require("fs").readFileSync(process.argv[1], "utf8"))' "$OUT/blueprint.json" || { echo "blueprint.json no es JSON válido"; exit 1; }
$CLI run-blueprint --site-url=http://playground.test --blueprint="$OUT/blueprint.json" \
  --mount="${ELEMENTS_DIR:-$ROOT/digitalisimo-elements}:/wordpress/wp-content/plugins/digitalisimo-elements" \
  --mount="${IA_DIR:-$ROOT/digitalisimo-ia-tools}:/wordpress/wp-content/plugins/digitalisimo.chatbot" \
  --mount="$OUT:/wordpress/wp-content/probe" > "$OUT/playground.log" 2>&1 || { tail -20 "$OUT/playground.log"; exit 1; }
[ -s "$OUT/result.json" ] || { echo "La sonda no dejó result.json"; tail -20 "$OUT/playground.log"; exit 1; }
node -e '
const r = require(process.argv[1]);
for (const f of r.failed) console.log("FALLA  " + f);
console.log(r.failures ? `\n${r.failures} de ${r.checks} comprobaciones fallan (WordPress ${r.wp}).` : `\nContenido de widgets clásicos: ${r.checks} comprobaciones correctas (WordPress ${r.wp}).`);
process.exit(r.failures ? 1 : 0);
' "$OUT/result.json"
