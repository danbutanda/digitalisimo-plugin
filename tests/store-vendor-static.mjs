// DIGITALÍSIMO Tienda sin rastro visible de terceros (docs/TIENDA.md §1.4): el paquete no nombra los servicios ni el
// actualizador de woocommerce.com, no trae telemetría, no usa los espacios de nombres de los originales, no dice
// «WooCommerce» en una cadena traducible (salvo «Requiere WooCommerce»), no nombra a los proveedores de embudos y no
// lleva JavaScript compilado sin su fuente. Los comentarios sí pueden citar el origen (avisos de la GPL). Además, cada
// archivo PHP empieza con la guarda de ABSPATH y el dominio de texto es siempre `digitalisimo-store`.
import { readFileSync, readdirSync, statSync, existsSync } from 'node:fs';
import { join, relative, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = join(dirname(fileURLToPath(import.meta.url)), '..');
const BASE = join(ROOT, 'digitalisimo-store');
if (!existsSync(BASE)) throw new Error('Falta la carpeta digitalisimo-store/.');
// Archivos que sólo se copian idénticos de otros plugins (los cubren sus propias pruebas).
const SHARED = new Set(['includes/class-digitalisimo-notices.php', 'includes/class-digitalisimo-same-site.php', 'includes/class-digitalisimo-updater.php', 'digitalisimo-ui/digitalisimo-ui.php', 'digitalisimo-ui/digitalisimo-ui.css', 'assets/js/update-in-place.js']);
const vendors = JSON.parse(readFileSync(join(ROOT, 'tests/playground/brand-audit/vendors.json'), 'utf8'));
const storeHosts = vendors.storeHosts || [];
if (!storeHosts.includes('woocommerce.com') || !storeHosts.includes('getwpfunnels.com')) throw new Error('vendors.json debe listar los dominios de los orígenes de Tienda en «storeHosts».');
const hostRe = new RegExp(`(?<![a-z0-9-])(?:[a-z0-9-]+\\.)*(?:${storeHosts.map((h) => h.replace(/\./g, '\\.')).join('|')})(?![a-z0-9-])`, 'i');
const files = [];
const walk = (dir) => {
  for (const name of readdirSync(dir)) {
    const p = join(dir, name);
    if (statSync(p).isDirectory()) walk(p); else files.push(p);
  }
};
walk(BASE);

const stripComments = (line) => {
  const t = line.trim();
  if (/^(\*|\/\*|\/\/|#(?!\w*\s*\[))/.test(t)) return '';
  return line.replace(/\/\*.*?\*\//g, '').replace(/(^|[\s;{}(),])\/\/(?!\/).*$/, '$1');
};
const problems = [];
for (const path of files) {
  const rel = relative(BASE, path).split('\\').join('/');
  if (SHARED.has(rel)) continue;
  // El módulo Suscripciones es un derivado de WooCommerce Subscriptions con su propio dominio de texto y los avisos de
  // autor del original: lo revisa tests/subscriptions-vendor-static.mjs con sus reglas (y los mismos dominios).
  if (rel.startsWith('modules/subscriptions/')) continue;
  if (/\.min\.js$/.test(rel)) { problems.push(`${rel}: JavaScript minificado (sólo JS legible, sin compilar).`); continue; }
  if (!/\.(php|js|css|json|txt|md|html)$/.test(rel) && rel !== 'COPYING') continue;
  const text = readFileSync(path, 'utf8');
  if (/__webpack_require__|webpackChunk/.test(text)) problems.push(`${rel}: JavaScript compilado con webpack, sin su fuente.`);
  if (rel.endsWith('.php') && !/^<\?php\s[\s\S]{0,4000}defined\( 'ABSPATH' \) \|\| exit;/.test(text)) problems.push(`${rel}: falta la guarda defined( 'ABSPATH' ) || exit;.`);
  if (['COPYING', 'license.txt', 'NOTICES.md', 'DIGITALISIMO_CHANGES.md'].includes(rel)) continue;
  text.split('\n').forEach((raw, i) => {
    const at = `${rel}:${i + 1}`;
    const line = rel.endsWith('.md') ? raw : stripComments(raw);
    if (hostRe.test(line)) problems.push(`${at}: dominio de un tercero: ${raw.trim().slice(0, 140)}`);
    if (/\bWC_Tracks\b|\bWC_Site_Tracking\b|\bWC_Helper\b|woocommerce_tracker_data|woothemes_queue_update|appsero|posthog/i.test(line) && !hostRe.test(line)) problems.push(`${at}: telemetría, ayudante o actualizador de un tercero: ${raw.trim().slice(0, 140)}`);
    if (/^ \* Woo:/.test(raw)) problems.push(`${at}: cabecera «Woo:» del actualizador de woocommerce.com.`);
    if (/Automattic\\{1,2}WooCommerce\\{1,2}Bookings|Automattic\\{1,2}WooCommerce_/.test(line)) problems.push(`${at}: espacio de nombres de un original.`);
    if (/WPFunnels/.test(line)) problems.push(`${at}: nombre de un proveedor de embudos en algo visible.`);
    // Cadenas traducibles con «WooCommerce» (salvo «Requiere WooCommerce», nominativo e inevitable).
    for (const m of line.matchAll(/\b(?:__|_e|_x|_n|esc_html__|esc_html_e|esc_attr__|esc_attr_e|esc_html_x|esc_attr_x)\(\s*(['"])((?:\\.|(?!\1).)*)\1/g)) {
      if (/WooCommerce/.test(m[2]) && !/^Requiere WooCommerce/.test(m[2])) problems.push(`${at}: «WooCommerce» en una cadena traducible: ${m[2].slice(0, 120)}`);
    }
    for (const m of line.matchAll(/\b(?:__|_e|_x|_n|esc_html__|esc_html_e|esc_attr__|esc_attr_e|esc_html_x|esc_attr_x)\([^;]*?,\s*'([a-z0-9_-]+)'\s*\)/g)) {
      if (m[1] !== 'digitalisimo-store') problems.push(`${at}: dominio de texto «${m[1]}» (debe ser digitalisimo-store).`);
    }
  });
}
// La prueba se prueba a sí misma: cada regla atrapa su ejemplo (así no se vuelve permisiva sin que nadie lo note).
const sample = (line) => stripComments(line);
const selfChecks = [
  [hostRe.test(sample("$url = 'https://woocommerce.com/document/x';")) && hostRe.test(sample("$u = 'https://api.woocommerce.com/x';")), 'dominio'],
  [!hostRe.test(sample(' * Basado en algo de woocommerce.com')) && !hostRe.test(sample("$x = 'mywoo.com';")), 'comentario'],
  [/\bWC_Tracks\b/.test(sample('WC_Tracks::record_event( "x" );')), 'telemetría'],
];
for (const [ok, what] of selfChecks) if (!ok) throw new Error(`La prueba estática no atrapa su propio ejemplo (${what}).`);
if (problems.length) {
  console.error(problems.slice(0, 60).join('\n'));
  throw new Error(`DIGITALÍSIMO Tienda trae ${problems.length} rastro(s) de terceros o archivos sin guarda.`);
}
console.log(`DIGITALÍSIMO Tienda sin rastro visible de terceros: ${files.length} archivos revisados.`);
