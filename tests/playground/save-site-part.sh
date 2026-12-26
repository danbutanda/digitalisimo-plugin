#!/usr/bin/env bash
# Guardar una parte del sitio (cabecera) en un sitio con miles de entradas visitadas, en un WordPress de verdad con
# Elements, SEO, IA Tools y Tools (Playground con run-blueprint, sin Chrome; un proceso PHP por paso).
#   P1  una visita a una entrada apunta la cabecera como incrustada en ella (lo hace el núcleo)
#   P2  con el gancho del núcleo, guardar la cabecera cuesta consultas por cada entrada visitada; una página, no
#   P3  con nuestro reemplazo (`Front\Style_Relations`), un número de consultas parecido al de una página
#   P4  en los dos casos los estilos de todas las entradas quedan invalidados y sus archivos CSS borrados
#   P5  publicar la cabecera con `publish-document` del MCP cuando sólo promueve el autoguardado (sin `Document::save()`):
#       una entrada visitada entre el cambio y la publicación sale con los estilos de la clase nueva de la cabecera
# Los plugins se montan desde copias, y cada paso corre sin salida a internet, sin WP-Cron y sin actualizaciones.
# Uso: bash tests/playground/save-site-part.sh   → $OUT/result.json (por defecto $TMPDIR/digi-save-site-part)
#      DIGI_DOCS=1500 número de entradas · ANTES=0 salta las corridas con el gancho del núcleo (tardan minutos con miles)
#      PROMOTE_ANTES=1 corre P5 sin el aviso de Css_Sync a las páginas que pintan el documento (reproduce el problema)
#      PLAYGROUND_WP=<versión o URL del zip> fija el WordPress (sin él, el último: Playground lo pregunta a wordpress.org)
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
export TMPDIR="${TMPDIR:-/tmp}"
. "$ROOT/tests/playground/playground-cleanup.sh"
trap playground_cleanup EXIT
OUT="${OUT:-$TMPDIR/digi-save-site-part}"
CLI="${PLAYGROUND_CLI:-npx --yes @wp-playground/cli@3.1.56}"
rm -rf "$OUT" && mkdir -p "$OUT/src"
cp "$ROOT/tests/playground/save-site-part/probe.php" "$OUT/"
for plugin in digitalisimo-elements digitalisimo-seo digitalisimo-ia-tools digitalisimo-tools; do cp -a "$ROOT/$plugin" "$OUT/src/"; done
STEPS="setup seed visit"
[ "${ANTES:-1}" = 0 ] || STEPS="$STEPS antes-page antes-header antes-publish"
STEPS="$STEPS ahora-page ahora-header ahora-publish promote-stage promote-visit promote-publish promote-check"
json='{'
[ -z "${PLAYGROUND_WP:-}" ] || json="$json\"preferredVersions\":{\"php\":\"latest\",\"wp\":\"$PLAYGROUND_WP\"},"
json="$json\"steps\":["; first=1
for step in $STEPS; do
  [ $first = 1 ] || json="$json,"; first=0
  json="$json{\"step\":\"runPHP\",\"code\":\"<?php putenv('DIGI_STEP=$step'); putenv('DIGI_DOCS=${DIGI_DOCS:-1500}'); putenv('DIGI_PROMOTE_ANTES=${PROMOTE_ANTES:-0}'); require '/wordpress/wp-content/probe/probe.php';\"}"
done
echo "$json]}" > "$OUT/blueprint.json"
$CLI run-blueprint --site-url=http://playground.test --blueprint="$OUT/blueprint.json" \
  --mount="$OUT/src/digitalisimo-elements:/wordpress/wp-content/plugins/digitalisimo-elements" \
  --mount="$OUT/src/digitalisimo-seo:/wordpress/wp-content/plugins/digitalisimo-seo" \
  --mount="$OUT/src/digitalisimo-ia-tools:/wordpress/wp-content/plugins/digitalisimo.chatbot" \
  --mount="$OUT/src/digitalisimo-tools:/wordpress/wp-content/plugins/digitalisimo-tools" \
  --mount="$OUT:/wordpress/wp-content/probe" > "$OUT/blueprint.log" 2>&1 || { tail -30 "$OUT/blueprint.log"; [ -s "$OUT/fatal.log" ] && cat "$OUT/fatal.log"; exit 1; }
status=0
DOCS="${DIGI_DOCS:-1500}" WANT="$STEPS" node -e '
const r = JSON.parse(require("fs").readFileSync(process.argv[1] + "/result.json", "utf8")), runs = r.runs || {}, p = [...(r.problems || [])];
for (const [k, v] of Object.entries(runs)) console.log(`${k}: ${v.seconds} s, ${v.queries} consultas, ${v.option_reads} lecturas de las opciones de estilos, ${v.posts_with_valid_styles} entradas con estilos válidos, ${v.css_files_left} de ${v.css_files_before} archivos CSS`);
if ((r.steps || []).join(" ") !== process.env.WANT) p.push("No corrieron todos los pasos: " + (r.steps || []).join(" "));
for (const k of ["header", "publish"]) {
  const now = runs["ahora-" + k], was = runs["antes-" + k];
  if (now && (!now.ok || now.option_reads > 60 || now.posts_with_valid_styles || now.css_files_left || now.css_files_before < +process.env.DOCS)) p.push(`ahora-${k}: ${JSON.stringify(now)}`);
  if (was && (was.option_reads < +process.env.DOCS || was.posts_with_valid_styles || was.css_files_left)) p.push(`antes-${k} no reproduce el problema: ${JSON.stringify(was)}`);
}
const pr = r.promote || {};
console.log("P5 " + JSON.stringify(pr));
if (!(pr.visit && pr.visit.valid && !/ff0000/i.test(pr.visit.css || ""))) p.push("P5: la visita entre el cambio y la publicación no dejó válidos los estilos con las clases de la cabecera publicada: " + JSON.stringify(pr.visit));
if (!(pr.publish && pr.publish.header_uses && !pr.publish.autosave_left)) p.push("P5: publish-document no promovió el autoguardado: " + JSON.stringify(pr.publish));
const stale = !!(pr.publish && pr.publish.valid) || !(pr.check && /ff0000/i.test(pr.check.css || ""));
if (process.env.PROMOTE_ANTES === "1" ? !stale : stale) p.push((process.env.PROMOTE_ANTES === "1" ? "P5 (sin el aviso) no reproduce el problema: " : "P5: la entrada visitada entre el cambio y la publicación se queda sin los estilos de la clase nueva de la cabecera: ") + JSON.stringify({ publish: pr.publish, check: pr.check }));
for (const x of p) console.log("FALLA " + x);
console.log(p.length ? `save-site-part: ${p.length} fallas` : "save-site-part: OK");
process.exit(p.length ? 1 : 0);
' "$OUT" || status=$?
if [ -s "$OUT/fatal.log" ]; then echo "Errores fatales:"; cat "$OUT/fatal.log"; status=1; fi
exit $status
