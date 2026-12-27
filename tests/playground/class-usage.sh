#!/usr/bin/env bash
# Uso de las clases globales con memoria y tiempo acotados (`GET /elementor/v1/global-classes/usage`) en un WordPress de
# verdad: Playground con run-blueprint, sin Chrome; un proceso PHP por paso (class-usage/probe.php).
#   C1  la respuesta es la del núcleo (clases, documentos, tipos, totales y elementos) y sube mucha menos memoria
#   C2  la segunda petición sale del resultado guardado
#   C3  guardar un documento (Document::save()), mandarlo a la papelera o escribir su metadato vuelve a leer sólo eso
#   C4  sin tiempo: 503 y el evento de WP-Cron termina el recuento por tramos, con el mismo resultado
#   C5  con el resultado topado, los totales por clase siguen siendo los del núcleo
#   C7  una clase nueva que varias entradas ya nombraban sale con su uso sin recontar el sitio
#   C6  el registro de errores de Tools atribuye a Elements un fatal de WordPress en esa ruta o en el guardado del editor
# Sirve también para comprobar las consultas propias contra una base de datos real (aquí SQLite; en producción MySQL).
# Uso: bash tests/playground/class-usage.sh   → $OUT/result.json (por defecto $TMPDIR/digi-class-usage)
#      DIGI_DOCS=300 número de entradas · LIVE=1 monta el árbol sin copiar
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
export TMPDIR="${TMPDIR:-/tmp}"
. "$ROOT/tests/playground/playground-cleanup.sh"
trap playground_cleanup EXIT
OUT="${OUT:-$TMPDIR/digi-class-usage}"
CLI="${PLAYGROUND_CLI:-npx --yes @wp-playground/cli@3.1.56}"
N="$ROOT/tests/playground/class-usage"
STARTED="$(date +%s)"
rm -rf "$OUT" && mkdir -p "$OUT"
if [ "${LIVE:-0}" = 1 ]; then
  ELEMENTS="$ROOT/digitalisimo-elements"; TOOLS="$ROOT/digitalisimo-tools"
else
  mkdir -p "$OUT/src"; cp -a "$ROOT/digitalisimo-elements" "$OUT/src/"; cp -a "$ROOT/digitalisimo-tools" "$OUT/src/"
  ELEMENTS="$OUT/src/digitalisimo-elements"; TOOLS="$OUT/src/digitalisimo-tools"
fi
cp "$N/probe.php" "$OUT/"
json='{"steps":['
first=1
for step in setup seed ask-1 ask-2 edit ask-3 clase tramos tope tools; do
  [ $first = 1 ] || json="$json,"
  first=0
  json="$json{\"step\":\"runPHP\",\"code\":\"<?php putenv('DIGI_STEP=$step'); putenv('DIGI_DOCS=${DIGI_DOCS:-300}'); require '/wordpress/wp-content/probe/probe.php';\"}"
done
echo "$json]}" > "$OUT/blueprint.json"
$CLI run-blueprint --site-url=http://playground.test --blueprint="$OUT/blueprint.json" \
  --mount="$ELEMENTS:/wordpress/wp-content/plugins/digitalisimo-elements" \
  --mount="$TOOLS:/wordpress/wp-content/plugins/digitalisimo-tools" \
  --mount="$OUT:/wordpress/wp-content/probe" > "$OUT/blueprint.log" 2>&1 || { tail -30 "$OUT/blueprint.log"; [ -s "$OUT/fatal.log" ] && cat "$OUT/fatal.log"; exit 1; }
status=0
node -e '
const r = JSON.parse(require("fs").readFileSync(process.argv[1] + "/result.json", "utf8"));
const a = r["ask-1"] || {}, b = r["ask-2"] || {}, c = r["ask-3"] || {};
console.log(`Documentos: ${r.docs} · pasos: ${(r.steps || []).join(", ")}`);
console.log(`C1 primera petición: ${a.mb} MB, ${a.queries} consultas, ${a.seconds} s (núcleo: ${a.core_mb} MB) · igual que el núcleo: ${a.same} · documentos anotados tras nuestra ruta: ${a.marks}; tras la del núcleo: ${a.marks_after_core}`);
console.log(`C2 segunda petición: ${b.source}, ${b.mb} MB, ${b.queries} consultas (núcleo: ${b.core_mb} MB)`);
console.log(`C3 tras los cambios: ${c.source}, ${c.queries} consultas · igual que el núcleo: ${c.same}`);
console.log(`C7 clase nueva que ya nombraban: ${JSON.stringify(r.clase || {})}`);
console.log(`C4 por tramos: ${JSON.stringify(r.tramos || {})}`);
console.log(`C5 topado: ${JSON.stringify(r.tope || {})}`);
console.log(`C6 Tools: ${JSON.stringify(Object.fromEntries(Object.entries(r.tools || {}).map(([k, v]) => [k, `${v.kind}:${v.folder}:${v.via}`])))}`);
const expected = ["setup", "seed", "ask-1", "ask-2", "edit", "ask-3", "clase", "tramos", "tope", "tools"];
const problems = [...(r.problems || [])];
if (JSON.stringify(r.steps) !== JSON.stringify(expected)) problems.push("No corrieron todos los pasos: " + JSON.stringify(r.steps));
for (const p of problems) console.log("FALLA " + p);
console.log(problems.length ? `class-usage: ${problems.length} fallas` : "class-usage: OK");
process.exit(problems.length ? 1 : 0);
' "$OUT" || status=$?
if [ -s "$OUT/fatal.log" ]; then echo "Errores fatales:"; cat "$OUT/fatal.log"; status=1; fi
echo "Duración: $(( $(date +%s) - STARTED )) s"
exit $status
