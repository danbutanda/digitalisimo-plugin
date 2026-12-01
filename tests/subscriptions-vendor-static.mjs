// DIGITALÍSIMO Suscripciones sin marca ni servicios del original por fuera (docs/SUSCRIPCIONES.md, 1.3): ningún
// dominio del original (vendors.json, «storeHosts»), ni ayudante, licencias o telemetría de woocommerce.com
// (WC_Tracks, WC_Helper, woocommerce_tracker_data, la cabecera «Woo:»), ni «WooCommerce Subscriptions» en el código o
// en una cadena que vea alguien (los comentarios conservan la historia del original), ni el espacio de nombres del
// original, ni su dominio de texto, ni compilados sin fuente (un .min.js sin su .js, carpetas build/ o vendor/, o un
// JavaScript de una sola línea gigante). Comprueba también los avisos de la GPL v3: COPYING, license.txt,
// DIGITALISIMO_CHANGES.md, el aviso de copyright del original en la cabecera y el aviso de modificación en cada
// archivo derivado que cambió.
import { spawnSync } from 'node:child_process';
import { existsSync, readFileSync, readdirSync, statSync } from 'node:fs';
import { dirname, join, relative } from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = join(dirname(fileURLToPath(import.meta.url)), '..');
// El módulo «Suscripciones» de DIGITALÍSIMO Tienda (lo propio de Tienda lo revisa store-vendor-static.mjs).
const BASE = join(ROOT, 'digitalisimo-store/modules/subscriptions');
const vendors = JSON.parse(readFileSync(join(ROOT, 'tests/playground/brand-audit/vendors.json'), 'utf8'));
// Los mismos dominios que el resto de Tienda («storeHosts»): los del original (woocommerce.com, woo.com) y los demás.
const hosts = vendors.storeHosts || [];
if (!hosts.includes('woocommerce.com') || !hosts.includes('woo.com')) throw new Error('vendors.json debe nombrar los dominios del original en «storeHosts».');
const hostRe = new RegExp(`(?<![a-z0-9-])(?:[a-z0-9-]+\\.)*(?:${hosts.map((h) => h.replace(/\./g, '\\.')).join('|')})(?![a-z0-9-])`, 'i');
const NOTICE = 'Modificado por DIGITALÍSIMO';

const problems = [];
const files = [];
const walk = (dir) => {
  for (const name of readdirSync(dir)) {
    const path = join(dir, name);
    if (statSync(path).isDirectory()) walk(path);
    else files.push(path);
  }
};
walk(BASE);
const rel = (path) => relative(BASE, path).split('\\').join('/');
const TEXT = /\.(php|js|css|json|xml|svg|txt|md|html|pot|po)$|^COPYING$/;

for (const dir of ['build', 'vendor', 'src/Internal/Telemetry', 'src/Internal/HealthCheck', 'src/Internal/PayPal', 'includes/apfs', 'includes/gifting', 'includes/downloads', 'includes/core/gateways/paypal', 'includes/admin/reports', 'includes/api/legacy', 'includes/api/v1', 'includes/api/v2']) {
  if (existsSync(join(BASE, dir))) problems.push(`${dir}/ no debe venir en el módulo (docs/SUSCRIPCIONES.md, sección 2).`);
}
for (const file of ['woocommerce-subscriptions.php', 'digitalisimo-subscriptions.php', 'readme.txt', 'changelog.txt', 'assets/images/woocommerce_subscriptions_logo.png', 'digitalisimo-ui', 'includes/class-digitalisimo-updater.php', 'includes/class-digitalisimo-notices.php', 'includes/class-digitalisimo-same-site.php', 'assets/js/update-in-place.js']) {
  if (existsSync(join(BASE, file))) problems.push(`${file} no debe venir en el módulo (el arranque es module.php y lo compartido lo trae Tienda).`);
}

let scanned = 0;
for (const path of files) {
  const name = rel(path);
  const base = name.split('/').pop();
  if (/\.min\.js$/.test(name) && !existsSync(path.replace(/\.min\.js$/, '.js'))) problems.push(`${name}: un .min.js sin su fuente (GPL v3 §6).`);
  if (!TEXT.test(base)) continue;
  if (name === 'COPYING' || name === 'license.txt' || name === 'DIGITALISIMO_CHANGES.md' || name.startsWith('languages/')) continue;
  const text = readFileSync(path, 'utf8');
  scanned++;
  if (/\.js$/.test(name) && text.split('\n').some((line) => line.length > 1500)) problems.push(`${name}: JavaScript compilado o minificado (una línea de más de 1500 caracteres): se escribe en JavaScript propio y legible.`);
  const lines = text.split('\n');
  lines.forEach((line, index) => {
    const at = `${name}:${index + 1}`;
    const trimmed = line.trim();
    const comment = /^(\*|\/\/|\/\*|#)/.test(trimmed);
    if (hostRe.test(line)) problems.push(`${at}: dominio del original: ${trimmed.slice(0, 140)}`);
    if (/\bWC_Tracks\b|\bWC_Helper\b|woocommerce_tracker_data|woocommerce_translations_updates_for_woocommerce-subscriptions|add_woocommerce_inbox_variant/.test(line)) problems.push(`${at}: ayudante, telemetría o servicios de woocommerce.com: ${trimmed.slice(0, 140)}`);
    if (/^ \* Woo:/.test(line)) problems.push(`${at}: cabecera «Woo:» del actualizador de woocommerce.com.`);
    if (/Automattic\\{1,2}WooCommerce_Subscriptions/.test(line)) problems.push(`${at}: espacio de nombres del original (pasa a Digitalisimo\\Subscriptions).`);
    if (/['"]woocommerce-subscriptions['"/]/.test(line)) problems.push(`${at}: dominio de texto o identificador del original: ${trimmed.slice(0, 140)}`);
    if (!comment && /WooCommerce Subscriptions/.test(line)) problems.push(`${at}: «WooCommerce Subscriptions» fuera de un comentario: ${trimmed.slice(0, 140)}`);
  });
}
if (scanned < 250) problems.push(`Se revisaron pocos archivos (${scanned}): ¿cambió la estructura?`);

// Avisos de la GPL v3.
const main = readFileSync(join(BASE, 'module.php'), 'utf8');
const header = main.slice(0, main.indexOf('*/'));
if (!header.includes('Copyright: © 2025 WooCommerce') || !header.includes('Basado en WooCommerce Subscriptions 9.4.2')) problems.push('La cabecera de module.php debe conservar el aviso de copyright del original y la versión base.');
if (!/^ \* License: GPL-3\.0$/m.test(header)) problems.push('La cabecera de module.php debe declarar License: GPL-3.0.');
for (const file of ['COPYING', 'license.txt', 'DIGITALISIMO_CHANGES.md']) if (!existsSync(join(BASE, file))) problems.push(`Falta ${file}.`);
if (existsSync(join(BASE, 'COPYING')) && !readFileSync(join(BASE, 'COPYING'), 'utf8').includes('Version 3, 29 June 2007')) problems.push('COPYING debe ser la GPL v3.');
const changes = existsSync(join(BASE, 'DIGITALISIMO_CHANGES.md')) ? readFileSync(join(BASE, 'DIGITALISIMO_CHANGES.md'), 'utf8') : '';
for (const needed of ['9.4.2', 'Se quitó', 'Se cambió']) if (!changes.includes(needed)) problems.push(`DIGITALISIMO_CHANGES.md debe decir la versión base, qué se quitó y qué se cambió (falta «${needed}»).`);

// Aviso de modificación (GPL v3 §5a) en los derivados que cambiaron: el parche de la importación nombra cada uno.
const patch = join(ROOT, 'scripts/subscriptions-import/digitalisimo.patch');
if (!existsSync(patch)) problems.push('Falta scripts/subscriptions-import/digitalisimo.patch.');
else {
  const touched = [...readFileSync(patch, 'utf8').matchAll(/^\+\+\+ b\/(\S+)$/gm)].map((m) => m[1]).filter((file) => /\.(php|js)$/.test(file) && existsSync(join(BASE, file)));
  if (touched.length < 20) problems.push(`El parche nombra pocos archivos (${touched.length}).`);
  for (const file of touched) if (!readFileSync(join(BASE, file), 'utf8').includes(NOTICE)) problems.push(`${file}: cambió respecto del original y no lleva «${NOTICE}».`);
}
// Ningún @copyright ni @author del original se borra: cada uno sigue en su archivo.
const authors = (text) => [...text.matchAll(/@(author|copyright)\s+(.+)/g)].map((m) => m[0].trim());
let kept = 0;
for (const path of files.filter((file) => file.endsWith('.php'))) kept += authors(readFileSync(path, 'utf8')).length;
if (kept < 30) problems.push(`Quedan pocos avisos @author/@copyright del original (${kept}): no se borran.`);

// Traducción es_MX revisada a mano: toda cadena del plugin la tiene (una nueva sin traducir hace fallar la prueba).
const i18n = spawnSync('python3', ['-I', join(ROOT, 'scripts/subscriptions-import/i18n.py'), 'missing', 'es_MX'], { encoding: 'utf8' });
if (i18n.status !== 0) problems.push(`No se pudo revisar la traducción: ${i18n.stderr.slice(0, 300)}`);
else {
  const missing = Object.keys(JSON.parse(i18n.stdout || '{}'));
  if (missing.length) problems.push(`Cadenas sin traducción es_MX (${missing.length}; agrégalas a scripts/subscriptions-import/es_MX.json y corre i18n.py build es_MX): ${missing.slice(0, 5).join(' | ')}`);
}
for (const file of ['languages/digitalisimo-subscriptions-es_MX.mo', 'languages/digitalisimo-subscriptions-es_MX.po']) if (!existsSync(join(BASE, file))) problems.push(`Falta ${file}.`);

if (problems.length) {
  console.error(`DIGITALÍSIMO Suscripciones: ${problems.length} problemas de marca, servicios o licencia:\n- ${problems.slice(0, 80).join('\n- ')}${problems.length > 80 ? `\n… y ${problems.length - 80} más` : ''}`);
  process.exit(1);
}
console.log(`DIGITALÍSIMO Suscripciones: ${scanned} archivos sin dominios, servicios ni marca del original por fuera; avisos de la GPL v3 completos (${kept} avisos de autor conservados).`);
