#!/usr/bin/env bash
# Fase 1 de «eliminar todo rastro» (2026-12-09) en WordPress Playground, con Elements (núcleo incluido, marca propia
# apagada) y Tools activos y un plugin que imita la cabecera de uno de analítica:
#  1. /wp-json/ no lista espacios ni rutas `elementor*`, pero siguen registradas; `GET /wp-json/elementor/v1` sin sesión
#     es un 404 `rest_no_route` sin sus rutas, con un administrador lista sus rutas; una ruta del editor llamada directo
#     (`/elementor/v1/default-styles`) responde igual que antes (200 con permiso, 401 sin sesión).
#  2. wp_head y wp_footer sin `<meta name="generator">` ni comentarios de Site Kit, con su verificación y su script; los
#     feeds rss2 y atom sin `<generator>`.
# Uso: bash tests/playground/rastro-fase1.sh  (PHPV=8.2)  → sale 0 si todo cuadra.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
export TMPDIR="${TMPDIR:-/tmp}"
. "$ROOT/tests/playground/playground-cleanup.sh"
trap playground_cleanup EXIT
PHPV="${PHPV:-8.2}"
CLI="${PLAYGROUND_CLI:-npx --yes @wp-playground/cli@3.1.56}"
RUN="$(mktemp -d)"; cp "$ROOT/tests/playground/rastro-fase1/"* "$RUN/"
mkdir -p "$RUN/mu"; mv "$RUN/sitekit.php" "$RUN/mu/"
cat > "$RUN/blueprint.json" <<JSON
{"preferredVersions":{"php":"$PHPV","wp":"latest"},"steps":[
{"step":"activatePlugin","pluginPath":"digitalisimo-elements/pro-elements.php"},
{"step":"activatePlugin","pluginPath":"digitalisimo-tools/digitalisimo-tools.php"},
{"step":"runPHP","code":"<?php require '/digi-rf/probe.php';"}]}
JSON
$CLI run-blueprint --php="$PHPV" --blueprint="$RUN/blueprint.json" --mount="$ROOT/digitalisimo-elements:/wordpress/wp-content/plugins/digitalisimo-elements" --mount="$ROOT/digitalisimo-tools:/wordpress/wp-content/plugins/digitalisimo-tools" --mount="$RUN/mu:/wordpress/wp-content/mu-plugins" --mount="$RUN:/digi-rf" > "$RUN/cli.log" 2>&1 || { tail -30 "$RUN/cli.log"; exit 1; }
node - "$RUN/result.json" <<'JS'
const fs = require('fs');
const f = process.argv[2];
if (!fs.existsSync(f)) { console.log('FALLA: faltan resultados'); process.exit(1); }
const r = JSON.parse(fs.readFileSync(f, 'utf8'));
const p = [];
const ok = (c, m) => { if (!c) p.push(m); };
ok(r.bundled === true && r.marca === false, `premisa: núcleo incluido y marca apagada (${r.bundled}, ${r.marca})`);
ok(Array.isArray(r.index_namespaces) && !r.index_namespaces.some((n) => /elementor/i.test(n)), `1: /wp-json/ lista espacios elementor*: ${JSON.stringify(r.index_namespaces)}`);
ok(r.index_routes_elementor === 0, `1: /wp-json/ lista ${r.index_routes_elementor} rutas elementor*`);
ok(r.registered_elementor > 50, `1: las rutas siguen registradas (${r.registered_elementor})`);
ok(r.ns_anon[0] === 404 && r.ns_anon[1] === 'rest_no_route' && !r.ns_anon[2], `1: /wp-json/elementor/v1 sin sesión: ${JSON.stringify(r.ns_anon)}`);
ok(r.ns_admin[0] === 200 && r.ns_admin[1] > 5, `1: /wp-json/elementor/v1 con administrador: ${JSON.stringify(r.ns_admin)}`);
ok(r.direct_admin === 200 && r.direct_anon === 401, `1: ruta directa: administrador ${r.direct_admin}, sin sesión ${r.direct_anon}`);
const page = r.head + r.footer;
ok(!/name=["']?generator/i.test(page), '2: queda una meta generator en la página');
ok(!/site\s*kit/i.test(page), '2: queda un comentario de Site Kit');
ok(page.includes('google-site-verification') && page.includes('google_gtagjs-js-after'), '2: se perdió la verificación o el script de analítica');
ok(!/<generator/i.test(r.rss2 + r.atom), `2: el feed lleva generator: ${(r.rss2 + r.atom).slice(0, 200)}`);
if (p.length) { for (const x of p) console.log(`FALLA ${x}`); process.exit(1); }
console.log(`Fase 1 sin rastro: índice REST limpio (${r.registered_elementor} rutas del motor siguen registradas), /elementor/v1 404 sin sesión, cabecera y feed sin generator ni Site Kit.`);
JS
