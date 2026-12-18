// Conductor de elements-global-draft-cache.sh (sin navegador: peticiones al sitio de Playground y a su sonda).
// Uso: node run.mjs <fase> <host> <carpeta de salida>   fase: antes (el ZIP anterior, con el defecto) | despues (este árbol)
// Cada comprobación deja una línea en result.txt; sale 1 si alguna falla.
import { readFileSync, writeFileSync, appendFileSync } from 'node:fs';
import { join } from 'node:path';

const [phase, host, out] = process.argv.slice(2);
const token = readFileSync(join(out, 'probe/token.txt'), 'utf8').trim();
const base = `http://${host}`;
const results = [];
let failed = 0;
const check = (id, ok, what, detail = '') => {
  if (!ok) failed += 1;
  const line = `${ok ? 'OK   ' : 'FALLA'} ${id} ${what}${ok || !detail ? '' : ` :: ${detail}`}`;
  results.push({ id, ok, what, detail: ok ? '' : detail });
  appendFileSync(join(out, 'result.txt'), `${line}\n`);
  console.log(line);
};
const get = async (path) => { const r = await fetch(`${base}/${path}`, { redirect: 'manual' }); return { status: r.status, text: await r.text() }; };
const probe = async (step, extra = '') => {
  const r = await get(`?digi_gdc=${step}&token=${token}${extra}`);
  try { return JSON.parse(r.text); } catch (e) { throw new Error(`La sonda (${step}) no respondió JSON (HTTP ${r.status}): ${r.text.replace(/\s+/g, ' ').slice(0, 300)}`); }
};
// Envoltorio de cada widget de prueba: id → lista de clases.
const wrappers = (html) => Object.fromEntries([...html.matchAll(/<div class="(elementor-element elementor-element-([fp][0-9][a-z0-9]{5})[^"]*)"/g)].map((m) => [m[2], m[1].split(/\s+/)]));
const seed = JSON.parse(readFileSync(join(out, 'probe/seed.json'), 'utf8'));
const instances = (prefix) => [
  [`${prefix}1pro01`, 'global', seed.heading, 'heading'], [`${prefix}2own02`, 'digitalisimo-global', seed.heading, 'heading'],
  [`${prefix}3vid03`, 'global', seed.video, 'video'], [`${prefix}4vid04`, 'digitalisimo-global', seed.video, 'video'],
];
// Instancias cuyo envoltorio NO es el del widget global (su tipo global, `elementor-global-<plantilla>` y el tipo pintado).
const notGlobal = (w, prefix) => instances(prefix).filter(([id, type, tpl, kind]) => !(w[id] && w[id].includes(`elementor-widget-${type}`) && w[id].includes(`elementor-global-${tpl}`) && w[id].includes(`elementor-widget-${kind}`))).map(([id]) => `${id}: ${(w[id] || ['no se pintó']).join(' ')}`);
const visit = async (name) => { const r = await get(`?page_id=${seed.page}`); writeFileSync(join(out, `${name}.html`), r.text); return { ...r, w: wrappers(r.text) }; };
const GLOBAL_TYPES = ['global', 'digitalisimo-global'];

if (phase === 'antes') {
  // El ZIP anterior: el pie (instancias con draft) sale con el defecto y la página (sin draft) sale bien. Si el pie
  // saliera bien, el ensayo no estaría probando nada.
  await visit('antes-1');
  const v = await visit('antes-2');
  const st = await probe('state', `&id=${seed.footer}`);
  check('A0', v.status === 200 && st.fixed === false, `el ZIP anterior (${st.version}) no tiene el arreglo`, JSON.stringify({ status: v.status, fixed: st.fixed }));
  const lost = instances('f').filter(([id, , tpl]) => v.w[id] && !v.w[id].includes(`elementor-global-${tpl}`));
  check('A1', lost.length === 4, 'con el ZIP anterior, las instancias con draft del pie salen sin la clase global (el defecto)', JSON.stringify(v.w));
  check('A2', notGlobal(v.w, 'p').length === 0, 'con el ZIP anterior, las de la página (sin draft) salen bien', notGlobal(v.w, 'p').join(' | '));
  check('A3', st.cached && st.codes.length === 4 && st.codes.every((c) => !GLOBAL_TYPES.includes(c.widgetType)), 'y la caché del pie guarda códigos cortos con el tipo de la plantilla', JSON.stringify(st.codes));
} else {
  // Ya con este árbol: la pasada de la actualización corre en `init`, en la primera petición (ésta).
  const before = await probe('state', `&id=${seed.page}`);
  const upgraded = process.env.DIGI_GDC_UPGRADED === '1';
  check('S0', before.fixed === true, `corre este árbol (${before.version}) con el arreglo`, JSON.stringify(before));
  const pageTimeout = Number(process.env.DIGI_GDC_PAGE_TIMEOUT || 0);
  if (upgraded) {
    check('S1', before.option === '1', 'tras actualizar, la pasada quedó anotada en su opción', JSON.stringify(before.option));
    check('S2', before.cached && pageTimeout > 0 && before.timeout === pageTimeout, 'la caché de la página sin draft no se tocó (misma caducidad)', `${before.timeout} frente a ${pageTimeout}`);
    const footer = await probe('state', `&id=${seed.footer}`);
    check('S2b', footer.cached === false, 'la caché vieja del pie (con draft) se vació', JSON.stringify(footer.codes));
  }
  const v1 = await visit('despues-1');
  check('S3', v1.status === 200 && notGlobal(v1.w, 'f').length === 0, `${upgraded ? 'primera visita tras actualizar' : 'primera visita'}: las instancias con draft del pie llevan elementor-global-<plantilla> (la de PRO y la propia, titular y vídeo)`, notGlobal(v1.w, 'f').join(' | '));
  check('S4', notGlobal(v1.w, 'p').length === 0, 'las de la página (sin draft) siguen igual', notGlobal(v1.w, 'p').join(' | '));
  check('S5', /Copia de f/.test(v1.text) && /Titular de la plantilla/.test(v1.text), 'el pie pinta lo que guarda la instancia con draft y la página lo de la plantilla');
  const css = (await get(`wp-content/uploads/elementor/css/post-${seed.footer}.css`)).text;
  const sel = (tpl) => `.elementor-${seed.footer} .elementor-element.elementor-global-${tpl}`;
  check('S6', css.includes(`${sel(seed.video)} .elementor-wrapper{--video-aspect-ratio:1.77777;}`) && css.includes(`${sel(seed.heading)} .elementor-heading-title{color:#00FF00;}`), 'el CSS del pie usa ese selector (la proporción del vídeo y el color del titular vuelven a aplicar)', css.slice(0, 600));
  const st = await probe('state', `&id=${seed.footer}`);
  check('S7', st.cached && st.codes.length === 4 && st.codes.every((c) => GLOBAL_TYPES.includes(c.widgetType) && c.draft && c.templateID > 0), 'la caché nueva del pie guarda códigos cortos globales, con su plantilla y draft', JSON.stringify(st.codes));
  const v2 = await visit('despues-2');
  check('S8', notGlobal(v2.w, 'f').length === 0 && notGlobal(v2.w, 'p').length === 0, 'segunda visita (desde la caché): igual', [...notGlobal(v2.w, 'f'), ...notGlobal(v2.w, 'p')].join(' | '));
  await probe('ttl', '&v=disable');
  await probe('uncache');
  const v3 = await visit('despues-sin-cache');
  const off = await probe('state', `&id=${seed.footer}`);
  check('S9', notGlobal(v3.w, 'f').length === 0 && notGlobal(v3.w, 'p').length === 0 && off.cached === false, 'con la caché de elementos apagada: igual', [...notGlobal(v3.w, 'f'), ...notGlobal(v3.w, 'p')].join(' | '));
  await probe('ttl', '&v=del');
}
writeFileSync(join(out, `result-${phase}.json`), JSON.stringify(results, null, 1));
process.exit(failed ? 1 : 0);
