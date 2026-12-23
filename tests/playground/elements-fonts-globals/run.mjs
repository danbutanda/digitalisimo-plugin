// Conductor de elements-fonts-globals.sh (sin navegador: peticiones al sitio de Playground y a su sonda).
// Uso: node run.mjs <host> <carpeta de salida>
// Cada comprobación deja una línea en result.txt. Con EXPECT_FAIL="F2 P1 …" (el código anterior) sale 0 sólo si fallan
// exactamente ésas; sin él, sale 1 si alguna falla.
import { readFileSync, writeFileSync, appendFileSync } from 'node:fs';
import { join } from 'node:path';

const [host, out] = process.argv.slice(2);
const token = readFileSync(join(out, 'probe/token.txt'), 'utf8').trim();
const base = `http://${host}`;
const failed = [];
const check = (id, ok, what, detail = '') => {
  if (!ok) failed.push(id);
  const line = `${ok ? 'OK   ' : 'FALLA'} ${id} ${what}${ok || !detail ? '' : ` :: ${detail}`}`;
  appendFileSync(join(out, 'result.txt'), `${line}\n`);
  console.log(line);
};
const get = async (path) => { const r = await fetch(`${base}/${path}`, { redirect: 'manual' }); return { status: r.status, text: await r.text() }; };
const probe = async (step) => {
  const r = await get(`?digi_fyg=${step}&token=${token}`);
  try { return JSON.parse(r.text); } catch (e) { throw new Error(`La sonda (${step}) no respondió JSON (HTTP ${r.status}): ${r.text.replace(/\s+/g, ' ').slice(0, 400)}`); }
};
const visit = async (id, name) => { const r = await get(`?page_id=${id}`); writeFileSync(join(out, `${name}.html`), r.text); return r; };
const seed = JSON.parse(readFileSync(join(out, 'probe/seed.json'), 'utf8'));
const OLD = 'dominio-viejo.example';
const fontUrls = (css) => [...css.matchAll(/url\(([^)]+)\)/g)].map((m) => m[1]);

// Fuentes locales. La siembra deja la hoja como en el sitio que cambió de dominio.
check('F0', fontUrls(seed.sheet).length === 2 && fontUrls(seed.sheet).every((u) => u.includes(OLD)), 'el caso se reproduce: la hoja de la familia pide sus archivos a otro dominio', seed.sheet);
const fontPage = await visit(seed.f, 'fuentes-1');
let st = await probe('state');
const urls = fontUrls(st.sheet);
check('F1', fontPage.status === 200 && urls.length === 2 && urls.every((u) => /^\.\.\/fonts\/roboto-[0-9a-f]{8}\.woff2$/.test(u)), 'tras la primera visita, la hoja pide los archivos con direcciones relativas a ella (../fonts/<archivo>)', JSON.stringify(urls));
check('F2', !st.sheet.includes(OLD) && !st.sheet.includes('://'), 'y ya no nombra ningún dominio', st.sheet.slice(0, 300));
const entry = st.registry && st.registry.roboto ? st.registry.roboto : {};
check('F3', entry.url === `${seed.fonts_url}/css/roboto.css` && Number(entry.version) > 100, 'la opción del núcleo conserva la dirección de la hoja y sube su versión', JSON.stringify(st.registry));
check('F4', typeof st.mark === 'string' && /^[0-9a-f]{32}:[sh]\|0\|\d+\|\d+$/.test(st.mark) && !st.mark.includes('127.0.0.1'), 'queda anotado con una huella sin el dominio', JSON.stringify(st.mark));
const link = fontPage.text.match(/<link[^>]+id=['"]elementor-gf-local-roboto-css['"][^>]*>/);
const fontPage2 = await visit(seed.f, 'fuentes-2');
const link2 = fontPage2.text.match(/<link[^>]+id=['"]elementor-gf-local-roboto-css['"][^>]*>/);
check('F5', !!link && !!link2 && link2[0].includes(`${seed.fonts_url}/css/roboto.css?ver=${entry.version}`), 'la página encola la hoja local con la versión nueva', `${link ? link[0] : 'sin <link>'} | ${link2 ? link2[0] : 'sin <link>'}`);
const st2 = await probe('state');
check('F6', st2.mark === st.mark && JSON.stringify(st2.registry) === JSON.stringify(st.registry) && st2.sheet === st.sheet, 'las visitas siguientes no cambian nada');
// Lo que haría el navegador: la hoja, pedida por su dirección encolada, y cada fuente resuelta contra ella.
const sheetUrl = link2 ? (link2[0].match(/href=['"]([^'"]+)['"]/) || [])[1] : '';
const served = sheetUrl ? await fetch(sheetUrl.replace(/&#0?38;|&amp;/g, '&')) : null;
const servedCss = served ? await served.text() : '';
const resolved = fontUrls(servedCss).map((u) => new URL(u, sheetUrl).href);
const fontsOk = [];
for (const u of resolved) { try { const r = await fetch(u); fontsOk.push(r.status === 200 && new URL(u).host === host); } catch (e) { fontsOk.push(false); } }
check('F7', !!served && served.status === 200 && resolved.length === 2 && fontsOk.every(Boolean), 'la hoja servida resuelve cada fuente en el mismo host de la página y el archivo responde 200', JSON.stringify({ sheetUrl, resolved, fontsOk }));

// La marca draft: lo que se publica sin el editor.
const before = seed.auto_g;
check('P0', Object.values(before).length === 3 && Object.values(before).every((i) => i.draft === true), 'el autoguardado (como el del editor) lleva draft en sus tres instancias globales', JSON.stringify(before));
const act = await probe('act');
st = await probe('state');
// A y B guardan lo mismo que la plantilla: sin marca. C guarda un cambio pendiente: con ella. Las tres, globales.
const settled = (map, p) => {
  const [a, b, c] = [map[`${p}aaaaa1`], map[`${p}bbbbb2`], map[`${p}ccccc3`]];
  return !!a && !!b && !!c && a.widgetType === 'global' && b.widgetType === 'digitalisimo-global' && c.widgetType === 'global' && a.draft === false && b.draft === false && c.draft === true && c.title === 'Cambio pendiente' && [a, b, c].every((i) => i.templateID === seed.template);
};
check('P1', act.publish && act.publish.post_id === seed.g && act.publish.status === 'publish' && st.g_auto === false && settled(st.g, 'g'), 'publish-document del MCP: el documento publicado queda sin la marca en las instancias sin cambio pendiente (y con ella en la que lo tiene)', JSON.stringify({ act: act.publish, g: st.g }));
check('R1', act.restore === seed.r && settled(st.r, 'r'), 'restaurar el autoguardado como revisión: igual', JSON.stringify(st.r));
check('T1', act.transition === 'publish' && settled(st.j, 'j'), 'publicar desde WordPress un borrador guardado en el editor: igual', JSON.stringify(st.j));
check('S1', act.mcp_save > 0 && settled(st.h_auto, 'h'), 'un guardado del MCP sobre un documento con marcas las deja como instancias globales (nunca con el tipo de su plantilla)', JSON.stringify(st.h_auto));
check('S2', Object.values(st.h).every((i) => i.draft === true && ['global', 'digitalisimo-global'].includes(i.widgetType)), 'el documento publicado de antes no cambia mientras nadie lo publique', JSON.stringify(st.h));

// Lo que ve un visitante: las tres instancias con su envoltorio global; A y B con la plantilla, C con su cambio.
const wrap = (html, id) => { const m = html.match(new RegExp(`<div class="(elementor-element elementor-element-${id}[^"]*)"[^>]*>([\\s\\S]{0,400})`)); return m ? { cls: m[1].split(/\s+/), rest: m[2] } : null; };
for (const [key, p] of [['g', 'g'], ['r', 'r'], ['j', 'j']]) {
  const page = await visit(seed[key], `pagina-${key}`);
  const w = [`${p}aaaaa1`, `${p}bbbbb2`, `${p}ccccc3`].map((id) => wrap(page.text, id));
  const ok = page.status === 200 && w.every((x) => x && x.cls.includes(`elementor-global-${seed.template}`) && x.cls.includes('elementor-widget-heading'))
    && w[0].rest.includes('Titular de la plantilla') && w[1].rest.includes('Titular de la plantilla') && w[2].rest.includes('Cambio pendiente');
  check(`V-${key}`, ok, `la página ${key} se ve igual: las tres instancias con elementor-global-<plantilla>, dos con la plantilla y una con su cambio pendiente`, JSON.stringify(w.map((x) => x && x.cls)));
}

// El bucle de colección V4: cada vuelta pinta la instancia con draft con su envoltorio global.
const loop = await visit(seed.l, 'bucle');
const globals = [...loop.text.matchAll(new RegExp(`<div class="(elementor-element[^"]*elementor-global-${seed.template}[^"]*)"`, 'g'))];
const plain = [...loop.text.matchAll(/Cambio pendiente/g)].length;
const normal = [...loop.text.matchAll(/Normal del bucle/g)].length;
check('L0', st.loop_on === true && loop.status === 200 && normal >= 2, 'el bucle de colección se pinta, una vuelta por entrada', JSON.stringify({ loop_on: st.loop_on, status: loop.status, normal }));
check('L1', normal >= 2 && plain === normal && globals.length === normal, 'en cada vuelta, la instancia con draft sale con elementor-global-<plantilla>', JSON.stringify({ vueltas: normal, pintadas: plain, globales: globals.length }));

const expected = (process.env.EXPECT_FAIL || '').split(/\s+/).filter(Boolean).sort();
if (expected.length) {
  const same = JSON.stringify(expected) === JSON.stringify([...failed].sort());
  console.log(same ? `Con el código anterior fallan exactamente las esperadas: ${expected.join(' ')}` : `Se esperaban ${expected.join(' ')} y fallaron ${failed.join(' ') || 'ninguna'}`);
  process.exit(same ? 0 : 1);
}
process.exit(failed.length ? 1 : 0);
