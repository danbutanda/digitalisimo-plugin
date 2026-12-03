// DIGITALÍSIMO Seguridad sin rastro visible de terceros (docs/SEGURIDAD.md): el paquete no enlaza los dominios de los
// plugins y servicios de seguridad de mercado, no nombra sus productos en cadenas (lo que llega a la pantalla, a un
// correo o a una respuesta), no trae telemetría y no lleva JavaScript minificado ni compilado sin su fuente. Los
// comentarios sí pueden citar de dónde viene una idea, y los nombres de archivo en minúsculas (`akismet/akismet.php`)
// sirven para reconocer un plugin instalado sin mostrar su marca. Además, cada archivo PHP empieza con la guarda de
// ABSPATH y el dominio de texto es siempre `digitalisimo-security`.
import { readFileSync, readdirSync, statSync, existsSync } from 'node:fs';
import { join, relative, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = join(dirname(fileURLToPath(import.meta.url)), '..');
const BASE = join(ROOT, 'digitalisimo-security');
if (!existsSync(BASE)) throw new Error('Falta la carpeta digitalisimo-security/.');
// Archivos que sólo se copian idénticos de otros plugins (los cubren sus propias pruebas).
const SHARED = new Set(['includes/class-digitalisimo-notices.php', 'includes/class-digitalisimo-same-site.php', 'includes/class-digitalisimo-updater.php', 'digitalisimo-ui/digitalisimo-ui.php', 'digitalisimo-ui/digitalisimo-ui.css', 'assets/js/update-in-place.js']);
// Licencia, avisos y registro de cambios: citan orígenes y licencias a propósito.
const LEGAL = new Set(['COPYING', 'license.txt', 'NOTICES.md', 'DIGITALISIMO_CHANGES.md']);
const vendors = JSON.parse(readFileSync(join(ROOT, 'tests/playground/brand-audit/vendors.json'), 'utf8'));
const securityHosts = vendors.securityHosts || [];
if (!securityHosts.includes('wordfence.com') || !securityHosts.includes('akismet.com')) throw new Error('vendors.json debe listar los dominios de los plugins de seguridad de mercado en «securityHosts».');
const hostRe = new RegExp(`(?<![a-z0-9-])(?:[a-z0-9-]+\\.)*(?:${securityHosts.map((h) => h.replace(/\./g, '\\.')).join('|')})(?![a-z0-9-])`, 'i');
// Marcas con su escritura de marca (no los nombres de archivo o de carpeta en minúsculas que reconocen un plugin).
const brandRe = /\b(?:Wordfence|Akismet|Sucuri|CleanTalk|reCAPTCHA|hCaptcha|iThemes|Solid Security|SolidWP|Patchstack|MalCare)\b/;
const telemetryRe = /appsero|posthog|mixpanel|segment\.(?:io|com)|google-analytics\.com|googletagmanager\.com|sentry\.io|\btelemetry\b|usage_tracking|tracking_optin/i;
const i18nCall = '\\b(?:__|_e|_x|_n|_nx|esc_html__|esc_html_e|esc_attr__|esc_attr_e|esc_html_x|esc_attr_x)\\(';
const domainRe = new RegExp(`${i18nCall}[^;]*?,\\s*'([a-z0-9_-]+)'\\s*\\)`, 'g');
const guardRe = /^<\?php\s[\s\S]{0,4000}defined\( 'ABSPATH' \) \|\| exit;/;

const stripComments = (line) => {
  const t = line.trim();
  if (/^(\*|\/\*|\/\/|#(?!\w*\s*\[))/.test(t)) return '';
  return line.replace(/\/\*.*?\*\//g, '').replace(/(^|[\s;{}(),])\/\/(?!\/).*$/, '$1');
};
/** Cadenas de una línea sin comentarios: '…', "…" y `…` (JavaScript). */
const strings = (line) => [...line.matchAll(/(['"`])((?:\\.|(?!\1).)*)\1/g)].map((m) => m[2]);
/** Problemas de una línea ya sin comentarios (o completa, en .md). */
const lineProblems = (line) => {
  const found = [];
  if (hostRe.test(line)) found.push('dominio de un tercero');
  if (strings(line).some((text) => brandRe.test(text))) found.push('marca de un tercero en una cadena');
  if (telemetryRe.test(line)) found.push('telemetría o analítica de un tercero');
  for (const m of line.matchAll(domainRe)) if (m[1] !== 'digitalisimo-security') found.push(`dominio de texto «${m[1]}» (debe ser digitalisimo-security)`);
  return found;
};
/** Problemas de un archivo entero (nombre y contenido), antes de revisar línea por línea. */
const fileProblems = (rel, text) => {
  const found = [];
  if (/\.min\.(js|css)$/.test(rel)) found.push('archivo minificado (sólo código legible, sin compilar)');
  if (/__webpack_require__|webpackChunk|\/\/# sourceMappingURL=/.test(text)) found.push('JavaScript compilado, sin su fuente');
  if (rel.endsWith('.php') && !guardRe.test(text)) found.push("falta la guarda defined( 'ABSPATH' ) || exit;");
  return found;
};

const files = [];
const walk = (dir) => {
  for (const name of readdirSync(dir)) {
    const p = join(dir, name);
    if (statSync(p).isDirectory()) walk(p); else files.push(p);
  }
};
walk(BASE);

const problems = [];
let reviewed = 0;
for (const path of files) {
  const rel = relative(BASE, path).split('\\').join('/');
  if (SHARED.has(rel)) continue;
  if (/(^|\/)\.DS_Store$/.test(rel)) { problems.push(`${rel}: archivo de sistema.`); continue; }
  if (!/\.(php|js|mjs|css|json|txt|md|html|svg)$/.test(rel) && rel !== 'COPYING') continue;
  const text = readFileSync(path, 'utf8');
  reviewed++;
  for (const problem of fileProblems(rel, text)) problems.push(`${rel}: ${problem}.`);
  if (LEGAL.has(rel)) continue;
  text.split('\n').forEach((raw, i) => {
    const line = rel.endsWith('.md') ? raw : stripComments(raw);
    for (const problem of lineProblems(line)) problems.push(`${rel}:${i + 1}: ${problem}: ${raw.trim().slice(0, 140)}`);
  });
}

// La prueba se prueba a sí misma: cada regla atrapa su ejemplo y deja pasar lo permitido (así no se vuelve permisiva,
// ni demasiado estricta, sin que nadie lo note).
const flags = (line) => lineProblems(stripComments(line));
const selfChecks = [
  [flags("$url = 'https://www.wordfence.com/help/';").includes('dominio de un tercero') && flags("fetch('https://api.hcaptcha.com/siteverify');").includes('dominio de un tercero'), 'dominio'],
  [!flags(' * Idea tomada de lo que hace wordfence.com').length && !flags("$x = 'miwordfence.com';").length && !flags('$a = 1; // como en akismet.com').length, 'dominio en un comentario o parecido'],
  [flags("echo esc_html__( 'Funciona como Akismet', 'digitalisimo-security' );").includes('marca de un tercero en una cadena') && flags('const t = `Igual que reCAPTCHA`;').includes('marca de un tercero en una cadena'), 'marca en una cadena'],
  [!flags("$file = 'akismet/akismet.php';").length && !flags('// Akismet también filtra comentarios').length && !flags(" * Como Solid Security, pero propio.").length, 'marca en un comentario o nombre de archivo'],
  [flags("wp_remote_post( $base . '/capture', array( 'body' => posthog_payload() ) );").includes('telemetría o analítica de un tercero'), 'telemetría'],
  [flags("_e( 'Hola', 'digitalisimo-store' );").some((p) => p.startsWith('dominio de texto')) && !flags("_e( 'Hola', 'digitalisimo-security' );").length, 'dominio de texto'],
  [fileProblems('includes/x.php', '<?php\nfoo();\n').length === 1 && !fileProblems('includes/x.php', "<?php\n/** Algo. */\ndefined( 'ABSPATH' ) || exit;\n").length, 'guarda de ABSPATH'],
  [fileProblems('assets/js/a.min.js', '').length === 1 && fileProblems('assets/js/a.js', 'var __webpack_require__ = 1;').length === 1, 'JavaScript minificado o compilado'],
];
for (const [ok, what] of selfChecks) if (!ok) throw new Error(`La prueba estática no se comporta con su propio ejemplo (${what}).`);
if (problems.length) {
  console.error(problems.slice(0, 60).join('\n'));
  throw new Error(`DIGITALÍSIMO Seguridad trae ${problems.length} rastro(s) de terceros o archivos sin guarda.`);
}
console.log(`DIGITALÍSIMO Seguridad sin rastro visible de terceros: ${reviewed} archivos revisados (${files.length} en total).`);
