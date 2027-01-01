// Ensayo de punta a punta de la sección que se actualiza sola (`digitalisimo-ia/dynamic-list`, IA Tools) contra el
// Playground que levantó ia-dynamic-list.sh: la sonda (`POST /?digi_dl=1`) corre cada paso como la administradora, el
// modelo del Asistente va simulado y las páginas públicas se piden sin sesión, como un visitante.
//   A  chat simulado → tarjeta → «sí» → sin publicar → publicar → el HTML público muestra las N últimas de la categoría
//   B  una entrada nueva aparece sola, sin tocar la página
//   C  dos secciones no repiten entradas si se pidió así
//   D  la página no queda vacía (los contenedores, también los atómicos, conservan sus hijos)
//   E  lo que no se puede: categoría mal escrita o vacía, nombre repetido, página que no es del constructor
//   F  cambiar una sección en su lugar y deshacer
//   K  convertir: una página con secciones de tarjetas hechas a mano pasa a listas automáticas con un solo pedido y una
//      sola tarjeta, en su lugar y con su título; se deshace; y el esquema de `posts` manda a la herramienta
//   S  (chico, red) una persona sin HTML libre agrega y convierte, en borrador y publicada: se guarda entero, el visitante lo ve y el
//      CSS público trae las reglas de cada sección nueva
//   W  (chico) pestañas, acordeón y carrusel REALES con tarjetas dentro: convert no cruza la frontera de un widget
//   G  las cuatro variantes en Chrome (escritorio y celular), con capturas
//   P  rendimiento en el sitio grande · M  qué expone el MCP del constructor (notas) · X  una red: todo en su sitio
// Escribe <dir>/result.txt y result.json; sale 1 si algo falla. Con EXPECT_FAIL=1 (código anterior) sale 0 sólo si la
// herramienta no existe.
// Uso: node run.mjs <puerto> <host> <dir> <sitio> <clase: chico|grande> <base: '' o /sitio2>
import http from 'node:http';
import { appendFileSync, existsSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { createRequire } from 'node:module';

const [port, host, dir, site, kind, base = ''] = process.argv.slice(2);
const expectFail = process.env.EXPECT_FAIL === '1';
const shots = process.env.SHOTS || `${dir}/capturas`;
const token = readFileSync(`${dir}/probe/token.txt`, 'utf8').trim();
const results = [];
let failures = 0;
let section = '';
writeFileSync(`${dir}/result.txt`, '');
const log = (line) => { appendFileSync(`${dir}/result.txt`, `${line}\n`); console.log(line); };
const check = (id, ok, what, detail = '') => {
  results.push({ id, section, what, ok: !!ok, detail: ok ? '' : String(detail).slice(0, 1200) });
  if (ok) log(`ok · ${id} · ${what}`);
  else { failures++; log(`FALLA · ${id} · ${what}${detail ? ` · ${String(detail).slice(0, 1200)}` : ''}`); }
  return !!ok;
};
const note = (what) => { results.push({ id: 'nota', section, what, ok: true, note: true }); log(`nota · ${what}`); };
const start = (name) => { section = name; log(`== ${name}`); };
const j = (v) => JSON.stringify(v);
const finish = (code) => {
  writeFileSync(`${dir}/result.json`, JSON.stringify({ site, kind, checks: results.filter((r) => !r.note).length, failures, results }, null, 1));
  log(failures ? `\n${failures} comprobaciones fallan en «${site}».` : `\nSección que se actualiza sola en «${site}»: ${results.filter((r) => !r.note).length} comprobaciones correctas.`);
  process.exit(code);
};

function request(method, path, { headers = {}, body } = {}) {
  return new Promise((resolve, reject) => {
    const data = body === undefined ? undefined : JSON.stringify(body);
    const all = { Host: host, ...headers };
    if (data !== undefined) { all['Content-Type'] = 'application/json'; all['Content-Length'] = Buffer.byteLength(data); }
    const req = http.request({ host: '127.0.0.1', port: Number(port), method, path, headers: all, timeout: 900_000 }, (res) => {
      const chunks = [];
      res.on('data', (c) => chunks.push(c));
      res.on('end', () => {
        const text = Buffer.concat(chunks).toString('utf8');
        let json = null;
        try { json = JSON.parse(text); } catch { /* no es JSON */ }
        resolve({ status: res.statusCode, headers: res.headers, text, json });
      });
    });
    req.on('error', reject);
    req.on('timeout', () => req.destroy(new Error(`tiempo agotado en ${method} ${path}`)));
    if (data !== undefined) req.write(data);
    req.end();
  });
}
// La sesión de la administradora en el navegador (para abrir la vista previa como la abriría ella). Los pasos de la
// sonda van con esa misma sesión: así los enlaces de vista previa que devuelve la herramienta son los de su navegador.
let cookie = '';
async function login(at = base) {
  const form = 'log=admin&pwd=password&wp-submit=1&testcookie=1';
  const r = await new Promise((resolve, reject) => {
    const req = http.request({ host: '127.0.0.1', port: Number(port), method: 'POST', path: `${at}/wp-login.php`, headers: { Host: host, 'Content-Type': 'application/x-www-form-urlencoded', 'Content-Length': Buffer.byteLength(form), Cookie: 'wordpress_test_cookie=WP%20Cookie%20check' }, timeout: 120_000 }, (res) => { res.resume(); res.on('end', () => resolve(res)); });
    req.on('error', reject);
    req.write(form);
    req.end();
  });
  cookie = (r.headers['set-cookie'] || []).map((c) => c.split(';')[0]).filter((c) => /^wordpress_/.test(c)).join('; ');
  return /wordpress_logged_in/.test(cookie);
}
// Un paso de la sonda (en una red, en el sitio de `at`).
const step = async (what, more = {}, at = base, how = process.env.PASO === 'rest' ? 'rest_route=%2Fdigi-dl%2Fv1%2Fpaso' : 'digi_dl=1') => {
  const r = await request('POST', `${at}/?${how}`, { headers: cookie ? { Cookie: cookie } : {}, body: { token, do: what, ...more } });
  if (!r.json) throw new Error(`La sonda no contestó JSON en «${what}»: ${r.status} ${r.text.slice(0, 400)}`);
  if (r.json.fatal) throw new Error(`Error fatal en «${what}»: ${r.json.fatal}`);
  return r.json;
};
// El mismo paso por la REST, como llegan el chat y el MCP de verdad.
const rest = (what, more = {}) => step(what, more, base, 'rest_route=%2Fdigi-dl%2Fv1%2Fpaso');
const tool = (input) => step('tool', { input });
const publish = (id) => step('ability', { name: 'elementor/publish-document', input: { post_id: id } });
// La página como la ve un visitante (sin sesión).
const visit = async (id, extra = '') => (await request('GET', `${base}/?page_id=${id}${extra}`)).text;

/* ---- Lectura del HTML público ---- */
const decode = (s) => s.replace(/<[^>]+>/g, '').replace(/&#(\d+);/g, (_, n) => String.fromCodePoint(Number(n))).replace(/&#x([0-9a-f]+);/gi, (_, n) => String.fromCodePoint(parseInt(n, 16))).replace(/&amp;/g, '&').replace(/&quot;/g, '"').replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&nbsp;/g, ' ').replace(/\s+/g, ' ').trim();
// Las secciones de la herramienta, en el orden de la página: su diseño, sus títulos, sus fotos y su HTML.
function sections(html) {
  const out = [];
  const open = /<(div|section)\b[^>]*class="[^"]*\bdigi-lista-viva\b[^"]*"[^>]*>/g;
  let m;
  while ((m = open.exec(html))) {
    const tag = m[1];
    const re = new RegExp(`<(/?)${tag}\\b[^>]*>`, 'g');
    re.lastIndex = m.index;
    let depth = 0;
    let end = html.length;
    let t;
    while ((t = re.exec(html))) {
      depth += t[1] ? -1 : 1;
      if (depth === 0) { end = re.lastIndex; break; }
    }
    const inner = html.slice(m.index, end);
    const titles = [...inner.matchAll(/<(h[1-6]|div|span|p)\b[^>]*class="[^"]*\bdigi-posts__title\b[^"]*"[^>]*>\s*<a[^>]*href="([^"]*)"[^>]*>([\s\S]*?)<\/a>/g)].map((x) => ({ title: decode(x[3]), href: x[2].replace(/&#038;|&amp;/g, '&') }));
    out.push({
      layout: (m[0].match(/digi-lista-viva--([a-z]+)/) || [])[1] || '',
      heading: decode((inner.match(/<h2\b[^>]*class="[^"]*elementor-heading-title[^"]*"[^>]*>([\s\S]*?)<\/h2>/) || [])[1] || ''),
      titles: titles.map((x) => x.title),
      links: titles.map((x) => x.href),
      images: (inner.match(/<div class="digi-posts__thumb">\s*<img\b[^>]*\bsrc="[^"]+"/g) || []).length,
      items: (inner.match(/class="[^"]*\bdigi-posts__item\b/g) || []).length,
      dates: (inner.match(/class="digi-posts__date"/g) || []).length,
      excerpts: (inner.match(/class="digi-posts__excerpt"/g) || []).length,
      badges: (inner.match(/class="digi-posts__badge"/g) || []).length,
      html: inner,
    });
    open.lastIndex = end;
  }
  return out;
}
const same = (a, b) => a.length === b.length && a.every((x, i) => x === b[i]);

// Una página entera, en escritorio y en celular (si hay Chrome).
async function shoot(id, name, only = '') {
  if (process.env.CHROME === '0' || !process.env.PUPPETEER_PATH) return null;
  const seen = {};
  const pptr = createRequire(`${process.env.PUPPETEER_PATH}/`)('puppeteer-core');
  mkdirSync(shots, { recursive: true });
  const browser = await pptr.launch({ executablePath: process.env.CHROME_BIN || (existsSync('/usr/bin/google-chrome') ? '/usr/bin/google-chrome' : '/usr/bin/chromium'), headless: 'new', protocolTimeout: 300_000, args: ['--no-sandbox', '--disable-gpu', '--hide-scrollbars', `--user-data-dir=${dir}/chrome`] });
  for (const [device, viewport] of [['escritorio', { width: 1366, height: 900 }], ['celular', { width: 390, height: 844, deviceScaleFactor: 2, isMobile: true, hasTouch: true }]]) {
    const tab = await browser.newPage();
    await tab.setViewport(viewport);
    await tab.goto(`http://${host}${base}/?page_id=${id}`, { waitUntil: 'networkidle2', timeout: 480_000 });
    await tab.evaluate(async () => { for (const i of document.images) i.loading = 'eager'; await Promise.race([Promise.all([...document.images].map((i) => (i.complete ? null : new Promise((r) => { i.onload = r; i.onerror = r; })))), new Promise((r) => setTimeout(r, 20000))]); });
    if (/convertir-despues/.test(name)) {
      const m = await tab.evaluate(() => ({ over: document.documentElement.scrollWidth - window.innerWidth, w: [...document.querySelectorAll('.digi-lista-viva')].map((el) => [Math.round(el.getBoundingClientRect().width), Math.round(el.parentElement.getBoundingClientRect().width), Math.round(el.getBoundingClientRect().height)]), cols: [...document.querySelectorAll('.digi-lista-viva')].map((el) => new Set([...el.querySelectorAll('.digi-posts__item')].map((i) => Math.round(i.getBoundingClientRect().left))).size), framed: document.querySelectorAll('.digi-lista-viva .digi-posts__card').length }));
      check(`K8-${device}`, m.over <= 1 && m.w.length === 2 && m.w.every(([a, b, h]) => a >= 0.8 * b && h > 100), `${device}: cada lista ocupa el ancho de su sección y nada se desborda`, j(m));
      // El acomodo del original: cuatro tarjetas por fila, sin marco (también en la página angosta); en celular, una por fila.
      check(`K9-${device}`, m.cols.every((c) => c === (device === 'celular' ? 1 : 4)) && m.framed === 0, device === 'celular' ? 'celular: una por fila, como siempre' : `escritorio: las listas conservan las cuatro por fila y el estilo sin marco de las tarjetas que sustituyen (sección de ${m.w[0] ? m.w[0][1] : '?'} px)`, j(m));
    }
    // El color y el peso con que se ven los títulos: los de las tarjetas hechas a mano (de la sección `only`, o todas)
    // y los de las listas que las sustituyen.
    seen[device] = await tab.evaluate((scope) => {
      const style = (el) => { const c = getComputedStyle(el); return `${c.color} ${c.fontWeight} ${c.fontFamily.split(',')[0].replace(/["']/g, '').trim()}`; };
      const root = scope ? document.querySelector(scope) : document;
      return {
        manual: [...new Set([...(root || document).querySelectorAll('h1, h2, h3, h4, h5, h6')].filter((el) => /^(A mano|Fija): /.test(el.textContent.trim())).map((el) => style(el.querySelector('a') || el)))],
        listas: [...new Set([...document.querySelectorAll('.digi-lista-viva .digi-posts__title a')].map(style))],
      };
    }, only);
    await tab.screenshot({ path: `${shots}/${name}-${device}.png`, fullPage: true });
    await tab.close();
  }
  await browser.close();
  return seen;
}

/* ---- Datos de cada sitio ---- */
const big = kind === 'grande';
const CAT = big ? 'Bollería' : 'Novedades';        // la categoría del caso
const CAT2 = big ? 'Galletas' : 'Recetas';         // otra categoría
const CAT_FOTO = big ? 'Bebidas' : 'Consejos';     // en el blog chico, una de sus cuatro más nuevas no tiene foto
const EMPTY = big ? 'Catering' : 'Eventos';
const TYPO = big ? 'Bolleríaz' : 'Novedadez';
const TEXTS = big ? ['Recetario de Prueba', 'Lo de esta semana', 'Suscríbete al boletín'] : ['Panadería de Prueba', 'Visítanos'];
const AFTER = big ? 'Lo de esta semana' : 'Panadería de Prueba';

try {
  /* ------------------------------------------------------------------ Preparación */
  start(`Preparación (${site})`);
  const logged = (await login()) || (base ? await login('') : false);
  if (!logged) note('sin sesión de navegador en este sitio: la herramienta no da el enlace de vista previa de WordPress (manda a create-preview-link)');
  const names = await step('abilities');
  const has = names.names.includes('digitalisimo-ia/dynamic-list');
  check('A0', has && names.mcp.includes('digitalisimo-ia/dynamic-list'), 'la herramienta existe en el sitio y el MCP de Elements la ofrece', j(names.names.filter((n) => n.startsWith('digitalisimo-ia/'))));
  if (!has) {
    if (expectFail) { log('Con el código anterior la herramienta no existe: es lo esperado.'); finish(0); }
    finish(1);
  }
  if (expectFail) { log('EXPECT_FAIL=1 pero la herramienta existe.'); finish(1); }
  const config = JSON.parse(readFileSync(`${dir}/probe/config.json`, 'utf8'));
  const t0 = Date.now();
  const seed = await step('seed', { site: kind, posts: config.posts });
  note(`sitio sembrado en ${Math.round((Date.now() - t0) / 1000)} s: ${j(seed)}`);
  const home = seed.home;
  check('A0b', seed.posts >= (big ? Math.min(config.posts, 200) : 14) && seed.images >= 12 && seed.containers === true, `el sitio tiene ${seed.posts} entradas publicadas con imagen y varias categorías (tema ${seed.theme}${seed.atomic ? ', editor atómico' : ''})`, j(seed));
  const before = await step('state', { post_id: home });
  check('D0', before.live.length === TEXTS.length && before.live.every((el) => el.hijos >= 2) && (!big || before.live.every((el) => el.tipo === 'e-flexbox')), `la portada tiene ${TEXTS.length} secciones${big ? ' de contenedores atómicos (V4)' : ' clásicas'} con sus hijos`, j(before.live));
  const html0 = await visit(home);
  check('D0b', TEXTS.every((t) => html0.includes(t)) && sections(html0).length === 0, 'y se ve completa, todavía sin ninguna sección de la herramienta');

  /* ------------------------------------------------------------------ Lo que el modelo recibe */
  start('Lo que recibe el modelo');
  const ctx = await step('context');
  check('A1', ctx.offered === true && ctx.variable.includes('digitalisimo-ia/dynamic-list') && ctx.variable.includes('No copies a mano') && ctx.fixed_has === false, `la herramienta está entre las ${ctx.tools} que se le ofrecen y la regla va en las instrucciones (parte variable)`, ctx.variable.slice(-700));
  const opt = await tool({ action: 'options', post_id: home });
  const post = (opt.tipos || []).find((t) => t.type === 'post') || {};
  const cats = ((post.clasificaciones || []).find((c) => c.taxonomy === 'category') || {}).mas_usadas || [];
  check('A2', post.publicadas === seed.posts && cats.some((c) => c.nombre === CAT) && !cats.some((c) => c.nombre === EMPTY) && same(opt.secciones || [], TEXTS) && (opt.disenos || []).length === 4, `options da las entradas (${post.publicadas}), sus categorías más usadas (sin la vacía), los diseños y las secciones de la portada`, j(opt).slice(0, 900));
  check('A2c', opt.como_usar && ['add', 'convert', 'undo'].every((k) => typeof opt.como_usar[k] === 'string' && opt.como_usar[k].length > 40), 'y cómo se usa cada acción (la descripción de la herramienta es corta: el detalle lo da options)', j(opt.como_usar).slice(0, 300));
  check('A2b', JSON.stringify(opt).length < 8000, `y cabe en lo que el Asistente le pasa al modelo (${JSON.stringify(opt).length} bytes)`);

  /* ------------------------------------------------------------------ A: el chat */
  start('A · El chat (modelo simulado), la tarjeta y la publicación');
  const input = { action: 'add', post_id: home, term: CAT, count: 4, layout: 'grid', show: ['image', 'date'] };
  const asked = await step('chat', { message: `pon en la portada las 4 últimas de ${CAT} con foto`, calls: [{ name: 'digitalisimo-ia-dynamic-list', input }] });
  const confirm = (asked.events || []).find((e) => e.type === 'confirm');
  const card = confirm ? confirm.action : null;
  check('A3', asked.status === 200 && asked.tool_names.includes('digitalisimo-ia-dynamic-list') && asked.system_has_rule, 'el modelo (simulado) recibe la herramienta en su catálogo y la regla en sus instrucciones', j({ status: asked.status, n: asked.tool_names.length }));
  check('A4', card && card.kind === 'write' && card.ack === false && card.undo === true, 'pedir la sección abre la tarjeta de confirmación (un cambio con deshacer, sin casilla)', j(asked.events).slice(0, 900));
  const text = card ? String(card.text) : '';
  check('A5', !/\d/.test(text) && text.includes('se actualiza sola') && text.includes(`cuatro entradas de «${CAT}» (categoría)`) && text.includes('con foto y fecha') && text.includes('al final') && text.includes('Tu sitio no cambia todavía'), 'la tarjeta lo dice en llano, sin números ni nombres internos', text);
  let state = await step('state', { post_id: home });
  check('A6', state.staged === null && state.hash === before.hash && state.changes === 0, 'nada se escribe antes del «sí»', j(state));
  const conversation = (asked.events.find((e) => e.id) || {}).id;
  const yes = await step('chat', { kind: 'confirm', conversation, action: card.id });
  const done = (yes.results[yes.results.length - 1] || {});
  const data = done.datos || {};
  check('A7', done.estado === 'ok' && data.ok === true && data.estado === 'guardada_sin_publicar' && (logged ? /preview=true/.test(data.preview_url || '') : !data.preview_url && /create-preview-link/.test(data.vista_previa || '')) && data.change_id && data.section_id, `tras el «sí» el modelo recibe que quedó guardada sin publicar, con ${logged ? 'la vista previa' : 'cómo verla (sin sesión de navegador: create-preview-link)'}, su change_id y su section_id`, j(done).slice(0, 1400));
  const expected = (await step('latest', { term: CAT, count: 4 })).titles;
  check('A8', same(data.ahora_salen || [], expected), `y lo que sale hoy, comprobado: ${j(expected)}`, j(data.ahora_salen));
  state = await step('state', { post_id: home });
  check('A9', state.hash === before.hash && state.status === 'publish' && Array.isArray(state.staged) && state.staged.length === TEXTS.length + 1 && /digi-lista-viva/.test(state.staged[state.staged.length - 1].clases), 'la sección quedó al final del autoguardado; lo publicado no cambió', j(state));
  let html = await visit(home);
  check('A10', sections(html).length === 0 && TEXTS.every((t) => html.includes(t)), 'un visitante sigue viendo la portada de antes (sin la sección) hasta que se publique');
  // La vista previa, abierta con la sesión de la administradora: ahí sí se ve la sección pendiente.
  const previewPath = String(data.preview_url || '').replace(/^https?:\/\/[^/]+/, '');
  const preview = logged && previewPath ? (await request('GET', previewPath, { headers: { Cookie: cookie } })).text : '';
  const pv = sections(preview);
  if (logged) check('A10b', pv.length === 1 && same(pv[0].titles, expected) && TEXTS.every((t) => preview.includes(t)), 'y la administradora la ve en su vista previa, con la sección ya puesta', j({ previewPath, secciones: pv.map((x) => x.titles) }));
  const raw = await step('raw', { post_id: home, section: data.section_id, staged: true });
  const listing = raw.section && raw.section.elements.find((e) => e.widgetType === 'digitalisimo-posts');
  const s = listing ? listing.settings : {};
  check('A11', s._skin === 'cards' && s.cards_posts_per_page === 4 && s.posts_query_id === 'digitalisimo_ia_lista' && s.pagination_type === '' && Array.isArray(s.posts_include_term_ids) && s.posts_include_term_ids.length === 1 && /digi-lista-viva digi-lista-viva--grid/.test(raw.section.settings.css_classes), 'el constructor conservó el listado tal como se armó (4 por página, la categoría, sin paginar, su identificador de consulta y la clase de la sección)', j(s).slice(0, 700));
  const pub = await publish(home);
  check('A12', !pub.error, 'publish-document publica lo pendiente', j(pub));
  html = await visit(home);
  let secs = sections(html);
  check('A13', secs.length === 1 && same(secs[0].titles, expected) && secs[0].heading === CAT, `el HTML público muestra las 4 últimas de «${CAT}», en orden, con el título de la sección`, j(secs.map((x) => [x.heading, x.titles])));
  check('A14', secs.length === 1 && secs[0].items === 4 && secs[0].images === 4 && secs[0].dates === 4 && secs[0].excerpts === 0 && secs[0].links.every((l) => /[?&]p=\d+/.test(l)), 'cada una con su foto, su fecha y su enlace a la entrada (sin resumen, que no se pidió)', j(secs[0] && { items: secs[0].items, images: secs[0].images, dates: secs[0].dates, links: secs[0].links }));
  check('D1', TEXTS.every((t) => html.includes(t)), 'y la portada conserva todo lo que tenía');
  const published = await step('state', { post_id: home });

  /* ------------------------------------------------------------------ B: una entrada nueva aparece sola */
  start('B · Una entrada nueva aparece sin tocar la página');
  const fresh = `Nota nueva de prueba en ${CAT}`;
  const created = await step('new_post', { title: fresh, term: CAT, offset: -30 });
  check('B1', created.status === 'publish', 'se publica una entrada nueva en esa categoría', j(created));
  html = await visit(home);
  secs = sections(html);
  check('B2', secs.length === 1 && same(secs[0].titles, [fresh, ...expected.slice(0, 3)]), 'aparece la primera en la sección y la más vieja de las cuatro sale', j(secs[0] && secs[0].titles));
  state = await step('state', { post_id: home });
  check('B3', state.hash === published.hash && state.modified === published.modified && state.staged === null, 'sin tocar la página: su contenido guardado y su fecha de modificación son los mismos', j([state.hash, published.hash, state.modified, published.modified]));
  const other = `Nota nueva de prueba en ${CAT2}`;
  const createdOther = await step('new_post', { title: other, term: CAT2, offset: -10 });
  html = await visit(home);
  check('B4', createdOther.status === 'publish' && same(sections(html)[0].titles, [fresh, ...expected.slice(0, 3)]) && !sections(html)[0].html.includes(other), `una entrada nueva de otra categoría («${CAT2}») no entra en esta sección`, j(sections(html)[0].titles));

  /* ------------------------------------------------------------------ C: sin repetir */
  start('C · Dos secciones que no repiten entradas');
  const top = await tool({ action: 'add', post_id: home, position: 'start', count: 4, layout: 'grid', title: 'Lo más reciente' });
  const norep = await tool({ action: 'add', post_id: home, term: CAT, count: 4, layout: 'list', no_repeat: true, title: `Más de ${CAT}` });
  check('C1', top.ok === true && norep.ok === true && /No repite/.test(norep.nota || ''), 'se agregan «lo más reciente del sitio» al principio y otra de la categoría con no_repeat al final', j([top, norep]).slice(0, 600));
  await publish(home);
  html = await visit(home);
  secs = sections(html);
  const [sAll, sCat, sNo] = secs;
  const overlap = (a, b) => a.filter((x) => b.includes(x));
  check('C2', secs.length === 3 && sAll.heading === 'Lo más reciente' && sCat.heading === CAT && sNo.heading === `Más de ${CAT}` && sAll.titles.length === 4, 'las tres secciones salen en su lugar (al principio, la de antes y al final)', j(secs.map((x) => [x.heading, x.layout, x.titles.length])));
  check('C3', sAll.titles.includes(other) && sAll.titles.includes(fresh) && overlap(sAll.titles, sCat.titles).length >= 1, 'sin pedirlo, dos secciones sí repiten (la nota nueva sale en «lo más reciente» y en su categoría)', j([sAll.titles, sCat.titles]));
  const allCat = (await step('latest', { term: CAT, count: 12 })).titles;
  const wanted = allCat.filter((t) => !sAll.titles.includes(t) && !sCat.titles.includes(t)).slice(0, 4);
  check('C4', sNo.titles.length >= 1 && overlap(sNo.titles, sAll.titles).length === 0 && overlap(sNo.titles, sCat.titles).length === 0 && same(sNo.titles, wanted), 'con no_repeat la sección no repite ninguna de las de arriba: muestra las siguientes de la categoría', j({ muestra: sNo.titles, esperado: wanted }));
  check('D2', TEXTS.every((t) => html.includes(t)), 'la portada sigue con todo su contenido');

  /* ------------------------------------------------------------------ E: lo que no se puede */
  start('E · Lo que no se puede');
  const stateE = await step('state', { post_id: home });
  let bad = await tool({ action: 'add', post_id: home, term: TYPO, count: 4 });
  check('E1', bad.error && /No encontré/.test(bad.message) && bad.message.includes(`Parecidas: «${CAT}»`) && /no elijas otra/.test(bad.message), 'una categoría mal escrita no crea nada y dice la parecida', j(bad));
  bad = await tool({ action: 'add', post_id: home, term: EMPTY });
  check('E2', bad.error && bad.message.includes(`«${EMPTY}» existe pero no tiene entradas que mostrar`) && bad.message.includes(`«${CAT}»`), 'una categoría vacía no deja una sección vacía y dice cuáles sí tienen entradas', j(bad));
  bad = await tool({ action: 'add', post_id: seed.plain, count: 3 });
  check('E3', bad.error && /no está hecha con el constructor/.test(bad.message), 'una página que no es del constructor lo dice', j(bad));
  if (big) {
    bad = await tool({ action: 'add', post_id: home, term: 'Temporada' });
    check('E4', bad.error && /Hay dos que coinciden con «Temporada»/.test(bad.message) && /categoría/.test(bad.message) && /etiqueta/.test(bad.message), 'un nombre que es categoría y etiqueta se pregunta', j(bad));
  }
  // Quien no puede editar una página no se entera ni de cómo se llama (una autora y una página privada ajena).
  const byTitle = await step('tool', { as: 'autora', input: { action: 'options', page: 'Plan confidencial' } });
  const byId = await step('tool', { as: 'autora', input: { action: 'add', post_id: seed.private, count: 3 } });
  const ownTitle = await tool({ action: 'options', page: 'Plan confidencial' });
  check('E8', byTitle.error && !/de precios/.test(j(byTitle)) && byId.error && /no puede editar esa página/.test(byId.message) && !/confidencial/i.test(j(byId)) && ownTitle.post_id === seed.private, 'a quien no puede editar una página no se le dice su título (ni buscándola por una parte del nombre ni por su número); a su dueña sí', j([byTitle, byId]).slice(0, 600));
  bad = await tool({ action: 'add', post_id: home, count: 40 });
  check('E6', !!bad.error, 'pedir más de 12 no pasa', j(bad).slice(0, 300));
  const stateE2 = await step('state', { post_id: home });
  check('E7', stateE2.hash === stateE.hash && stateE2.changes === stateE.changes && j(stateE2.staged) === j(stateE.staged), 'y ninguno de esos intentos cambió la página ni dejó nada pendiente', j([stateE, stateE2]).slice(0, 600));
  if (big) {
    const acc = await tool({ action: 'add', post_id: home, term: 'bolleria', count: 2, layout: 'headlines', title: '' });
    const back = acc.ok ? await tool({ action: 'undo', change_id: acc.change_id }) : {};
    check('E5', acc.ok === true && /«Bollería»/.test(acc.muestra) && back.deshecho === true, '«bolleria», sin acento ni mayúscula, se entiende (y se deshace)', j([acc, back]).slice(0, 400));
  }

  /* ------------------------------------------------------------------ F: cambiar en su lugar y deshacer */
  start('F · Cambiar una sección y deshacer');
  const list = await tool({ action: 'options', post_id: home });
  check('F1', (list.listados || []).length === 3 && list.listados[0].section_id === top.section_id && list.listados[0].layout === 'grid' && list.listados[1].term === CAT, 'options lista las tres secciones de la herramienta con lo que muestran', j(list.listados));
  // Lo que la persona le agregó a la sección (un botón) se queda al cambiarla.
  const added = await step('inject', { post_id: home, section: top.section_id, text: 'Ver todas las notas' });
  const swapCard = await step('chat', { message: 'cambia esa sección por cinco titulares', calls: [{ name: 'digitalisimo-ia-dynamic-list', input: { action: 'add', post_id: home, replace: top.section_id, count: 5, layout: 'headlines', title: 'Titulares' } }] });
  const swapText = ((swapCard.events || []).find((e) => e.type === 'confirm') || { action: {} }).action.text || '';
  check('F1b', added.ok === true && /Lo demás de la sección queda como está/.test(swapText) && /Su título pasa a ser «Titulares»/.test(swapText), 'cambiar una sección pasa por la tarjeta, que dice que lo demás de la sección queda como está', swapText || j(swapCard.events).slice(0, 600));
  const swap = await tool({ action: 'add', post_id: home, replace: top.section_id, count: 5, layout: 'headlines', title: 'Titulares' });
  await publish(home);
  secs = sections(await visit(home));
  check('F2b', swap.ok === true && swap.section_id === top.section_id && secs[0] && /Ver todas las notas/.test(secs[0].html), 'y el botón que la persona le agregó sigue en la sección, que es la misma', j(swap).slice(0, 400));
  check('F2', swap.ok === true && secs.length === 3 && secs[0].layout === 'headlines' && secs[0].titles.length === 5 && secs[0].images === 0 && secs[0].heading === 'Titulares', 'replace cambia la sección en su lugar: cinco titulares sin foto donde había cuatro tarjetas', j(secs.map((x) => [x.heading, x.layout, x.titles.length, x.images])));
  const undo1 = await tool({ action: 'undo', change_id: swap.change_id });
  await publish(home);
  secs = sections(await visit(home));
  check('F3', undo1.deshecho === true && secs.length === 3 && secs[0].layout === 'grid' && secs[0].titles.length === 4 && secs[0].heading === 'Lo más reciente' && /Ver todas las notas/.test(secs[0].html), 'deshacer ese cambio deja la sección anterior (con el botón)', j(secs.map((x) => [x.heading, x.layout, x.titles.length])));
  const undo2 = await tool({ action: 'undo', change_id: norep.change_id });
  await publish(home);
  html = await visit(home);
  secs = sections(html);
  check('F4', undo2.deshecho === true && secs.length === 2 && secs[1].heading === CAT, 'deshacer el alta quita la sección de la página publicada', j(secs.map((x) => x.heading)));
  const after = await step('state', { post_id: home });
  check('D3', TEXTS.every((t) => html.includes(t)) && before.live.every((el) => after.live.some((now) => now.id === el.id && now.hijos === el.hijos && now.tipo === el.tipo)), `la portada no quedó vacía: sus ${TEXTS.length} secciones${big ? ' atómicas (V4)' : ''} siguen con sus mismos hijos y su texto`, j(after.live));

  /* ------------------------------------------------------------------ X: una red */
  if (base) {
    start('X · En una red, todo queda en su sitio');
    const here = await step('option');
    const main = await step('option', {}, '');
    check('X1', here.blog !== main.blog && here.changes >= 1 && main.changes === 0, 'el registro de cambios (para deshacer) vive en el sitio donde se hizo, no en el principal', j([here, main]));
    const mainOpt = await step('tool', { input: { action: 'options' } }, '');
    const mainPosts = ((mainOpt.tipos || []).find((t) => t.type === 'post') || {}).publicadas;
    check('X2', mainPosts === main.posts && mainPosts !== here.posts, 'y el sitio principal sólo ve su propio contenido', j([mainPosts, main.posts, here.posts]));
  }

  /* ------------------------------------------------------------------ K: convertir lo hecho a mano */
  start('K · De tarjetas hechas a mano a listas que se actualizan solas');
  for (const type of ['posts', 'loop-grid', 'archive-posts', 'digitalisimo-posts']) {
    const r = await step('ability', { name: 'elementor/get-widget-schema', input: { widget_type: type } });
    check(`K0-${type}`, r.error && /digitalisimo-ia\/dynamic-list/.test(r.message) && /SÍ se puede/.test(r.message), `buscar el widget «${type}» en el constructor dice con qué se hace`, j(r).slice(0, 400));
  }
  const manual = await step('manual', { site: kind, cats: [CAT, CAT2] });
  const mBefore = await step('tree', { post_id: manual.id });
  const mHtml0 = await visit(manual.id);
  check('K1', /A mano: /.test(mHtml0) && /Fija: /.test(mHtml0) && /Suscríbete a los avisos/.test(mHtml0) && sections(mHtml0).length === 0 && mBefore.tree.length === 4, `una página publicada con cuatro secciones de tarjetas escritas a mano${big ? ' (atómicas, V4)' : ' (clásicas)'}: dos de notas, una de servicios y una con un aviso entre sus tarjetas`, j(manual));
  const mShot = async (name) => (site !== 'red' ? shoot(manual.id, `${site}-convertir-${name}`) : null);
  const mSeen0 = await mShot('antes');
  const mAsk = await step('chat', { message: 'que estas secciones se llenen solas con lo nuevo', calls: [{ name: 'digitalisimo-ia-dynamic-list', input: { action: 'convert', post_id: manual.id } }] });
  const mCards = (mAsk.events || []).filter((e) => e.type === 'confirm');
  const mText = mCards[0] ? mCards[0].action.text : '';
  check('K2', mCards.length === 1 && mText.includes('en dos secciones') && mText.includes(`«${CAT}» (cuatro tarjetas fijas por cuatro entradas de «${CAT}» (categoría)`) && mText.includes(`«${CAT2}»`) && mText.includes('No toco «Servicios» (sus tarjetas no enlazan a publicaciones del sitio') && mText.includes('«Boletín» (sus tarjetas comparten fila con') && mText.includes('serán los de cada publicación'), 'un solo pedido, una sola tarjeta que dice qué secciones cambian, cuáles no toca y por qué', mText || j(mAsk).slice(0, 900));
  // La tarjeta guarda la huella de lo que mostró: con otra huella (la página ya no es la que se vio) no se cambia nada.
  const mStale = await tool({ action: 'convert', post_id: manual.id, plan_seal: '0'.repeat(32) });
  check('K2b', mStale.error && /cambió después de mostrarse la tarjeta/.test(mStale.message) && j((await step('tree', { post_id: manual.id })).tree) === j(mBefore.tree), 'con la huella de otra página no cambia nada y lo dice', j(mStale).slice(0, 400));
  if (mCards[0]) {
    const mYes = await step('chat', { kind: 'confirm', conversation: (mAsk.events.find((e) => e.id) || {}).id, action: mCards[0].action.id });
    const mDone = ((mYes.results[mYes.results.length - 1] || {}).datos) || {};
    check('K3', mDone.ok === true && mDone.secciones.length === 2 && /A mano: /.test(await visit(manual.id)), 'tras el «sí» (con la huella de la tarjeta) queda guardado sin publicar: los visitantes siguen viendo lo de antes', j(mYes.results).slice(0, 900));
    const mLeft = mDone.sin_cambiar || [];
    check('K3b', mLeft.length === 2 && mLeft.every((r) => r.motivo) && mLeft.map((r) => r.titulo).join() === 'Servicios,Boletín', 'la respuesta nombra las secciones que no tocó, cada una con su motivo', j(mLeft));
    await publish(manual.id);
    let mHtml = await visit(manual.id);
    let ms = sections(mHtml);
    const mWant = [(await step('latest', { term: CAT, count: 4 })).titles, (await step('latest', { term: CAT2, count: 4 })).titles];
    check('K4', ms.length === 2 && same(ms[0].titles, mWant[0]) && same(ms[1].titles, mWant[1]) && ms.every((x) => x.images >= 3 && x.heading === ''), 'publicado, cada sección muestra las 4 últimas de su categoría, con foto y sin un segundo título', j(ms.map((x) => [x.heading, x.titles, x.images])));
    const order = [CAT, mWant[0][0], CAT2, mWant[1][0], 'Servicios', 'Entregas a domicilio'].map((t) => decode(mHtml.replace(/<(script|style)[\s\S]*?<\/\1>/g, '').replace(/<head[\s\S]*?<\/head>/, '')).indexOf(t));
    check('K5', !/A mano: /.test(mHtml.replace(/A mano: (Entregas|Pedidos)/g, '')) && order.every((x) => x >= 0) && order[1] < order[3] && order[3] < order[5], 'en su mismo lugar, con sus títulos; las tarjetas copiadas ya no están y Servicios sigue igual', j(order));
    check('K5b', /Fija: /.test(mHtml) && /Suscríbete a los avisos/.test(mHtml) && (mHtml.match(/Fija: /g) || []).length === (mHtml0.match(/Fija: /g) || []).length, 'la sección con un aviso entre sus tarjetas sigue entera: sus tarjetas y el aviso', '');
    if (!big) {
      const tag = (mHtml.match(/<[a-z]+[^>]*\sid="seccion-uno"[^>]*>/) || [''])[0];
      check('K10', /id="seccion-uno"/.test(mHtml0) && /digi-lista-viva/.test(tag), 'la lista conserva el ancla del contenedor que sustituye (los enlaces a #seccion-uno siguen sirviendo)', tag || 'sin ancla');
    }
    const mSeen = await mShot('despues');
    if (mSeen0 && mSeen) {
      for (const device of ['escritorio', 'celular']) {
        const was = mSeen0[device].manual;
        const now = mSeen[device].listas;
        // En el sitio grande las tarjetas atómicas no dicen su peso (lo pone el tema): se comparan el color y la letra.
        const part = (x) => (big ? String(x).replace(/\) \S+ /, ') ') : String(x));
        check(`K11-${device}`, was.length === 1 && now.length === 1 && part(now[0]) === part(was[0]), `${device}: los títulos de las listas se ven con el mismo color${big ? ' y la misma letra' : ', el mismo peso y la misma letra'} que los de las tarjetas que sustituyen (${was[0]})`, j({ antes: was, despues: now }));
      }
      const find = (nodes) => { for (const n of nodes || []) { if (n.widgetType === 'digitalisimo-posts') return n; const f = find(n.elements); if (f) return f; } return null; };
      const ls = (find((await step('tree', { post_id: manual.id })).tree) || {}).settings || {};
      note(`ajustes del título del primer listado: ${j(Object.fromEntries(Object.entries(ls).filter(([k]) => /title_(color|typography)|__globals__|_skin/.test(k))))}`);
    }
    const mNew = `Otra nota nueva en ${CAT2}`;
    await step('new_post', { title: mNew, term: CAT2, offset: -5 });
    ms = sections(await visit(manual.id));
    check('K6', ms[1] && ms[1].titles[0] === mNew, 'una nota nueva entra sola en su sección', j(ms.map((x) => x.titles)));
    const mUndo = await tool({ action: 'undo', change_id: mDone.change_id });
    await publish(manual.id);
    const mAfter = await step('tree', { post_id: manual.id });
    const ids = (t) => j(t, null).replace(/"(styles|editor_settings|interactions)":\{[^]*?\}/g, '').match(/"id":"[^"]+"/g);
    mHtml = await visit(manual.id);
    check('K7', mUndo.deshecho === true && sections(mHtml).length === 0 && /A mano: /.test(mHtml) && j(ids(mAfter.tree)) === j(ids(mBefore.tree)), 'deshacer devuelve las tarjetas de antes, en su orden', j([mUndo, mAfter.tree]).slice(0, 700));
  }

  /* ------------------------------------------------------------------ S: una persona sin HTML libre, de la petición a lo que ve el visitante */
  if (!big) {
    start('S · Sin permiso de HTML libre: se guarda, se publica y sale con sus estilos');
    // Por el chat, con su tarjeta y su «sí».
    const hers = async (name, input) => {
      const ask = await rest('chat', { as: 'sin_html', message: 'hazlo', calls: [{ name, input }] });
      const act = ((ask.events || []).find((e) => e.type === 'confirm') || {}).action;
      if (!act) return { error: 'sin tarjeta', ask: ask.results.length ? ask.results : ask.events };
      const yes = await rest('chat', { as: 'sin_html', kind: 'confirm', conversation: (ask.events.find((e) => e.id) || {}).id, action: act.id });
      const last = yes.results[yes.results.length - 1] || {};
      return last.estado === 'ok' ? last.datos || {} : { error: last };
    };
    for (const estado of ['publish', 'draft']) {
      for (const [what, input, count] of [['agregar', { action: 'add', type: 'post', term: CAT, count: 3 }, 1], ['convertir', { action: 'convert' }, 2]]) {
        const page = await step('sin_html', { site: kind, cats: [CAT, CAT2], estado });
        if (estado === 'publish') await visit(page.id);
        await new Promise((done) => setTimeout(done, 1200));
        const did = await hers('digitalisimo-ia-dynamic-list', { ...input, post_id: page.id });
        const live = await hers('digitalisimo-publish-document', { post_id: page.id });
        const html = await visit(page.id);
        const seen = sections(html);
        const ids = seen.map((x) => (x.html.match(/\belementor-element-([0-9a-z]+)\b/) || [])[1]);
        const href = (html.match(new RegExp(`href=["']([^"']*/post-${page.id}\\.css[^"']*)`)) || [])[1];
        const css = (href ? (await request('GET', new URL(href.replace(/&#038;|&amp;/g, '&'), 'http://x').pathname)).text : '') + (html.match(new RegExp(`<style id=["']elementor-post-${page.id}["'][^>]*>([\\s\\S]*?)</style>`)) || ['', ''])[1];
        const name = `${what} en una página ${estado === 'draft' ? 'en borrador' : 'publicada'}`;
        check(`S1-${what}-${estado}`, page.estado === estado && page.css && did.ok === true && !/sí quedó guardado|falló/.test(j(did)), `${name}: se guarda entero, sin que nada falle después`, j([page, did]).slice(0, 700));
        check(`S2-${what}-${estado}`, !live.error && seen.length === count && seen.every((x) => x.titles.length >= 3), `${name}: publicada, el visitante la ve`, j([live, seen.map((x) => x.titles)]).slice(0, 700));
        check(`S3-${what}-${estado}`, ids.length === count && ids.every((id) => id && css.includes(`.elementor-element-${id}`)), `${name}: el CSS público trae las reglas de cada sección nueva`, j({ ids, href, bytes: css.length }));
      }
    }
  }

  /* ------------------------------------------------------------------ W: pestañas, acordeón y carrusel reales */
  if (!big) {
    start('W · Tarjetas dentro de pestañas, de un acordeón y de un carrusel: no se cruza la frontera de un widget');
    const nested = await step('nested');
    const wBefore = await step('tree', { post_id: nested.id });
    const wHtml0 = await visit(nested.id);
    const manualCards = (html) => (html.match(/A mano: /g) || []).length;
    check('W1', Object.values(nested.widgets).every(Boolean) && /e-n-tabs/.test(wHtml0) && /e-n-accordion/.test(wHtml0) && /e-n-carousel/.test(wHtml0) && manualCards(wHtml0) === nested.cards && nested.cards === 16, `una página publicada con pestañas, acordeón y carrusel reales del constructor, con ${nested.cards} tarjetas de notas escritas a mano (trece dentro de ellos y tres en una sección normal)`, j(nested));
    const wShot = async (name) => (site !== 'red' ? shoot(nested.id, `${site}-pestanas-${name}`, '[data-id="w4a0001"]') : null);
    const wSeen0 = await wShot('antes');
    const wOpt = await tool({ action: 'options', post_id: nested.id });
    const wNo = wOpt.no_convertibles || [];
    check('W2', (wOpt.tarjetas_fijas || []).length === 1 && wOpt.tarjetas_fijas[0].section === 'Consejos' && wNo.length === 3 && wNo.map((r) => r.pieza).join() === 'nested-tabs,nested-accordion,nested-carousel' && /unas pestañas/.test(wNo[0].motivo) && /un acordeón/.test(wNo[1].motivo) && /un carrusel/.test(wNo[2].motivo), 'options da una sola sección de tarjetas que se puede cambiar; las de las pestañas, el acordeón y el carrusel, como no convertibles y con su motivo', j([wOpt.tarjetas_fijas, wNo]).slice(0, 900));
    for (const [name, word] of [['Lo nuevo', 'pestañas'], ['Para leer con calma', 'acordeón'], ['Para no perderse', 'carrusel']]) {
      const r = await tool({ action: 'convert', post_id: nested.id, sections: [{ section: name }] });
      check(`W3-${word}`, r.error && r.data && r.data.status === 422 && r.message.includes(`«${name}»`) && r.message.includes(word) && j((await step('tree', { post_id: nested.id })).tree) === j(wBefore.tree) && (await step('state', { post_id: nested.id })).staged === null, `pedir por su nombre la sección del ${word === 'pestañas' ? 'widget de pestañas' : word} es un error con su motivo y no cambia nada`, j(r).slice(0, 500));
    }
    const wAsk = await step('chat', { message: 'que las secciones de notas de esta página se llenen solas', calls: [{ name: 'digitalisimo-ia-dynamic-list', input: { action: 'convert', post_id: nested.id } }] });
    const wCard = (wAsk.events || []).find((e) => e.type === 'confirm');
    const wText = wCard ? wCard.action.text : '';
    check('W4', wCard && wText.includes('en una sección: «Consejos»') && wText.includes('No toco «Lo nuevo» (sus tarjetas están dentro de unas pestañas') && wText.includes('«Para leer con calma» (sus tarjetas están dentro de un acordeón') && wText.includes('«Para no perderse» (sus tarjetas están dentro de un carrusel'), 'sin nombrar ninguna, la tarjeta de confirmación cambia sólo «Consejos» y dice por qué no toca las otras tres', wText || j(wAsk.events).slice(0, 900));
    if (wCard) {
      const wYes = await step('chat', { kind: 'confirm', conversation: (wAsk.events.find((e) => e.id) || {}).id, action: wCard.action.id });
      const wDone = ((wYes.results[wYes.results.length - 1] || {}).datos) || {};
      await publish(nested.id);
      const wHtml = await visit(nested.id);
      const ws = sections(wHtml);
      const wAfter = await step('tree', { post_id: nested.id });
      const wWant = (await step('latest', { term: 'Consejos', count: 3 })).titles;
      check('W5', wDone.ok === true && (wDone.sin_cambiar || []).length === 3 && ws.length === 1 && same(ws[0].titles, wWant) && manualCards(wHtml) === 13, 'publicado: «Consejos» muestra sus tres últimas y las trece tarjetas de las pestañas, el acordeón y el carrusel siguen ahí', j([wDone, ws.map((x) => x.titles), manualCards(wHtml)]).slice(0, 900));
      check('W6', j(wAfter.tree.slice(0, 3)) === j(wBefore.tree.slice(0, 3)) && /e-n-tabs/.test(wHtml) && /e-n-accordion/.test(wHtml) && /e-n-carousel/.test(wHtml), 'las tres secciones con widgets que llevan hijos quedaron idénticas, elemento por elemento');
      const wSeen = await wShot('despues');
      if (wSeen0 && wSeen) {
        const was = wSeen0.escritorio.manual;
        const now = wSeen.escritorio.listas;
        check('W7', was.length === 1 && now.length === 1 && was[0] === now[0] && /^rgb\(122, 75, 30\) /.test(now[0]), `los títulos de la lista se ven como los de las tarjetas que sustituye: el café del negocio y su peso (${was[0]}), no el color del texto`, j({ antes: was, despues: now }));
      }
      const wUndo = await tool({ action: 'undo', change_id: wDone.change_id });
      await publish(nested.id);
      const wBack = await step('tree', { post_id: nested.id });
      check('W8', wUndo.deshecho === true && j(wBack.tree) === j(wBefore.tree) && manualCards(await visit(nested.id)) === 16, 'deshacer deja la página idéntica a la de antes, elemento por elemento', j(wUndo).slice(0, 300));
    }
  }

  /* ------------------------------------------------------------------ G: las variantes en Chrome */
  const page = seed.variants;
  start('G · Las cuatro variantes');
  const v = {
    grid: await tool({ action: 'add', post_id: page, term: CAT_FOTO, count: 4, layout: 'grid', show: ['image', 'date', 'category'] }),
    featured: await tool({ action: 'add', post_id: page, count: 4, layout: 'featured', title: 'Una destacada y tres chicas' }),
    list: await tool({ action: 'add', post_id: page, term: CAT2, count: 3, layout: 'list' }),
    headlines: await tool({ action: 'add', post_id: page, count: 8, layout: 'headlines', title: 'Titulares' }),
  };
  check('G1', Object.values(v).every((r) => r.ok === true), 'las cuatro variantes se agregan a una página', j(Object.values(v).map((r) => r.error ? r.message : r.muestra)));
  if (!big) check('G1b', v.grid.sin_foto === 1 && /1 de las 4 que salen ahora no tiene imagen destacada/.test(v.grid.nota), 'avisa que una de las que salen hoy no tiene imagen destacada', v.grid.nota);
  await publish(page);
  const vhtml = await visit(page);
  const vs = Object.fromEntries(sections(vhtml).map((x) => [x.layout, x]));
  check('G2', vs.grid && vs.featured && vs.list && vs.headlines && vs.grid.items === 4 && vs.featured.items === 4 && vs.list.items === 3 && vs.headlines.items === 8, 'cada una pinta las que se pidieron (4, 1 + 3, 3 y 8)', j(Object.values(vs).map((x) => [x.layout, x.items])));
  check('G3', vs.grid.badges === vs.grid.images && vs.grid.dates === 4 && vs.grid.images === (big ? 4 : 3) && vs.featured.images === 4 && vs.featured.excerpts === 1 && vs.list.images === 3 && vs.list.excerpts === 3 && vs.headlines.images === 0 && vs.headlines.dates === 8, 'con lo suyo: tarjetas con su categoría y fecha, la destacada con resumen, la lista con foto y resumen, los titulares sin foto', j(Object.values(vs).map((x) => ({ l: x.layout, img: x.images, ex: x.excerpts, b: x.badges, d: x.dates }))));
  const feat = (await step('latest', { count: 4 })).titles;
  check('G4', same(vs.featured.titles, feat), 'la destacada es la más nueva del sitio y las chicas son las tres siguientes (sin repetirla)', j([vs.featured.titles, feat]));
  const look = await step('look');
  note(`colores y letras que la herramienta tomó del sitio: ${j(look.palette)}`);

  let puppeteer = null;
  if (process.env.CHROME !== '0' && process.env.PUPPETEER_PATH) {
    try { puppeteer = createRequire(`${process.env.PUPPETEER_PATH}/`)('puppeteer-core'); } catch { puppeteer = null; }
  }
  if (!puppeteer || site === 'red') {
    note(site === 'red' ? 'Chrome: las variantes se miran en «chico» (el mismo sitio, sin la red)' : 'Chrome no disponible: sin medidas en pantalla ni capturas');
  } else {
    mkdirSync(shots, { recursive: true });
    const browser = await puppeteer.launch({ executablePath: process.env.CHROME_BIN || (existsSync('/usr/bin/google-chrome') ? '/usr/bin/google-chrome' : '/usr/bin/chromium'), headless: 'new', protocolTimeout: 300_000, args: ['--no-sandbox', '--disable-gpu', '--hide-scrollbars', `--user-data-dir=${dir}/chrome`] });
    const rgb = (hex) => { const n = parseInt(hex.slice(1), 16); return `rgb(${n >> 16}, ${(n >> 8) & 255}, ${n & 255})`; };
    const measure = () => [...document.querySelectorAll('.digi-lista-viva')].map((sec) => {
      const box = (el) => { const b = el.getBoundingClientRect(); return { x: Math.round(b.left), y: Math.round(b.top + window.scrollY), w: Math.round(b.width), h: Math.round(b.height) }; };
      const title = sec.querySelector('.digi-posts__title a');
      const heading = sec.querySelector('.elementor-heading-title');
      const badge = sec.querySelector('.digi-posts__badge');
      const thumb = sec.querySelector('.digi-posts__thumb-link');
      const textBox = sec.querySelector('.digi-posts__text');
      return {
        layout: (sec.className.match(/digi-lista-viva--([a-z]+)/) || [])[1],
        box: box(sec),
        items: [...sec.querySelectorAll('.digi-posts__item')].map(box),
        listings: [...sec.querySelectorAll('.elementor-widget-digitalisimo-posts')].map(box),
        images: [...sec.querySelectorAll('.digi-posts__thumb img')].map((i) => i.complete && i.naturalWidth > 0),
        thumb: thumb ? box(thumb) : null,
        text: textBox ? box(textBox) : null,
        titleColor: title ? getComputedStyle(title).color : '',
        titleFont: title ? getComputedStyle(title).fontFamily : '',
        titleSize: title ? parseFloat(getComputedStyle(title).fontSize) : 0,
        headingColor: heading ? getComputedStyle(heading).color : '',
        headingFont: heading ? getComputedStyle(heading).fontFamily : '',
        badgeBg: badge ? getComputedStyle(badge).backgroundColor : '',
        badgeColor: badge ? getComputedStyle(badge).color : '',
        overflow: document.documentElement.scrollWidth - window.innerWidth,
        // Cuánto se sale por abajo lo que lleva dentro (0: todo cabe en su caja).
        spill: Math.round(Math.max(...[...sec.querySelectorAll('.digi-posts__item, .digi-posts__thumb, .elementor-widget')].map((el) => el.getBoundingClientRect().bottom)) - sec.getBoundingClientRect().bottom),
      };
    });
    const seen = {};
    for (const [device, viewport] of [['escritorio', { width: 1366, height: 900, deviceScaleFactor: 1 }], ['celular', { width: 390, height: 844, deviceScaleFactor: 2, isMobile: true, hasTouch: true }]]) {
      const tab = await browser.newPage();
      await tab.setViewport(viewport);
      await tab.goto(`http://${host}${base}/?page_id=${page}`, { waitUntil: 'networkidle2', timeout: 480_000 });
      // Las fotos de abajo cargan al acercarse (lazy): se piden todas y se espera, con tope.
      await tab.evaluate(async () => {
        document.documentElement.style.scrollBehavior = 'auto';
        for (const i of document.images) i.loading = 'eager';
        window.scrollTo(0, document.body.scrollHeight);
        await new Promise((r) => setTimeout(r, 400));
        window.scrollTo(0, 0);
        await new Promise((r) => setTimeout(r, 600));
        await Promise.race([Promise.all([...document.images].map((i) => (i.complete ? null : new Promise((r) => { i.onload = r; i.onerror = r; })))), new Promise((r) => setTimeout(r, 20000))]);
      });
      seen[device] = Object.fromEntries((await tab.evaluate(measure)).map((x) => [x.layout, x]));
      for (const layout of ['grid', 'featured', 'list', 'headlines']) {
        const el = await tab.$(`.digi-lista-viva--${layout}`);
        if (el) await el.screenshot({ path: `${shots}/${site}-${layout}-${device}.png` });
      }
      await tab.screenshot({ path: `${shots}/${site}-pagina-${device}.png`, fullPage: true });
      await tab.close();
    }
    const tabHome = await browser.newPage();
    await tabHome.setViewport({ width: 1366, height: 900, deviceScaleFactor: 1 });
    await tabHome.goto(`http://${host}${base}/?page_id=${home}`, { waitUntil: 'networkidle2', timeout: 480_000 });
    await tabHome.screenshot({ path: `${shots}/${site}-portada-escritorio.png`, fullPage: true });
    await tabHome.close();
    await browser.close();
    const d = seen.escritorio;
    const m = seen.celular;
    const xs = (items) => [...new Set(items.map((i) => i.x))].length;
    const ys = (items) => [...new Set(items.map((i) => i.y))].length;
    // El tema de bloques del sitio grande da 645 px de contenido: ahí las tarjetas van de dos en dos.
    const narrow = d.grid.box.w < 900;
    check('G5', narrow ? xs(d.grid.items) === 2 && ys(d.grid.items) === 2 && d.grid.items.every((i) => i.w >= 250) : xs(d.grid.items) === 4 && ys(d.grid.items) === 1, narrow ? `escritorio: en una página angosta (${d.grid.box.w} px) las cuatro tarjetas van de dos en dos, sin apretarse` : 'escritorio: las cuatro tarjetas van en una fila de cuatro columnas', j(d.grid.items));
    check('G6', xs(m.grid.items) === 1 && ys(m.grid.items) === 4 && m.grid.items.every((i) => i.w >= 0.85 * m.grid.box.w), 'celular: las tarjetas van una debajo de otra, a todo el ancho', j(m.grid.items));
    const [bigD, smallD] = d.featured.listings;
    const [bigM, smallM] = m.featured.listings;
    check('G7', bigD && smallD && smallD.x >= bigD.x + bigD.w - 2 && Math.abs(smallD.y - bigD.y) < 10 && bigD.w > smallD.w && d.featured.items[0].w > 1.3 * d.featured.items[1].w, 'escritorio: la destacada grande a la izquierda y las tres chicas a su lado', j(d.featured.listings));
    check('G8', bigM && smallM && smallM.y >= bigM.y + bigM.h - 2 && bigM.w >= 0.85 * m.featured.box.w && smallM.w >= 0.85 * m.featured.box.w, 'celular: la destacada arriba y las chicas debajo, a todo el ancho', j(m.featured.listings));
    check('G9', xs(d.list.items) === 1 && ys(d.list.items) === 3 && d.list.thumb && d.list.text && d.list.thumb.x < d.list.text.x && d.list.thumb.w < 0.4 * d.list.items[0].w && m.list.thumb.x < m.list.text.x && m.list.thumb.w < 0.45 * m.list.items[0].w, 'la lista va una por renglón con la foto a la izquierda, en escritorio y en celular', j([d.list.thumb, d.list.text, m.list.thumb, m.list.text]));
    check('G10', xs(d.headlines.items) === 2 && xs(m.headlines.items) === 1 && d.headlines.images.length === 0, 'los titulares van en dos columnas en escritorio y en una en celular, sin fotos', j([xs(d.headlines.items), xs(m.headlines.items)]));
    const all = [...Object.values(d), ...Object.values(m)];
    check('G11', all.every((x) => x.overflow <= 1) && all.every((x) => x.images.every(Boolean)) && Object.values(m).every((x) => x.box.w <= 390), 'nada se desborda a lo ancho (tampoco en celular) y todas las fotos cargan', j(all.map((x) => [x.layout, x.overflow, x.images.filter((ok) => !ok).length])));
    check('G11b', all.every((x) => x.spill <= 1), 'y lo que lleva cada sección cabe en su caja (no se encima con la sección siguiente)', j(all.map((x) => [x.layout, x.spill])));
    const factory = ['rgb(110, 193, 228)', 'rgb(97, 206, 112)', 'rgb(122, 122, 122)'];
    const used = all.flatMap((x) => [x.titleColor, x.headingColor, x.badgeBg].filter(Boolean));
    check('G12', used.every((c) => !factory.includes(c)), 'ningún título, encabezado ni distintivo sale con los colores de fábrica del constructor', j([...new Set(used)]));
    const want = (c) => (c.hex ? rgb(c.hex) : rgb(c.value));
    check('G13', d.grid.headingColor === want(look.palette.heading) && d.grid.titleColor === want(look.cards.title_card) && d.grid.badgeBg === want(look.cards.accent) && d.list.titleColor === want(look.palette.title), `los colores son los del sitio: encabezado ${d.grid.headingColor}, títulos ${d.grid.titleColor}, distintivo ${d.grid.badgeBg}`, j({ visto: [d.grid.headingColor, d.grid.titleColor, d.grid.badgeBg, d.list.titleColor], esperado: [want(look.palette.heading), want(look.cards.title_card), want(look.cards.accent), want(look.palette.title)] }));
    if (!big) {
      check('G14', d.grid.headingColor === 'rgb(122, 75, 30)' && d.grid.titleColor === 'rgb(47, 42, 37)' && d.grid.badgeBg === 'rgb(196, 85, 26)' && /Georgia/i.test(d.grid.headingFont) && /Georgia/i.test(d.grid.titleFont), 'en el blog, los del kit del negocio (café, casi negro y naranja) y su letra', j([d.grid.headingColor, d.grid.titleColor, d.grid.badgeBg, d.grid.headingFont, d.grid.titleFont]));
    } else {
      check('G14', d.grid.headingColor === 'rgb(11, 61, 145)' && /Georgia/i.test(d.grid.headingFont) && /Georgia/i.test(d.grid.titleFont), 'en el sitio grande (kit de fábrica), el azul y la letra que usan sus páginas', j([d.grid.headingColor, d.grid.headingFont, d.grid.titleFont]));
    }
    check('G15', d.featured.titleSize > m.featured.titleSize && d.featured.titleSize >= 26, `el título de la destacada es grande en escritorio (${d.featured.titleSize}px) y más chico en celular (${m.featured.titleSize}px)`);
    note(`capturas en ${shots}/${site}-{grid,featured,list,headlines,pagina}-{escritorio,celular}.png y ${site}-portada-escritorio.png`);
  }

  /* ------------------------------------------------------------------ P: rendimiento */
  if (big) {
    start(`P · Rendimiento con ${seed.posts} entradas`);
    const runs = { tope: [], sintope: [] };
    for (let i = 0; i < 3; i++) {
      for (const label of ['tope', 'sintope']) {
        await visit(home, `&digi_perf=${token}&label=${label}${label === 'sintope' ? '&sin_tope=1' : ''}`);
        runs[label].push(JSON.parse(readFileSync(`${dir}/probe/perf-${label}.json`, 'utf8')));
      }
    }
    const median = (list) => [...list].sort((a, b) => a - b)[Math.floor(list.length / 2)];
    const sum = (r, key) => r.listados.reduce((t, l) => t + (l[key] || 0), 0);
    const withCap = runs.tope[runs.tope.length - 1];
    const without = runs.sintope[runs.sintope.length - 1];
    const ours = withCap.listados.filter((l) => l.query_id === 'digitalisimo_ia_lista');
    check('P1', ours.length === 2 && ours.every((l) => /\bLIMIT\s+\d+,\s*\d+/i.test(l.sql) && !/SQL_CALC_FOUND_ROWS/i.test(l.sql) && l.no_found_rows === true && l.posts_per_page >= 1 && l.posts_per_page <= 12 && l.post_count <= l.posts_per_page), 'cada listado de la portada pide sólo sus entradas: con LIMIT, de 1 a 12, sin contar todas las del sitio', j(ours.map((l) => [l.posts_per_page, l.post_count, l.sql.slice(0, 260)])));
    const counting = (r) => r.todas.filter((q) => /SQL_CALC_FOUND_ROWS/i.test(q.sql) && /post_type\s*=\s*'post'/i.test(q.sql)).length;
    check('P2', counting(withCap) === 0 && counting(without) >= 2, `ninguna consulta de entradas de la página cuenta las ${seed.posts} (sin la consulta acotada, ${counting(without)} lo hacen)`, j([counting(withCap), counting(without)]));
    const unbounded = withCap.todas.filter((q) => /FROM\s+\S*posts\b/i.test(q.sql) && /post_type\s*=\s*'post'/i.test(q.sql) && !/LIMIT/i.test(q.sql));
    check('P3', unbounded.length === 0, 'ninguna consulta de entradas va sin LIMIT (nunca «todas»)', j(unbounded.slice(0, 2)));
    const inSizes = withCap.todas.filter((q) => /postmeta/i.test(q.sql) && /\bIN\s*\(/i.test(q.sql)).map((q) => ((q.sql.match(/\bIN\s*\(([^)]*)\)/i) || [])[1] || '').split(',').length);
    check('P4', inSizes.length > 0 && Math.max(...inSizes) <= 24, `los metadatos se cargan sólo de lo que se pinta (la carga más grande: ${Math.max(0, ...inSizes)} entradas o imágenes a la vez)`, j(inSizes));
    const ms = { tope: median(runs.tope.map((r) => sum(r, 'ms_consulta'))), sintope: median(runs.sintope.map((r) => sum(r, 'ms_consulta'))) };
    const pageMs = { tope: median(runs.tope.map((r) => r.ms_pagina)), sintope: median(runs.sintope.map((r) => r.ms_pagina)) };
    check('P5', ms.tope <= ms.sintope, `las consultas de los listados tardan ${ms.tope.toFixed(1)} ms acotadas y ${ms.sintope.toFixed(1)} ms sin acotar (mediana de 3 visitas; SQLite de Playground)`, j(runs));
    note(`página completa: ${pageMs.tope} ms acotada y ${pageMs.sintope} ms sin acotar (mediana de 3); ${withCap.consultas} consultas frente a ${without.consultas}; memoria ${withCap.memoria_mb} MB`);
    writeFileSync(`${dir}/perf.json`, JSON.stringify({ posts: seed.posts, listados_ms: ms, pagina_ms: pageMs, consultas: { tope: withCap.consultas, sintope: without.consultas }, memoria_mb: withCap.memoria_mb, listados: withCap.listados, sin_tope: without.listados }, null, 1));

    /* ---------------------------------------------------------------- M: lo que expone el MCP del constructor */
    start('M · Qué expone hoy el MCP del constructor para un listado (notas)');
    const schemas = await step('ability', { name: 'elementor/list-widget-schemas', input: { summary: true } });
    const types = Array.isArray(schemas) ? schemas.map((x) => x.type) : (schemas.widgets || []).map((x) => x.type || x);
    note(`list-widget-schemas ofrece ${types.length} tipos; ¿el listado clásico (digitalisimo-posts)? ${types.includes('digitalisimo-posts') ? 'sí' : 'no'}; ¿el bucle atómico (e-collection-loop)? ${types.includes('e-collection-loop') ? 'sí' : 'no'}; con «loop» o «posts»: ${j(types.filter((t) => /loop|post/i.test(String(t))))}`);
    const schema = await step('ability', { name: 'elementor/get-widget-schema', input: { widget_type: 'digitalisimo-posts' } });
    note(`get-widget-schema de digitalisimo-posts: ${j(schema).slice(0, 260)}`);
    for (const [name, xml, cfg] of [
      ['digitalisimo-posts', '<digitalisimo-posts configuration-id="L"></digitalisimo-posts>', { L: { posts_post_type: 'post', classic_posts_per_page: 4 } }],
      ['e-collection-loop', '<e-collection-loop configuration-id="L"></e-collection-loop>', {}],
    ]) {
      const dry = await step('ability', { name: 'elementor/build-composition', input: { post_id: seed.variants, xml_structure: xml, element_config: cfg, dry_run: true } });
      note(`build-composition (simulado) con <${name}>: ${j(dry).slice(0, 420)}`);
    }
  }
} catch (error) {
  check('fatal', false, 'el ensayo terminó', error && error.stack ? error.stack : String(error));
}
finish(failures ? 1 : 0);
