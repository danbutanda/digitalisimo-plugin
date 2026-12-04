// Ensayo de la Red neuronal de DIGITALÍSIMO Elements contra el Playground que levantó elements-red-neuronal.sh:
//   A  carga: el motor (defer) y su hoja sólo en las páginas que lo usan, el script fuera del <head>; nada en la página
//      sin el widget;
//   B  cabecera del Theme Builder con la red de fondo: anima, el lienzo cubre la cabecera y no tapa el botón (el clic
//      llega), aria-hidden, la zona reservada deja limpio el título, sin errores de consola; capturas en escritorio
//      (varias, para ver las figuras) y en el celular;
//   C  bloque propio: 420 px en escritorio y 260 px en el celular; se pausa al salir de la pantalla y sigue al volver;
//   D  «Partículas en el fondo» de un contenedor: crea su capa detrás del contenido, el botón encima funciona;
//   E  «reducir movimiento»: imagen fija (sin animación) y con dibujo;
//   F  pestaña oculta: se pausa y el uso de CPU cae;
//   M  MCP real: get-widget-schema de e-digitalisimo-red-neuronal y build-composition de una cabecera con la red de
//      fondo, configurada; el frente la pinta y anima; el editor v4 la pinta en su lienzo.
// Escribe <dir>/result.txt, <dir>/result.json y las capturas en <dir>/capturas. Uso: node run.cjs <puerto> <host> <dir>
const http = require('node:http');
const fs = require('node:fs');
const puppeteer = require('puppeteer-core');

const [port, host, dir] = process.argv.slice(2);
const token = fs.readFileSync(`${dir}/probe/token.txt`, 'utf8').trim();
const secrets = () => JSON.parse(fs.readFileSync(`${dir}/probe/secrets.json`, 'utf8'));
const results = [];
let failures = 0;
const log = (line) => { fs.appendFileSync(`${dir}/result.txt`, `${line}\n`); console.log(line); };
const check = (id, ok, what, detail = '') => {
  results.push({ id, what, ok: !!ok, detail: ok ? '' : String(detail).slice(0, 1200) });
  if (ok) log(`ok · ${id} · ${what}`);
  else { failures++; log(`FALLA · ${id} · ${what}${detail ? ` · ${String(detail).slice(0, 1200)}` : ''}`); }
  return !!ok;
};
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
/* Un submenú que se sale del contenedor hacia abajo debe quedar encima de la sección siguiente (no debajo). */
const submenu = (tab, id) => tab.evaluate((sid) => {
  const sub = document.getElementById(sid);
  if (!sub) return { error: 'sin submenú' };
  const cont = sub.closest('.e-con:not(.e-con-inner)') || sub.closest('.e-con');
  const r = sub.getBoundingClientRect(), k = cont.getBoundingClientRect();
  const y = Math.min(r.bottom - 10, k.bottom + 120), x = r.left + r.width / 2;
  window.scrollTo(0, 0);
  const top = document.elementFromPoint(x, y);
  return { fuera: y > k.bottom, encima: !!top && !!top.closest('#' + sid), tag: top && top.tagName, cls: top && String(top.className).slice(0, 80) };
}, id);
/* La red arranca en reposo (primer gesto o 3,5 s tras el load): el ensayo hace un gesto para no esperar. */
const despertar = async (tab) => { await tab.evaluate(() => window.dispatchEvent(new Event('scroll'))); };

function request(method, path, { headers = {}, body } = {}) {
  return new Promise((resolve, reject) => {
    const data = body === undefined ? undefined : JSON.stringify(body);
    const all = { Host: host, ...headers };
    if (data !== undefined) { all['Content-Type'] = 'application/json'; all['Content-Length'] = Buffer.byteLength(data); }
    const req = http.request({ host: '127.0.0.1', port: Number(port), method, path, headers: all, timeout: 600_000 }, (res) => {
      const chunks = [];
      res.on('data', (c) => chunks.push(c));
      res.on('end', () => {
        const text = Buffer.concat(chunks).toString('utf8');
        let json = null;
        try { json = JSON.parse(text); } catch { /* no JSON */ }
        resolve({ status: res.statusCode, headers: res.headers, text, json });
      });
    });
    req.on('error', reject);
    req.on('timeout', () => req.destroy(new Error(`tiempo agotado en ${method} ${path}`)));
    if (data !== undefined) req.write(data);
    req.end();
  });
}
const probe = async (step, extra = '') => {
  const res = await request('GET', `/?digi_rn=${step}&token=${token}${extra}`);
  if (res.status !== 200 || !res.json) throw new Error(`sonda ${step}: HTTP ${res.status} ${res.text.slice(0, 400)}`);
  return res.json;
};
const pathOf = (url) => { const u = new URL(url); return u.pathname + u.search; };
const page = async (url) => (await request('GET', pathOf(url))).text;
const auth = () => `Basic ${Buffer.from(`admin:${secrets()['password:admin']}`).toString('base64')}`;

class Client {
  constructor() { this.id = 0; this.session = ''; this.names = {}; }
  post(payload) {
    const headers = { Authorization: auth(), Accept: 'application/json, text/event-stream', 'MCP-Protocol-Version': '2025-06-18' };
    if (this.session) headers['Mcp-Session-Id'] = this.session;
    return request('POST', `/?rest_route=${encodeURIComponent('/elementor/mcp')}`, { headers, body: payload });
  }
  async rpc(method, params = {}) {
    const res = await this.post({ jsonrpc: '2.0', id: ++this.id, method, params });
    if (!res.json) throw new Error(`${method}: respuesta no JSON (HTTP ${res.status}) ${res.text.slice(0, 300)}`);
    return res;
  }
  async init() {
    const res = await this.rpc('initialize', { protocolVersion: '2025-06-18', capabilities: {}, clientInfo: { name: 'digi-rn-e2e', version: '1.0.0' } });
    this.session = res.headers['mcp-session-id'] || '';
    await this.post({ jsonrpc: '2.0', method: 'notifications/initialized' });
  }
  async tools() {
    const res = await this.rpc('tools/list', {});
    const tools = res.json?.result?.tools || [];
    for (const t of tools) this.names[t.name.replace(/^elementor[-/]/, '')] = t.name;
    return tools;
  }
  async call(slug, args) {
    const res = await this.rpc('tools/call', { name: this.names[slug] || `elementor-${slug}`, arguments: args });
    const result = res.json?.result;
    const error = res.json?.error;
    const text = (result?.content || []).map((c) => c.text || '').join('\n');
    let data = result?.structuredContent;
    if (!data && text) { try { data = JSON.parse(text); } catch { data = null; } }
    return { isError: !!(result?.isError || error), text: error ? JSON.stringify(error) : text, data: data || {} };
  }
}

/* Estado de la red y medidas del lienzo en la página. */
const estado = (tab, sel = '[data-digi-red]') => tab.evaluate((s) => {
  const r = document.querySelector(s);
  if (!r) return null;
  const c = r.querySelector('canvas'), b = c.getBoundingClientRect();
  const host = r.closest('.digi-red-fondo') || r;
  const cont = r.__digiCapaDe || (host.parentElement && host.parentElement.closest('.e-con, [data-element_type="section"]'));
  const k = cont ? cont.getBoundingClientRect() : null;
  return { estado: r.getAttribute('data-digi-red-estado'), w: Math.round(b.width), h: Math.round(b.height), cw: k && Math.round(k.width), ch: k && Math.round(k.height), aria: c.getAttribute('aria-hidden'), pe: getComputedStyle(c).pointerEvents, px: c.width, z: getComputedStyle(r.closest('.digi-red-fondo') || r).zIndex };
}, sel);
/* Píxeles pintados del lienzo dentro de un rectángulo de la página (para la zona reservada). */
const pintados = (tab, sel, rect) => tab.evaluate((s, q) => {
  const c = document.querySelector(s + ' canvas'), b = c.getBoundingClientRect(), k = c.width / b.width;
  const x = Math.max(0, Math.round((q.left - b.left) * k)), y = Math.max(0, Math.round((q.top - b.top) * k));
  const w = Math.max(1, Math.round(q.width * k)), h = Math.max(1, Math.round(q.height * k));
  const d = c.getContext('2d').getImageData(x, y, w, h).data;
  let on = 0;
  for (let i = 3; i < d.length; i += 4) if (d[i] > 40) on++;
  return { on, total: w * h };
}, sel, rect);

async function cpu(tab, ms) {
  const cdp = await tab.createCDPSession();
  await cdp.send('Performance.enable');
  const read = async () => Object.fromEntries((await cdp.send('Performance.getMetrics')).metrics.map((m) => [m.name, m.value]));
  const a = await read();
  await sleep(ms);
  const b = await read();
  await cdp.detach();
  return { script: +(b.ScriptDuration - a.ScriptDuration).toFixed(4), task: +(b.TaskDuration - a.TaskDuration).toFixed(4) };
}

async function main() {
  const ping = await probe('ping');
  log(`== WordPress ${ping.wp} · PHP ${ping.php} · Elements ${ping.elements}`);
  await probe('users');
  const seed = await probe('seed');
  const { urls, ids } = seed;

  log('== A carga sólo donde se usa');
  const plain = await page(urls.plain);
  check('A1', /Página sin animación/.test(plain) && !/red-neuronal\.(js|css)/.test(plain), 'la página sin el widget no pide el motor ni la hoja', (plain.match(/red-neuronal[^"']*/g) || []).join(' '));
  const home = await page(urls.home);
  const head = home.slice(0, home.indexOf('</head>'));
  const tag = (home.match(/<script[^>]*red-neuronal\.js[^>]*>/) || [''])[0];
  check('A2', tag && !head.includes('red-neuronal.js') && /defer/.test(tag), 'la cabecera pide el motor con defer y fuera del <head>', tag);
  check('A3', /red-neuronal\.css/.test(home) && /data-digi-red\b/.test(home) && /data-figuras="ai,code,marketing,cloud"/.test(home), 'con su hoja y su marcado (figuras AI → CODE → MARKETING → CLOUD)', '');
  check('A4', !/jquery/i.test(tag) && !/red-neuronal-editor\.js/.test(home), 'sin jQuery como dependencia y sin el puente del editor en el frente', '');
  const particles = await page(urls.particles);
  check('A5', /data-digi-particulas="[0-9a-f]{8}"/.test(particles) && /red-neuronal\.js/.test(particles), '«Partículas en el fondo» pide el motor sólo en su página', '');

  const mcp = new Client();
  log('== M MCP');
  await mcp.init();
  await mcp.tools();
  const schema = await mcp.call('get-widget-schema', { widget_type: 'e-digitalisimo-red-neuronal' });
  const schemaText = JSON.stringify(schema.data || schema.text);
  check('M1', !schema.isError && ['modo', 'estilo', 'figura-1', 'zona', 'color-puntos', 'puntos-movil', 'senales'].every((p) => schemaText.includes(`"${p}"`)), 'get-widget-schema muestra el esquema de e-digitalisimo-red-neuronal', schemaText.slice(0, 800));
  fs.writeFileSync(`${dir}/capturas/esquema-mcp.json`, JSON.stringify(schema.data || schema.text, null, 1));
  const listed = await mcp.call('list-widget-schemas', {});
  check('M2', /e-digitalisimo-red-neuronal/.test(JSON.stringify(listed.data || listed.text)), 'list-widget-schemas la lista', '');
  const xml = '<e-flexbox configuration-id="Cabecera"><e-digitalisimo-red-neuronal configuration-id="Red"></e-digitalisimo-red-neuronal><e-heading configuration-id="Titulo"></e-heading><e-paragraph configuration-id="Texto"></e-paragraph></e-flexbox>';
  const built = await mcp.call('build-composition', {
    post_id: ids.mcp,
    mode: 'replace_children',
    xml_structure: xml,
    element_config: {
      Red: { modo: 'fondo', estilo: 'red', zona: 'auto', 'puntos-movil': 120, 'color-figuras': '#00FF99' },
      Titulo: { title: 'Hosting, código y marketing', tag: 'h1' },
      Texto: { paragraph: 'Cabecera armada por el MCP.' },
    },
    style: {
      Cabecera: 'min-height: 480px; background-color: #0F141A; display: flex; flex-direction: column; justify-content: center; align-items: center;',
      Titulo: 'color: #F5F8FB; font-size: 48px;',
      Texto: 'color: #F5F8FB;',
    },
  });
  check('M3', !built.isError, 'build-composition inserta y configura e-digitalisimo-red-neuronal', built.text.slice(0, 600));
  const published = await probe('publish', `&id=${ids.mcp}`);
  check('M4', /e-digitalisimo-red-neuronal/.test(published.data) && /"puntos-movil"/.test(published.data), 'el documento guarda el widget con su configuración', published.data.slice(0, 400));
  const mcpFront = await page(published.url);
  check('M5', /data-digi-red\b/.test(mcpFront) && /data-puntos-movil="120"/.test(mcpFront) && /--digi-red-figuras:#00FF99/.test(mcpFront) && /red-neuronal\.js/.test(mcpFront), 'el frente la pinta con lo configurado y su motor', (mcpFront.match(/<div class="[^"]*digi-red[^>]*>/) || [''])[0]);

  log('== Chrome');
  const profile = fs.mkdtempSync('/tmp/digi-rn-');
  const browser = await puppeteer.launch({ executablePath: process.env.CHROME_PATH || '/usr/bin/google-chrome', headless: 'new', userDataDir: profile, env: { ...process.env, TMPDIR: '/tmp' }, args: ['--no-sandbox', '--disable-gpu', '--disable-dev-shm-usage'] });
  const errors = [];
  const watch = (tab, name) => {
    tab.on('console', (m) => { if (m.type() === 'error') errors.push(`${name}: ${m.text()}`); });
    tab.on('pageerror', (e) => errors.push(`${name}: ${e.message}`));
  };
  const shot = (tab, name) => tab.screenshot({ path: `${dir}/capturas/${name}.png` });
  try {
    const tab = await browser.newPage();
    watch(tab, 'frente');
    await tab.setViewport({ width: 1440, height: 900 });
    // Reposo: se mide justo tras el load (no tras networkidle, que puede llegar después de los 3,5 s) y con el
    // tiempo transcurrido desde el load; sin ningún gesto, la animación debe empezar sola pasados 3,5 s.
    await tab.goto(`http://${host}${pathOf(urls.home)}`, { waitUntil: 'load', timeout: 180000 });
    const reposoEn = () => tab.evaluate(() => {
      const r = document.querySelector('[data-digi-red]'), nav = performance.getEntriesByType('navigation')[0];
      return { estado: r && r.getAttribute('data-digi-red-estado'), desdeLoad: Math.round(performance.now() - (nav ? nav.loadEventEnd : 0)) };
    });
    await sleep(300);
    const reposo = await reposoEn();
    const quietoPx = await pintados(tab, '[data-digi-red]', await tab.evaluate(() => { const r = document.querySelector('[data-digi-red] canvas').getBoundingClientRect(); return { left: r.left, top: r.top, width: r.width, height: r.height }; }));
    check('B0', reposo.desdeLoad < 3000 && reposo.estado === 'espera' && quietoPx.on > 50, 'en reposo tras cargar: un cuadro quieto, sin animar hasta el primer gesto o 3,5 s', JSON.stringify({ reposo, quietoPx }));
    await shot(tab, 'cabecera-reposo');
    await tab.waitForFunction(() => document.querySelector('[data-digi-red]').getAttribute('data-digi-red-estado') === 'animando', { timeout: 15000 }).catch(() => {});
    const solo = await reposoEn();
    check('B0b', solo.estado === 'animando' && solo.desdeLoad >= 3400, 'sin gestos arranca sola a los 3,5 s del load', JSON.stringify(solo));
    await despertar(tab);
    await tab.waitForFunction(() => document.querySelector('[data-digi-red]')?.getAttribute('data-digi-red-estado') === 'animando', { timeout: 30000 }).catch(() => {});
    let st = await estado(tab);
    check('B1', st && st.estado === 'animando' && st.w === st.cw && st.h === st.ch && st.h >= 500, 'la red anima y su lienzo cubre la cabecera', JSON.stringify(st));
    check('B2', st && st.aria === 'true' && st.pe === 'none' && st.z === '0' && st.px === st.w, 'lienzo decorativo, sin eventos de puntero y detrás del contenido', JSON.stringify(st));
    for (let i = 1; i <= 5; i++) { await sleep(800); await shot(tab, `cabecera-escritorio-${i}`); }
    const hit = await tab.evaluate(() => {
      const b = document.querySelector('#boton-cabecera a, #boton-cabecera .elementor-button, #boton-cabecera');
      const r = b.getBoundingClientRect();
      const top = document.elementFromPoint(r.left + r.width / 2, r.top + r.height / 2);
      const link = document.querySelector('#menu-hosting').getBoundingClientRect();
      const topLink = document.elementFromPoint(link.left + link.width / 2, link.top + link.height / 2);
      return { onButton: !!top && !!top.closest('#boton-cabecera'), onLink: !!topLink && topLink.id === 'menu-hosting', tag: top && top.tagName, cls: top && top.className };
    });
    check('B3', hit.onButton && hit.onLink, 'lo que está encima del lienzo es el botón y el enlace del menú', JSON.stringify(hit));
    const subCab = await submenu(tab, 'submenu-cabecera');
    check('B8', subCab.fuera && subCab.encima, 'el submenú que se sale de la cabecera queda encima de la sección siguiente', JSON.stringify(subCab));
    await tab.click('#boton-cabecera a, #boton-cabecera .elementor-button');
    await sleep(300);
    check('B4', (await tab.evaluate(() => location.hash)) === '#clic', 'el clic en el botón de la cabecera funciona', await tab.evaluate(() => location.href));
    const titleRect = await tab.evaluate(() => { const r = document.querySelector('h1').getBoundingClientRect(); return { left: r.left + 24, top: r.top + 8, width: Math.max(1, r.width - 48), height: Math.max(1, r.height - 16) }; });
    let zona = null;
    for (let i = 0; i < 4; i++) { await sleep(400); const z = await pintados(tab, '[data-digi-red]', titleRect); zona = zona && zona.on > z.on ? zona : z; }
    check('B5', zona && zona.on / zona.total < 0.005, 'zona reservada: nada pintado sobre el título (ni puntos ni líneas)', JSON.stringify(zona));
    await tab.setViewport({ width: 390, height: 844, isMobile: true, hasTouch: true, deviceScaleFactor: 3 });
    await tab.goto(`http://${host}${pathOf(urls.home)}`, { waitUntil: 'networkidle0', timeout: 180000 });
    await despertar(tab);
    await sleep(1500);
    st = await estado(tab);
    check('B6', st && st.estado === 'animando' && st.w === 390 && st.px === 780, 'en el celular cubre el ancho, con la densidad de píxeles topada en 2', JSON.stringify(st));
    await shot(tab, 'cabecera-celular');

    log('== C bloque');
    await tab.setViewport({ width: 1440, height: 900 });
    await tab.goto(`http://${host}${pathOf(urls.block)}`, { waitUntil: 'networkidle0', timeout: 180000 });
    await despertar(tab);
    await sleep(1500);
    st = await estado(tab);
    check('C1', st && st.h === 420 && st.estado === 'animando', 'bloque de 420 px que anima', JSON.stringify(st));
    await shot(tab, 'bloque-escritorio');
    await tab.evaluate(() => window.scrollTo(0, 2600));
    await sleep(800);
    st = await estado(tab);
    check('C2', st && st.estado === 'pausado', 'fuera de la pantalla se pausa', JSON.stringify(st));
    await tab.evaluate(() => window.scrollTo(0, 0));
    await sleep(800);
    check('C3', (await estado(tab)).estado === 'animando', 'y sigue al volver', '');
    await tab.setViewport({ width: 390, height: 844, isMobile: true, hasTouch: true, deviceScaleFactor: 2 });
    await tab.goto(`http://${host}${pathOf(urls.block)}`, { waitUntil: 'networkidle0', timeout: 180000 });
    await despertar(tab);
    await sleep(1200);
    st = await estado(tab);
    check('C4', st && st.h === 260, 'en el celular, 260 px', JSON.stringify(st));
    await shot(tab, 'bloque-celular');

    log('== D partículas en el fondo');
    await tab.setViewport({ width: 1440, height: 900 });
    await tab.goto(`http://${host}${pathOf(urls.particles)}`, { waitUntil: 'networkidle0', timeout: 180000 });
    await despertar(tab);
    await sleep(1500);
    const capa = await tab.evaluate(() => {
      const c = document.querySelector('[data-digi-particulas] > .digi-red--capa');
      return c ? { estado: c.getAttribute('data-digi-red-estado'), estilo: c.dataset.estilo, first: c.parentElement.firstElementChild === c, aria: c.getAttribute('aria-hidden'), z: getComputedStyle(c).zIndex } : null;
    });
    check('D1', capa && capa.estado === 'animando' && capa.estilo === 'particulas' && capa.first && capa.aria === 'true' && capa.z === '0', 'la capa de partículas anima detrás del contenido', JSON.stringify(capa));
    await shot(tab, 'particulas-escritorio');
    const subPar = await submenu(tab, 'submenu-particulas');
    check('D3', subPar.fuera && subPar.encima, 'con partículas en el fondo, el submenú que se sale queda encima de la sección siguiente', JSON.stringify(subPar));
    await tab.click('#boton-particulas a, #boton-particulas .elementor-button');
    await sleep(300);
    check('D2', (await tab.evaluate(() => location.hash)) === '#planes', 'el botón encima de las partículas funciona', '');
    await tab.setViewport({ width: 390, height: 844, isMobile: true, hasTouch: true, deviceScaleFactor: 2 });
    await tab.goto(`http://${host}${pathOf(urls.particles)}`, { waitUntil: 'networkidle0', timeout: 180000 });
    await despertar(tab);
    await sleep(1200);
    await shot(tab, 'particulas-celular');

    log('== F pestaña oculta');
    await tab.setViewport({ width: 1440, height: 900 });
    await tab.goto(`http://${host}${pathOf(urls.home)}`, { waitUntil: 'networkidle0', timeout: 180000 });
    await despertar(tab);
    await sleep(1500);
    const visible = await cpu(tab, 3000);
    const other = await browser.newPage();
    await other.bringToFront();
    await sleep(500);
    let how = 'otra pestaña al frente';
    if ((await tab.evaluate(() => document.visibilityState)) !== 'hidden') {
      how = 'visibilityState simulado';
      await tab.evaluate(() => { Object.defineProperty(document, 'hidden', { configurable: true, get: () => true }); Object.defineProperty(document, 'visibilityState', { configurable: true, get: () => 'hidden' }); document.dispatchEvent(new Event('visibilitychange')); });
    }
    await sleep(300);
    const oculto = await cpu(tab, 3000);
    const stHidden = await estado(tab);
    check('F1', stHidden && stHidden.estado === 'pausado', `con la pestaña oculta se pausa (${how})`, JSON.stringify(stHidden));
    check('F2', oculto.script <= Math.max(0.02, visible.script * 0.1), `el tiempo de script cae: visible ${visible.script} s, oculta ${oculto.script} s en 3 s (${how})`, JSON.stringify({ visible, oculto }));
    log(`   CPU en 3 s · visible: script ${visible.script} s, tareas ${visible.task} s · oculta: script ${oculto.script} s, tareas ${oculto.task} s`);
    await other.close();

    log('== E reducir movimiento');
    const still = await browser.newPage();
    watch(still, 'quieta');
    await still.emulateMediaFeatures([{ name: 'prefers-reduced-motion', value: 'reduce' }]);
    await still.setViewport({ width: 1440, height: 900 });
    await still.goto(`http://${host}${pathOf(urls.home)}`, { waitUntil: 'networkidle0', timeout: 180000 });
    await sleep(1200);
    const a = await still.evaluate(() => document.querySelector('[data-digi-red] canvas').toDataURL());
    await sleep(1500);
    const b = await still.evaluate(() => document.querySelector('[data-digi-red] canvas').toDataURL());
    const stStill = await estado(still);
    const painted = await pintados(still, '[data-digi-red]', await still.evaluate(() => { const r = document.querySelector('[data-digi-red] canvas').getBoundingClientRect(); return { left: r.left, top: r.top, width: r.width, height: r.height }; }));
    check('E1', stStill.estado === 'estatico' && a === b && painted.on > 50, 'imagen fija: dibujada y sin cambiar', JSON.stringify({ estado: stStill.estado, igual: a === b, painted }));
    await still.screenshot({ path: `${dir}/capturas/cabecera-reducir-movimiento.png` });
    const stillCpu = await cpu(still, 2000);
    check('E2', stillCpu.script < 0.05, 'sin animación no gasta CPU', JSON.stringify(stillCpu));
    await still.close();

    log('== M frente y editor');
    await tab.goto(`http://${host}${pathOf(published.url)}`, { waitUntil: 'networkidle0', timeout: 180000 });
    await despertar(tab);
    await sleep(1500);
    st = await estado(tab);
    check('M6', st && st.estado === 'animando' && st.w === st.cw && st.h === st.ch && st.h >= 470, 'la cabecera del MCP: la red de fondo cubre el contenedor y anima', JSON.stringify(st));
    await shot(tab, 'mcp-escritorio');
    await tab.setViewport({ width: 390, height: 844, isMobile: true, hasTouch: true, deviceScaleFactor: 2 });
    await tab.goto(`http://${host}${pathOf(published.url)}`, { waitUntil: 'networkidle0', timeout: 180000 });
    await despertar(tab);
    await sleep(1200);
    await shot(tab, 'mcp-celular');
    check('B7', errors.length === 0, 'sin errores de consola en el frente', errors.join(' | '));

    const ed = await browser.newPage();
    await ed.setViewport({ width: 1440, height: 900 });
    await ed.goto(`http://${host}/wp-login.php`, { waitUntil: 'networkidle0', timeout: 180000 });
    await ed.type('#user_login', 'admin');
    await ed.type('#user_pass', 'password');
    await Promise.all([ed.waitForNavigation({ waitUntil: 'networkidle0', timeout: 180000 }), ed.click('#wp-submit')]);
    const edErrors = [];
    ed.on('pageerror', (e) => edErrors.push(e.message));
    let canvas = null;
    const t0 = Date.now();
    try {
      // El editor pide cientos de archivos a un Playground de un solo proceso: se espera sólo la respuesta del documento
      // y luego, con paciencia, el lienzo; si no llega, la falla dice cuánto esperó y en qué estado quedó.
      const url = `http://${host}/wp-admin/post.php?post=${ids.mcp}&action=elementor`;
      await ed.evaluate((u) => { location.href = u; }, url);
      let found = false;
      while (!found && Date.now() - t0 < 600000) {
        await sleep(3000);
        found = await ed.evaluate(() => { const f = document.querySelector('#elementor-preview-iframe'); const d = f && f.contentDocument; return !!(d && d.querySelector('[data-digi-red] canvas')); }).catch(() => false);
      }
      if (!found) throw new Error('el lienzo del editor no apareció en 600 s');
      await sleep(2500);
      canvas = await ed.evaluate(() => { const d = document.querySelector('#elementor-preview-iframe').contentDocument; const r = d.querySelector('[data-digi-red]'); return { estado: r.getAttribute('data-digi-red-estado'), movil: r.getAttribute('data-puntos-movil'), w: r.querySelector('canvas').width }; });
    } catch (e) { canvas = { error: String(e.message || e), segundos: Math.round((Date.now() - t0) / 1000), lista: await ed.evaluate(() => ({ listo: document.readyState, marco: !!document.querySelector('#elementor-preview-iframe'), titulo: document.title })).catch(() => '?'), url: ed.url() }; }
    log(`   editor v4: ${Math.round((Date.now() - t0) / 1000)} s hasta el lienzo`);
    check('M7', canvas && canvas.movil === '120' && canvas.w > 0 && ['animando', 'pausado'].includes(canvas.estado), 'el editor v4 pinta la red atómica en su lienzo con su plantilla y la arranca', JSON.stringify(canvas));
    await ed.screenshot({ path: `${dir}/capturas/editor-v4.png` });
    check('M8', !edErrors.some((m) => /digi|red-neuronal|reading 'digi/i.test(m)), 'sin errores propios en el editor', edErrors.join(' | '));
  } finally {
    await browser.close();
    fs.rmSync(profile, { recursive: true, force: true });
  }
}

main()
  .catch((e) => { failures++; log(`FALLA · ensayo · ${e.stack || e}`); })
  .finally(() => {
    fs.writeFileSync(`${dir}/result.json`, JSON.stringify({ checks: results.length, failures, failed: results.filter((r) => !r.ok).map((r) => r.id), results }, null, 1));
    log(`== ${results.length} comprobaciones, ${failures} fallas`);
    process.exit(failures ? 1 : 0);
  });
