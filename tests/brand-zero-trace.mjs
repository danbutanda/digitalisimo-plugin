#!/usr/bin/env node
// Auditoría de cero rastro de «elementor» (docs/MARCA_PROPIA.md, prueba de aceptación de DECISIONES), parte SIN
// Playground: lo que se decide al empaquetar. La parte que necesita un sitio (front, escritorio, editor, MCP, /wp-json/ y
// URL directas en un servidor) es tests/playground/brand-zero-trace.sh, que escribe su propio informe con las mismas
// capas; `--sitio <informe.json>` los junta.
//
// Capas (cada una cuenta apariciones de «elementor» sin distinguir mayúsculas, fuera de `excepciones_internas`):
//   zip_carpeta       carpeta del motor con el nombre en el ZIP (D-9)
//   zip_nombres       nombres de archivo del ZIP que lo contienen (URL que se pueden pedir; D-8), salvo los .php
//   nombres_php       (informativa) .php del núcleo con la palabra en su nombre (`motor/elementor.php`, `vendor/elementor/…`,
//                     las clases que su autocargador busca por nombre): pedidos por URL no devuelven nada, y renombrarlos
//                     toca cómo carga el núcleo (pendiente, delicado)
//   zip_servibles     contenido de los archivos estáticos del ZIP que un navegador puede pedir por URL
//                     (.css .js .json .txt .svg .html .md .xml): el original sigue en el paquete aunque haya espejo
//   espejo            contenido del espejo de assets del front (`marca/` del ZIP), si lo trae
//   excepciones       excepciones internas de reglas.json sin justificar (deben ser 0)
//   dominio_ajeno     hosts `dg.com`, `*.dg.red`… en lo servible: el transformador nunca debe cambiar el dominio del
//                     proveedor por uno ajeno (B-4 de la revisión F2; deben ser 0)
//   proveedor         URL y hosts del proveedor (`go.elementor.com/…`, `.elementor.com`) en lo servible. El dueño decidió
//                     quitarlas (2026-12-09): el paquete transformado las neutraliza (scripts/marca-empaquetar.mjs,
//                     `neutralizeVendor()`), así que en un ZIP transformado (`--zip` con marca/indice.php) es una capa que
//                     falla; en los archivos del repositorio (sin transformar) es informativa
//   conservados       (informativa) URL absolutas de otros sitios dentro de una cadena y nombres de campos que relee el
//                     servidor (B-5)
// Uso:
//   node tests/brand-zero-trace.mjs                     ZIP simulado con los archivos versionados del plugin
//   node tests/brand-zero-trace.mjs --zip <archivo>     un ZIP construido (p. ej. scripts/marca-prototipo/zip-motor.sh)
//   node tests/brand-zero-trace.mjs --sitio <json>      suma las capas del Playground
//   --solo-sitio                                        sólo las capas del Playground (sin las del ZIP)
//   --json                                              informe en JSON
// Sale 1 si alguna capa tiene una aparición (en la fase 0 falla en lo que cubre la fase 2: el conteo dice cuánto falta).
//
// Auditoría común (`--todos`, pedido del dueño del 2026-12-03: «cero rastro» en TODOS los plugins y el tema): los nueve
// plugins, el instalador y el tema, con los nombres y dominios de los plugins y temas de referencia de
// tests/brand-zero-trace.json (más los hosts de tests/playground/brand-audit/vendors.json) y su lista de excepciones
// justificadas. Capas: nombres, servibles, dominios y, con `--dist <carpeta>` (los ZIP construidos), documentos. Los
// nombres internos cortos del constructor (eicon, e-con, --e-global, e-n-tabs, data-e-type…) se aceptan: «nombres_aceptados».
//   node tests/brand-zero-trace.mjs --todos                 archivos versionados (lo que llevará cada ZIP); en una
//                                                           copia sin .git (la de la PC), todos los de cada carpeta
//   node tests/brand-zero-trace.mjs --todos --dist dist     los ZIP de dist/ (también los .md y .txt que quedaron); sin
//                                                           carpeta, la de DIGITALISIMO_PACKAGE_DIR o dist/
//   --json                                                  informe en JSON
// Sale 1 con un rastro nuevo o con una excepción que ya no se usa (en el repositorio).
import { execFileSync } from 'node:child_process';
import { readFileSync, existsSync, readdirSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { splitVendor, FIELD_RE } from '../scripts/marca-transform.mjs';

const ROOT = fileURLToPath(new URL('..', import.meta.url));
/** Prefijo de los documentos que el empaquetado pasa a .php (scripts/build-packages.sh, scripts/marca-empaquetar.mjs). */
const DOC_GUARD = '<?php __halt_compiler();';
const argv = process.argv.slice(2);
if (argv.includes('--todos')) process.exit(auditAll());

/** Archivos bajo `dir` (ruta desde la raíz del repositorio), recorriendo las carpetas: lo que haya, versionado o no. */
function walkFiles(dir) {
  const out = [];
  for (const e of readdirSync(`${ROOT}/${dir}`, { withFileTypes: true })) {
    const path = `${dir}/${e.name}`;
    if (e.isDirectory()) out.push(...walkFiles(path));
    else out.push(path);
  }
  return out;
}

/** Glob de tests/brand-zero-trace.json (desde la raíz del repositorio) → RegExp: `*` no cruza carpetas, `**` sí. */
function globRe(glob) {
  let re = '';
  for (let i = 0; i < glob.length; i++) {
    const c = glob[i];
    if (c === '*' && glob[i + 1] === '*') { re += '.*'; i++; if (glob[i + 1] === '/') i++; } else if (c === '*') re += '[^/]*';
    else re += c.replace(/[.+?^${}()|[\]\\]/g, '\\$&');
  }
  return new RegExp(`^${re}$`);
}

/** Auditoría común de cero rastro (`--todos`). Devuelve el código de salida. */
function auditAll() {
  const cfg = JSON.parse(readFileSync(`${ROOT}/tests/brand-zero-trace.json`, 'utf8'));
  const vendors = JSON.parse(readFileSync(`${ROOT}/tests/playground/brand-audit/vendors.json`, 'utf8'));
  // `--dist <carpeta>`; sin carpeta, la de DIGITALISIMO_PACKAGE_DIR (como validate-suite.mjs) o dist/.
  const dist = (() => { const i = argv.indexOf('--dist'); if (i < 0) return ''; const v = argv[i + 1]; return v && !v.startsWith('--') ? v : (process.env.DIGITALISIMO_PACKAGE_DIR || 'dist'); })();
  const problems = [];
  const terms = cfg.terminos.map((t) => ({ id: t.id, re: new RegExp(t.re, 'gi') }));
  const hosts = [...vendors.hosts, ...(vendors.future || [])].map((h) => h.replace(/\./g, '\\.')).join('|');
  const hostRe = new RegExp(`(?<![a-z0-9-])(?:[a-z0-9-]+\\.)*(?:${hosts})(?![a-z0-9-])`, 'gi');
  const SERVABLE = /\.(css|js|json|txt|svg|html?|md|xml|map)$/i;
  const DOC = /\.(md|markdown|txt)$/i;
  const TEXT = /\.(php|css|js|mjs|cjs|json|txt|svg|html?|md|xml|map|pot|po|twig)$/i;
  for (const list of ['fuera', 'documentos_que_quedan', 'excepciones']) for (const e of cfg[list] || []) if (!e.ruta || !e.por_que) problems.push(`${list}: entrada sin ruta o sin por_que: ${JSON.stringify(e)}`);
  // Nombres internos cortos del constructor que se aceptan (decisión del dueño del 2026-12-03): ningún término los cuenta.
  const accepted = cfg.nombres_aceptados || {};
  if (!accepted.por_que || !(accepted.nombres || []).length) problems.push('nombres_aceptados: falta la lista o su por_que');
  for (const name of accepted.nombres || []) for (const t of terms) { t.re.lastIndex = 0; if (t.re.test(name)) problems.push(`el término «${t.id}» cuenta el nombre aceptado «${name}»`); }
  const out = (cfg.fuera || []).map((e) => globRe(e.ruta));
  const keepDocs = (cfg.documentos_que_quedan || []).map((e) => globRe(e.ruta));
  const exceptions = (cfg.excepciones || []).map((e) => ({ ...e, re: globRe(e.ruta), used: 0 }));
  const excused = (path, term, layer) => {
    const hit = exceptions.find((e) => e.re.test(path) && (e.termino === '*' || e.termino === term) && (!e.capa || e.capa === layer));
    if (hit) hit.used++;
    return !!hit;
  };
  // Archivos de cada paquete con su ruta del repositorio (`digitalisimo-ia-tools/…` también desde el ZIP).
  const packages = [];
  const git = existsSync(`${ROOT}/.git`);
  for (const p of cfg.paquetes) {
    const folder = p.carpeta || p.dir;
    if (dist) {
      const zips = existsSync(dist) ? readdirSync(dist).filter((f) => f === `${p.zip}.zip` || (f.startsWith(`${p.zip}-`) && /^\d/.test(f.slice(p.zip.length + 1)) && f.endsWith('.zip'))) : [];
      if (!zips.length) continue;
      const zip = `${dist}/${zips.sort().pop()}`;
      const entries = execFileSync('unzip', ['-Z1', zip], { maxBuffer: 1 << 28 }).toString().split('\n').filter((f) => f && !f.endsWith('/'));
      packages.push({ name: p.dir, files: entries.map((f) => ({ path: p.dir + f.slice(folder.length), read: () => execFileSync('unzip', ['-p', zip, f], { maxBuffer: 1 << 28 }) })) });
    } else {
      if (!existsSync(`${ROOT}/${p.dir}`)) continue; // p. ej. digitalisimo-security antes de llegar a main: queda preparado
      // Sin .git (la copia de la PC es el worktree sin .git) se audita todo lo que hay en la carpeta: lo versionado y lo
      // que no lo esté, nunca menos. Con .git, sólo lo versionado, y si git falla, la prueba falla.
      const tracked = git ? execFileSync('git', ['-C', ROOT, 'ls-files', p.dir], { maxBuffer: 1 << 28 }).toString().split('\n').filter((f) => f && existsSync(`${ROOT}/${f}`)) : walkFiles(p.dir);
      packages.push({ name: p.dir, files: tracked.map((f) => ({ path: f, read: () => readFileSync(`${ROOT}/${f}`) })) });
    }
  }
  const layers = { nombres: { n: 0, ejemplos: [] }, servibles: { n: 0, ejemplos: [] }, dominios: { n: 0, ejemplos: [] } };
  if (dist) layers.documentos = { n: 0, ejemplos: [] };
  const add = (layer, ejemplo) => { layers[layer].n++; if (layers[layer].ejemplos.length < (process.env.ZT_MAX ? 99999 : 40)) layers[layer].ejemplos.push(ejemplo); };
  let audited = 0;
  for (const pkg of packages) {
    for (const file of pkg.files) {
      const path = file.path;
      if (out.some((re) => re.test(path))) {
        // El núcleo incluido (fase 1 de «eliminar todo rastro», 2026-12-09): su contenido lo audita la marca propia, pero
        // en el ZIP tampoco deja documentos servibles (readme.txt, changelog.txt, license.txt…): build-packages.sh los
        // pasa a .php igual que los del plugin, salvo los que el servidor lee («documentos_que_quedan»).
        if (dist && DOC.test(path) && !keepDocs.some((re) => re.test(path))) add('documentos', path);
        if (dist && /\.(md|markdown|txt)\.php$/i.test(path) && !String(file.read()).startsWith(DOC_GUARD)) add('documentos', `${path} (no empieza con ${DOC_GUARD})`);
        continue;
      }
      audited++;
      for (const t of terms) { t.re.lastIndex = 0; if (t.re.test(path) && !excused(path, t.id, 'nombres')) add('nombres', `${path} (${t.id})`); }
      const doc = DOC.test(path) && !keepDocs.some((re) => re.test(path));
      // En los ZIP no queda ningún .md ni .txt servible (build-packages.sh los pasa a .php que no devuelven nada).
      if (dist && doc) add('documentos', path);
      // Un documento ya convertido por build-packages.sh: pedido por URL no devuelve nada y PHP no lee lo que sigue
      // (`<?php __halt_compiler();`: un `<?php` de ejemplo o un `<?xml` con short_open_tag no lo rompen).
      if (/\.(md|markdown|txt)\.php$/i.test(path)) {
        if (!String(file.read()).startsWith(DOC_GUARD)) add(dist ? 'documentos' : 'servibles', `${path} (no empieza con ${DOC_GUARD})`);
        continue;
      }
      if (!TEXT.test(path)) continue;
      // En el repositorio, lo que el empaquetado convierte en .php no se sirve: no cuenta.
      const servable = SERVABLE.test(path) && !(doc && !dist);
      const text = String(file.read());
      if (servable) {
        for (const t of terms) {
          t.re.lastIndex = 0;
          const n = (text.match(t.re) || []).length;
          if (n && !excused(path, t.id, 'servibles')) add('servibles', `${path} (${t.id} ×${n})`);
        }
      }
      if (!(doc && !dist)) {
        hostRe.lastIndex = 0;
        const found = [...new Set((text.match(hostRe) || []).map((h) => h.toLowerCase()))];
        if (found.length && !excused(path, 'dominio', 'dominios')) add('dominios', `${path} (${found.slice(0, 3).join(', ')})`);
      }
    }
  }
  const unused = dist ? [] : exceptions.filter((e) => !e.used);
  for (const e of unused) problems.push(`excepción sin uso (quitarla de tests/brand-zero-trace.json): ${e.ruta} · ${e.termino}${e.capa ? ' · ' + e.capa : ''}`);
  const total = Object.values(layers).reduce((a, l) => a + l.n, 0) + problems.length;
  if (argv.includes('--json')) console.log(JSON.stringify({ origen: dist || 'repositorio', paquetes: packages.map((p) => p.name), archivos: audited, total, capas: layers, problemas: problems }, null, 1));
  else {
    console.log(`Cero rastro en ${packages.length} paquetes (${dist ? 'ZIP de ' + dist : git ? 'archivos versionados' : 'todos los archivos, sin .git'}, ${audited} archivos): ${total ? total + ' rastros o problemas' : 'ninguno'} fuera de las excepciones justificadas.`);
    for (const [name, l] of Object.entries(layers)) console.log(`  ${l.n ? 'FALLA' : 'ok   '} ${name}: ${l.n}${l.ejemplos.length ? '\n        ' + l.ejemplos.join('\n        ') : ''}`);
    for (const p of problems) console.log(`  FALLA ${p}`);
  }
  return total ? 1 : 0;
}
const arg = (k) => { const i = argv.indexOf(k); return i >= 0 ? argv[i + 1] : ''; };
const ZIP = arg('--zip');
const SITE = arg('--sitio');
const SERVABLE = /\.(css|js|json|txt|svg|html?|md|xml|map)$/i;
const rules = JSON.parse(readFileSync(`${ROOT}/digitalisimo-elements/marca/reglas.json`, 'utf8'));
const all = (t) => (String(t).match(/elementor/gi) || []).length;
// Las apariciones dentro de URL y hosts del proveedor van aparte (enlaces_proveedor).
// Lo que se conserva a propósito y va aparte (enlaces_proveedor): URL y hosts del proveedor, una URL absoluta de otro
// sitio dentro de una cadena del JS (`https://patchstack.com/…?utm_campaign=elementor-…`: el transformador no toca URL
// absolutas, B-4) y los nombres de campos que relee el servidor (`name="elementor_x"`, B-5).
const KEEP = new RegExp(`(?:https?:)?\\/\\/[^\\s"'\`<>]*elementor[^\\s"'\`<>]*|${FIELD_RE.source}`, 'gi');
const plainOf = (t) => splitVendor(t).filter((x) => !x.vendor).map((x) => x.text).join(' ').replace(KEEP, ' ');
const count = (t) => { t = String(t); return all(t) ? all(plainOf(t)) : 0; };
const vendorOf = (t) => splitVendor(t).filter((x) => x.vendor).map((x) => x.text).join(' ');
const vendorCount = (t) => { t = String(t); return all(t) ? all(vendorOf(t)) : 0; };
const keptCount = (t) => { t = String(t); return all(t) ? all(t) - all(plainOf(t)) - all(vendorOf(t)) : 0; };
const ALIEN = /(?<![\w-])(?:[a-z0-9-]+\.)*dg\.(?:com|cloud|red|io|net)(?![\w-])/gi;

let files;
let read;
if (ZIP) {
  files = execFileSync('unzip', ['-Z1', ZIP], { maxBuffer: 1 << 28 }).toString().split('\n').filter((f) => f && !f.endsWith('/'));
  read = (f) => execFileSync('unzip', ['-p', ZIP, f], { maxBuffer: 1 << 28 });
} else if (argv.includes('--solo-sitio')) {
  files = [];
  read = () => '';
} else {
  files = execFileSync('git', ['-C', ROOT, 'ls-files', 'digitalisimo-elements'], { maxBuffer: 1 << 28 }).toString().split('\n')
    .filter((f) => f && !f.startsWith('digitalisimo-elements/bdthemes-element-pack/') && existsSync(`${ROOT}/${f}`));
  read = (f) => readFileSync(`${ROOT}/${f}`);
}

const layers = {
  zip_carpeta: { n: 0, ejemplos: [] },
  zip_nombres: { n: 0, ejemplos: [] },
  zip_servibles: { n: 0, archivos: 0, ejemplos: [] },
  espejo: { n: 0, archivos: 0, ejemplos: [] },
  excepciones: { n: 0, ejemplos: [] },
  dominio_ajeno: { n: 0, ejemplos: [] },
};
const vendor = { n: 0, archivos: 0, ejemplos: [] };
const kept = { n: 0, archivos: 0, ejemplos: [] };
// Un ZIP transformado (marca/indice.php) no puede llevar direcciones del proveedor: ahí la capa falla.
const transformed = files.includes('digitalisimo-elements/marca/indice.php');
const add = (layer, n, ejemplo) => { layers[layer].n += n; if (ejemplo && layers[layer].ejemplos.length < 12) layers[layer].ejemplos.push(ejemplo); };

if (argv.includes('--solo-sitio')) for (const k of Object.keys(layers)) if (k !== 'excepciones') delete layers[k];
if (files.some((f) => f.startsWith('digitalisimo-elements/elementor/'))) add('zip_carpeta', 1, 'digitalisimo-elements/elementor/');
const byDir = {};
const phpNames = { n: 0, ejemplos: [] };
for (const f of files) {
  if (/elementor/i.test(f.replace(/^digitalisimo-elements\/elementor\//, 'digitalisimo-elements/motor/'))) {
    if (/\.php$/i.test(f)) { phpNames.n++; if (phpNames.ejemplos.length < 6) phpNames.ejemplos.push(f); continue; }
    const dir = f.split('/').slice(0, 4).join('/');
    byDir[dir] = (byDir[dir] || 0) + 1;
    if (layers.zip_nombres) layers.zip_nombres.n++;
  }
}
if (layers.zip_nombres) layers.zip_nombres.ejemplos = Object.entries(byDir).sort((a, b) => b[1] - a[1]).slice(0, 12).map(([d, n]) => `${d} (${n})`);
for (const f of files) {
  if (!SERVABLE.test(f)) continue;
  const text = String(read(f));
  const alien = (text.match(ALIEN) || []).length;
  if (alien) add('dominio_ajeno', alien, `${f} (${alien}: ${[...new Set(text.match(ALIEN))].slice(0, 3).join(', ')})`);
  const v = vendorCount(text);
  if (v) { vendor.n += v; vendor.archivos++; if (vendor.ejemplos.length < 6) vendor.ejemplos.push(`${f} (${v})`); }
  const k = keptCount(text);
  if (k) { kept.n += k; kept.archivos++; if (kept.ejemplos.length < 6) kept.ejemplos.push(`${f} (${k})`); }
  const n = count(text);
  if (!n) continue;
  const mirror = f.startsWith('digitalisimo-elements/marca/') && !/\/(reglas|vocabulario)\.json$/.test(f);
  const layer = mirror ? 'espejo' : 'zip_servibles';
  layers[layer].archivos++;
  add(layer, n, `${f} (${n})`);
}
for (const e of rules.excepciones_internas || []) if (!e.que || !e.por_que) add('excepciones', 1, JSON.stringify(e));

let site = {};
if (SITE) site = JSON.parse(readFileSync(SITE, 'utf8')).capas || {};
if (transformed) layers.proveedor = vendor;
const layersAll = { ...layers, ...site };
const total = Object.values(layersAll).reduce((a, l) => a + (l.n || 0), 0);
if (argv.includes('--json')) console.log(JSON.stringify({ origen: ZIP || 'repositorio', total, capas: layersAll, ...(transformed ? {} : { enlaces_proveedor: vendor }), conservados: kept, nombres_php: phpNames }, null, 1));
else {
  console.log(`Auditoría de cero rastro (${ZIP ? 'ZIP ' + ZIP : 'archivos versionados del plugin'}): ${total} apariciones de «elementor» fuera de las excepciones internas.`);
  for (const [name, l] of Object.entries(layersAll)) console.log(`  ${l.n ? 'FALLA' : 'ok   '} ${name}: ${l.n}${l.archivos ? ` en ${l.archivos} archivos` : ''}${l.ejemplos?.length ? ' · ' + l.ejemplos.slice(0, 4).join(' · ') : ''}`);
  if (phpNames.n) console.log(`  info  nombres_php: ${phpNames.n} (.php con la palabra en el nombre; no devuelven nada por URL; renombrarlos es pendiente) · ${phpNames.ejemplos.slice(0, 3).join(' · ')}`);
  if (!transformed) console.log(`  info  enlaces_proveedor: ${vendor.n}${vendor.archivos ? ` en ${vendor.archivos} archivos` : ''} (URL y hosts del proveedor: el paquete transformado los neutraliza al empaquetar)`);
  console.log(`  info  conservados: ${kept.n}${kept.archivos ? ` en ${kept.archivos} archivos` : ''} (URL de otros sitios en cadenas y campos que relee el servidor, B-5)${kept.ejemplos.length ? ' · ' + kept.ejemplos.slice(0, 4).join(' · ') : ''}`);
}
process.exit(total ? 1 : 0);
