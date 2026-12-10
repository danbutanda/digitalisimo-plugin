#!/usr/bin/env node
// Marca propia, fase 3 (docs/MARCA_PROPIA.md): las direcciones del proveedor se neutralizan al empaquetar (decisión del
// dueño del 2026-12-09: quitarlas). Comprueba:
// - P1 `neutralizeVendor()` (scripts/marca-transform.mjs): una URL entera → `about:blank#digitalisimo-vendor-off`
//   (también con `\/` de JSON y el cubo de Google Storage con nombre del proveedor), un host suelto → `off.invalid`; nunca
//   un dominio ajeno (`dg.com`), y nada que no sea del proveedor cambia;
// - P2 en cada archivo servible del plugin que hoy lleva direcciones del proveedor, después de neutralizar no queda
//   ninguna y el JS que se podía analizar se sigue pudiendo analizar (la sustitución nunca sale de su cadena);
// - P3 `vendor-free.js` reconoce la marca (`indexOf( '#digitalisimo-vendor-off' )`, sin pedir nada) e `identity.css`
//   oculta los enlaces que terminan en ella;
// - P4 scripts/marca-empaquetar.mjs sobre un plugin mínimo: el JS y el JSON publicados salen sin direcciones del
//   proveedor, el informe las cuenta y el núcleo no publica su changelog.
// Falla con el código anterior: no existe `neutralizeVendor`.
import { execFileSync } from 'node:child_process';
import { mkdtempSync, mkdirSync, writeFileSync, readFileSync, existsSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';
import vm from 'node:vm';
import * as T from '../scripts/marca-transform.mjs';

const ROOT = fileURLToPath(new URL('..', import.meta.url));
let fails = 0;
let checks = 0;
const check = (ok, what, detail = '') => {
  checks++;
  if (ok) console.log(`ok · ${what}`);
  else { fails++; console.log(`FALLA · ${what}${detail ? ' · ' + String(typeof detail === 'string' ? detail : JSON.stringify(detail)).slice(0, 800) : ''}`); }
};
if (typeof T.neutralizeVendor !== 'function') { console.log('FALLA no existe neutralizeVendor en scripts/marca-transform.mjs (código anterior)'); process.exit(1); }
const { neutralizeVendor, VENDOR_OFF_URL, VENDOR_OFF_HOST, VENDOR_RE } = T;
const vendorLeft = (t) => (t.match(new RegExp(VENDOR_RE.source, 'gi')) || []);

// P1 -------------------------------------------------------------------------------------------------------------------
const cases = [
  ['window.open("https://go.elementor.com/ai-popup/?utm=elementor")', `window.open("${VENDOR_OFF_URL}")`],
  ['{"url":"https:\\/\\/assets.elementor.com\\/v4\\/x.png"}', `{"url":"${VENDOR_OFF_URL}"}`],
  ['var a = "//my.elementor.com/support-center/" + id;', `var a = "${VENDOR_OFF_URL}" + id;`],
  ['bucketUrl:"https://storage.googleapis.com/static-platform-client-one-prod.new-prod.elementor.red/x.js"', `bucketUrl:"${VENDOR_OFF_URL}"`],
  ['e.origin.endsWith(".elementor.com")', `e.origin.endsWith(".${VENDOR_OFF_HOST}")`],
  ["value: 'test@elementor.com'", `value: 'test@${VENDOR_OFF_HOST}'`],
  ['elementorFrontend.config; "https://wordpress.org/plugins/x/"; "https://storage.googleapis.com/otro/a.js"', null],
  ['href:"https://patchstack.com/pricing?utm_source=wp&utm_campaign=elementor-widget"', 'href:"https://patchstack.com/pricing?utm_source=wp&utm_campaign=dg-widget"'],
];
for (const [input, want] of cases) {
  const out = neutralizeVendor(input).text;
  check(out === (want ?? input), `P1 ${input.slice(0, 60)}`, out);
}
const all = neutralizeVendor(cases.map((c) => c[0]).join('\n')).text;
check(!/(?<![\w-])dg\.(?:com|cloud|red|io|net)(?![\w-])/.test(all) && !vendorLeft(all).length, 'P1 ninguna dirección del proveedor ni dominio ajeno al neutralizar', all);
check(VENDOR_OFF_URL.endsWith('#digitalisimo-vendor-off') && VENDOR_OFF_URL.startsWith('about:blank') && VENDOR_OFF_HOST.endsWith('.invalid'), 'P1 la URL neutra no pide nada (about:blank) y lleva la marca; el host es un dominio reservado');

// P2 -------------------------------------------------------------------------------------------------------------------
const files = execFileSync('git', ['-C', ROOT, 'ls-files', 'digitalisimo-elements'], { maxBuffer: 1 << 28 }).toString().split('\n')
  .filter((f) => /\.(js|css|json|svg|html?|xml)$/.test(f) && !f.startsWith('digitalisimo-elements/bdthemes-element-pack/') && existsSync(join(ROOT, f)));
let withVendor = 0;
let neutralized = 0;
const broken = [];
const left = [];
for (const f of files) {
  const text = readFileSync(join(ROOT, f), 'utf8');
  if (!vendorLeft(text).length) continue;
  withVendor++;
  const { text: out, n } = neutralizeVendor(text);
  neutralized += n;
  if (vendorLeft(out).length) left.push(`${f} (${vendorLeft(out).slice(0, 2).join(' ')})`);
  if (/\.js$/.test(f)) {
    let parses = true;
    try { new vm.Script(text, { filename: f }); } catch { parses = false; }
    if (parses) { try { new vm.Script(out, { filename: f }); } catch (e) { broken.push(`${f}: ${e.message}`); } }
  } else if (/\.json$/.test(f)) {
    let parses = true;
    try { JSON.parse(text); } catch { parses = false; }
    if (parses) { try { JSON.parse(out); } catch (e) { broken.push(`${f}: ${e.message}`); } }
  }
}
check(withVendor > 20 && neutralized > 500, `P2 se neutralizan ${neutralized} direcciones en ${withVendor} archivos servibles del plugin`);
check(!left.length, 'P2 no queda ninguna dirección del proveedor', left.slice(0, 5));
check(!broken.length, 'P2 el JS y el JSON siguen analizándose igual', broken.slice(0, 5));

// P3 -------------------------------------------------------------------------------------------------------------------
const vf = readFileSync(join(ROOT, 'digitalisimo-elements/assets/digitalisimo/vendor-free.js'), 'utf8');
const css = readFileSync(join(ROOT, 'digitalisimo-elements/assets/digitalisimo/identity.css'), 'utf8');
check(/indexOf\(\s*'#digitalisimo-vendor-off'\s*\)/.test(vf), 'P3 vendor-free.js reconoce la marca y desactiva el enlace, la ventana o la imagen');
check(css.includes('[href$="#digitalisimo-vendor-off"]'), 'P3 identity.css oculta los enlaces con la marca');

// P3b: la configuración lleva los hosts invertidos (sin el nombre del proveedor en el HTML) y la guarda temprana los
// voltea: corta la imagen del proveedor y deja pasar la del propio sitio.
{
  const vm = await import('node:vm');
  const php = readFileSync(join(ROOT, 'digitalisimo-elements/digitalisimo-vendor-free.php'), 'utf8');
  check(/'hosts'\s*=>\s*array_map\(\s*'strrev',\s*self::HOSTS\s*\)/.test(php), 'P3b la configuración del escritorio manda los hosts invertidos');
  check(/hosts\s*\|\|\s*\[\]\s*\)\.map\(/.test(vf), 'P3b vendor-free.js voltea los hosts');
  const early = readFileSync(join(ROOT, 'digitalisimo-elements/assets/digitalisimo/vendor-early.js'), 'utf8');
  const seen = [];
  class Element { constructor(tag) { this.tagName = tag; } setAttribute(n, v) { seen.push([this.tagName, n, v]); } }
  const sandbox = { Element, URL, location: { href: 'https://sitio.test/wp-admin/', hostname: 'sitio.test' } };
  sandbox.window = sandbox;
  sandbox.digitalisimoVendorFree = { hosts: ['moc.rotnemele', 'gro.stnemelorp'] };
  vm.runInNewContext(early, sandbox);
  new Element('IMG').setAttribute('src', 'https://assets.' + 'element' + 'or.com/a.png');
  new Element('IMG').setAttribute('src', 'https://sitio.test/a.png');
  check(seen.length === 2 && seen[0][1] === 'data-digitalisimo-vendor' && seen[1][2] === 'https://sitio.test/a.png', 'P3b la guarda temprana corta la imagen del proveedor con los hosts invertidos y deja la del sitio', seen);
}

// P4 -------------------------------------------------------------------------------------------------------------------
const tmp = mkdtempSync(join(tmpdir(), 'digi-marca-prov-'));
const pl = join(tmp, 'digitalisimo-elements');
const put = (rel, data) => { mkdirSync(dirname(join(pl, rel)), { recursive: true }); writeFileSync(join(pl, rel), data); };
put('pro-elements.php', '<?php // stub\n');
put('marca/reglas.json', readFileSync(join(ROOT, 'digitalisimo-elements/marca/reglas.json')));
put('elementor/elementor.php', '<?php // núcleo\n');
put('elementor/changelog.txt', '* Fix: https://github.com/elementor/elementor/issues/1\n');
put('elementor/vendor/composer/installed.json', '{"packages":[{"source":{"url":"https://github.com/elementor/x.git"}}]}');
put('elementor/assets/js/editor-one-top-bar.min.js', 'var c={FEEDBACK_API:"https://my.elementor.com/feedback/api/v1",img:"https://assets.elementor.com/x.png"};window.elementorCommon&&window.open("https://go.elementor.com/x/");if(e.origin.endsWith(".elementor.com")){}');
put('elementor/assets/js/elementor-strings.json', '{"a":"Ver https:\\/\\/elementor.com\\/help\\/","elementor_x":"y"}');
try {
  const rep = JSON.parse(execFileSync('node', [join(ROOT, 'scripts/marca-empaquetar.mjs'), pl, '--json'], { maxBuffer: 1 << 26 }).toString());
  const js = readFileSync(join(pl, 'motor/assets/js/editor-one-top-bar.min.js'), 'utf8');
  const json = readFileSync(join(pl, 'motor/assets/js/dg-strings.json'), 'utf8');
  check(!vendorLeft(js).length && !/elementor/i.test(js) && js.includes(`FEEDBACK_API:"${VENDOR_OFF_URL}"`) && js.includes(`window.open("${VENDOR_OFF_URL}")`) && js.includes(`".${VENDOR_OFF_HOST}"`), 'P4 el JS publicado sin direcciones del proveedor ni «elementor»', js);
  check(!vendorLeft(json).length && !/elementor/i.test(json) && JSON.parse(json).a === `Ver ${VENDOR_OFF_URL}`, 'P4 el JSON publicado también, y sigue siendo JSON', json);
  check(rep.proveedor && rep.proveedor.direcciones === 5 && rep.proveedor.archivos === 2, 'P4 el informe cuenta las direcciones neutralizadas', rep.proveedor);
  check(!existsSync(join(pl, 'motor/changelog.txt')) && !existsSync(join(pl, 'motor/changelog.txt.php')) && !existsSync(join(pl, 'motor/vendor/composer/installed.json')) && !rep.quedan.length, 'P4 el changelog del núcleo e installed.json de Composer no se publican (sólo quedan en los originales) y no queda «elementor» en lo publicado', rep.quedan);
} catch (e) {
  check(false, 'P4 el empaquetado corre', e.message);
}
rmSync(tmp, { recursive: true, force: true });

console.log(`\n${fails} fallos de ${checks} comprobaciones`);
process.exit(fails ? 1 : 0);
