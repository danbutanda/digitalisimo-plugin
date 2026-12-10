#!/usr/bin/env bash
# Fase 1 de «eliminar todo rastro» (2026-12-09, con la revisión del 2026-12-10) en WordPress Playground, sin Chrome, con
# Elements (núcleo incluido, marca propia apagada), Tools, Site Kit real (SITEKIT_DIR, la carpeta google-site-kit de su
# ZIP de wordpress.org; sin ella se prueba sin Site Kit) y un mu-plugin que imprime los comentarios de Site Kit como él y
# reescribe el título con un búfer de template_redirect a wp_footer:
#  1. /wp-json/ no lista espacios ni rutas `elementor*` (siguen registradas); GET y OPTIONS del índice de cada espacio
#     del motor, en su caja, con la primera letra y todo en mayúsculas, sin sesión responden igual que una ruta
#     inexistente (GET: 404 sin cabecera Allow; OPTIONS: 200 con `[]` y sin Allow, como WordPress), y `/wp/v2?namespace=<espacio>` lo mismo que un espacio inexistente; un
#     suscriptor tampoco lo ve, un colaborador y un administrador sí; una ruta del editor llamada directo
#     (`default-styles`) responde igual (200 con permiso, 401 sin sesión).
#  2. Portada y acceso sin meta generator (ni la de Site Kit) ni el texto de sus comentarios, con su verificación y su
#     script; el búfer del tercero llega completo; los feeds rss2 y atom sin `<generator>`.
# Uso: SITEKIT_DIR=<…>/google-site-kit bash tests/playground/rastro-fase1.sh  (PHPV=8.2)  → sale 0 si todo cuadra.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
export TMPDIR="${TMPDIR:-/tmp}"
. "$ROOT/tests/playground/playground-cleanup.sh"
trap playground_cleanup EXIT
PHPV="${PHPV:-8.2}"
CLI="${PLAYGROUND_CLI:-npx --yes @wp-playground/cli@3.1.56}"
RUN="$(mktemp -d)"; cp "$ROOT/tests/playground/rastro-fase1/"* "$RUN/"
mkdir -p "$RUN/mu"; mv "$RUN/sitekit.php" "$RUN/mu/"
SK_STEP=''; SK_MOUNT=()
if [ -n "${SITEKIT_DIR:-}" ]; then
  [ -f "$SITEKIT_DIR/google-site-kit.php" ] || { echo "SITEKIT_DIR no es la carpeta google-site-kit"; exit 1; }
  SK_STEP='{"step":"activatePlugin","pluginPath":"google-site-kit/google-site-kit.php"},'
  SK_MOUNT=(--mount="$SITEKIT_DIR:/wordpress/wp-content/plugins/google-site-kit")
fi
cat > "$RUN/blueprint.json" <<JSON
{"preferredVersions":{"php":"$PHPV","wp":"latest"},"steps":[
{"step":"activatePlugin","pluginPath":"digitalisimo-elements/pro-elements.php"},
{"step":"activatePlugin","pluginPath":"digitalisimo-tools/digitalisimo-tools.php"},$SK_STEP
{"step":"runPHP","code":"<?php require '/digi-rf/probe.php';"}]}
JSON
$CLI run-blueprint --php="$PHPV" --blueprint="$RUN/blueprint.json" --mount="$ROOT/digitalisimo-elements:/wordpress/wp-content/plugins/digitalisimo-elements" --mount="$ROOT/digitalisimo-tools:/wordpress/wp-content/plugins/digitalisimo-tools" "${SK_MOUNT[@]}" --mount="$RUN/mu:/wordpress/wp-content/mu-plugins" --mount="$RUN:/digi-rf" > "$RUN/cli.log" 2>&1 || { tail -30 "$RUN/cli.log"; exit 1; }
node - "$RUN/result.json" "${SITEKIT_DIR:-}" <<'JS'
const fs = require('fs');
const f = process.argv[2];
const withSiteKit = !!process.argv[3];
if (!fs.existsSync(f)) { console.log('FALLA: faltan resultados'); process.exit(1); }
const r = JSON.parse(fs.readFileSync(f, 'utf8'));
const p = [];
const ok = (c, m) => { if (!c) p.push(m); };
const same = (a, b) => JSON.stringify(a) === JSON.stringify(b);
ok(r.bundled === true && r.marca === false, `premisa: núcleo incluido y marca apagada (${r.bundled}, ${r.marca})`);
ok(!withSiteKit || r.sitekit, 'premisa: Site Kit activo');
ok(Array.isArray(r.index_namespaces) && !r.index_namespaces.some((n) => /elementor/i.test(n)), `1: /wp-json/ lista espacios elementor*: ${JSON.stringify(r.index_namespaces)}`);
ok(r.index_routes_elementor === 0, `1: /wp-json/ lista ${r.index_routes_elementor} rutas elementor*`);
ok(r.registered_elementor > 50, `1: las rutas siguen registradas (${r.registered_elementor})`);
for (const m of ['GET', 'OPTIONS']) {
  const a = r[`ns_anon_${m}`];
  const real = m === 'OPTIONS' ? r.real_options : r.real_404;
  ok(same(a.slice(0, 3), real) && !a[3], `1: ${m} /wp-json/elementor/v1 sin sesión no es igual a una ruta inexistente: ${JSON.stringify(a).slice(0, 300)} frente a ${JSON.stringify(real).slice(0, 200)}`);
}
const cases = Object.entries(r.ns_cases || {});
ok(cases.length >= 30, `1: pocos casos de espacios del motor (${cases.length})`);
for (const [k, a] of cases) ok(same(a, k.startsWith('OPTIONS') ? r.real_options : r.real_404), `1: ${k} sin sesión no es igual a una ruta inexistente: ${JSON.stringify(a).slice(0, 200)}`);
ok(same(r.real_options, [200, [], null]), `1 (premisa): OPTIONS a una ruta inexistente: ${JSON.stringify(r.real_options)}`);
for (const [ns, a] of Object.entries(r.ns_param || {})) ok(a[0] === 404 && same(a[1], r.real_bad_ns[1]) && a[2] === r.real_bad_ns[2], `1: /wp/v2?namespace=${ns} sin sesión no es igual a un espacio inexistente: ${JSON.stringify(a).slice(0, 200)}`);
ok(same(r.ns_roles, [404, 200, 200]), `1: suscriptor, colaborador y administrador (por ?namespace=): ${JSON.stringify(r.ns_roles)}`);
ok(r.ns_admin[0] === 200 && r.ns_admin[1] > 5, `1: /wp-json/elementor/v1 con administrador: ${JSON.stringify(r.ns_admin)}`);
ok(r.direct_admin === 200 && r.direct_anon === 401, `1: ruta directa: administrador ${r.direct_admin}, sin sesión ${r.direct_anon}`);
const page = r.page + r.login;
ok(!/name=["']?generator/i.test(page), `2: queda una meta generator: ${(page.match(/<meta[^>]*generator[^>]*>/gi) || []).join(' ')}`);
ok(!/site\s*kit/i.test(page), '2: queda el texto de un comentario de Site Kit');
ok(page.includes('google-site-verification') && page.includes('google_gtagjs-js-after'), '2: se perdió la verificación o el script de analítica');
ok(r.third_seen > 40 && r.page.includes('<title>NUEVO</title>') && r.page.includes('</html>'), `2: el búfer del tercero no llegó completo (${r.third_seen} bytes)`);
ok(!/<generator/i.test(r.rss2 + r.atom), `2: el feed lleva generator: ${(r.rss2 + r.atom).slice(0, 200)}`);
if (p.length) { for (const x of p) console.log(`FALLA ${x}`); process.exit(1); }
console.log(`Fase 1 sin rastro${withSiteKit ? ` (con Site Kit ${r.sitekit})` : ''}: índice REST limpio (${r.registered_elementor} rutas del motor siguen registradas), GET y OPTIONS de los índices del motor en cualquier caja (${cases.length} casos) y por ?namespace= como algo inexistente sin sesión, cabecera, acceso y feed sin generator ni Site Kit, búfer de terceros intacto.`);
JS
