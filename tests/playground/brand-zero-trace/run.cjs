// Auditoría de cero rastro en Playground (brand-zero-trace.sh): cuenta las apariciones de «elementor» (sin distinguir
// mayúsculas) por capa en un sitio real con DIGITALÍSIMO Elements y escribe <dir>/result.json con `capas` (para
// tests/brand-zero-trace.mjs --sitio) y `checks`.
//   front_html       HTML de la portada y de digi-zt (sin la URL de la imagen de prueba `elementor-banner.png`, que es
//                    un medio del cliente y nunca se toca)
//   front_assets     CSS y JS que pide el navegador en esas páginas (también los trozos que se cargan al abrir el
//                    lightbox)
//   escritorio_url   barra de direcciones y enlaces del escritorio (Escritorio, Rendimiento, Plantillas, Ajustes del
//                    constructor) · escritorio_texto: texto visible · escritorio_html: HTML completo (herramientas de
//                    desarrollo)
//   editor_url / editor_texto / editor_html   lo mismo en el editor de digi-zt
//   mcp              initialize, tools/list, resources/list y una lectura por /wp-json/digitalisimo/mcp
//   wp_json          el índice /wp-json/
//   urls_directas    archivos del paquete pedidos por URL directa (readme, idioma, hojas del motor)
// Checks: el lightbox abre con el HTML y el JS transformados; los trozos del webpack se piden al espejo; la imagen de
// prueba conserva su URL; sin errores de consola en el front. Fase 3: captura de página entera y del DOM calculado de la
// portada, digi-zt y digi-zt-pesada (visual-<página>.png/.json, para compare.cjs entre corridas), ninguna petición al
// proveedor ni a la dirección neutra en el front (V1) ni en el escritorio y el editor (V2), tiempos de respuesta y costo
// de la capa del front con la marca encendida (bench.log de probe.php).
// Uso: node run.cjs <puerto> <host> <dir>   (PUPPETEER_PATH con puppeteer-core, CHROME con el binario)
const fs = require('fs');
const http = require('http');
const path = require('path');
const [port, host, dir] = process.argv.slice(2);
const puppeteer = require(path.join(process.env.PUPPETEER_PATH || '', 'puppeteer-core'));
const setup = JSON.parse(fs.readFileSync(`${dir}/setup.json`, 'utf8'));
const secret = () => JSON.parse(fs.readFileSync(`${dir}/secrets.json`, 'utf8')).password;
const base = `http://${host}`;
const count = (t) => (String(t || '').match(/elementor/gi) || []).length;
const capas = {};
const checks = [];
const add = (layer, n, ejemplo) => { capas[layer] = capas[layer] || { n: 0, ejemplos: [] }; capas[layer].n += n; if (n && ejemplo && capas[layer].ejemplos.length < 15) capas[layer].ejemplos.push(ejemplo); };
const check = (id, ok, what, detail = '') => { checks.push({ id, ok: !!ok, what, detail: ok ? '' : String(detail).slice(0, 800) }); console.log(`${ok ? 'ok' : 'FALLA'} · ${id} · ${what}${ok ? '' : ' · ' + String(detail).slice(0, 400)}`); };
const snippets = (t, n = 3) => (String(t).match(/.{0,40}elementor.{0,30}/gi) || []).slice(0, n).join(' | ');
const media = (t) => String(t).split(setup.image).join('').replace(/elementor-banner(-\d+x\d+)?\.png/g, '');
// TODOS=1 (setup.todos): los nombres de referencia que no son «elementor» (tests/brand-zero-trace.json), en capas todos_*.
const todos = setup.todos && Object.keys(setup.todos).length > 0;
const others = JSON.parse(fs.readFileSync(`${dir}/terminos.json`, 'utf8')).terminos.filter((t) => t.id !== 'elementor').map((t) => new RegExp(t.re, 'gi'));
const countOthers = (t) => others.reduce((n, re) => n + (String(t || '').match(re) || []).length, 0);
const snippetsOthers = (t) => others.flatMap((re) => String(t || '').match(new RegExp(`.{0,40}(?:${re.source}).{0,30}`, 'gi')) || []).slice(0, 3).join(' | ');

function request(method, p, { headers = {}, body } = {}) {
  return new Promise((resolve, reject) => {
    const data = body === undefined ? undefined : JSON.stringify(body);
    const all = { Host: host, ...headers };
    if (data !== undefined) { all['Content-Type'] = 'application/json'; all['Content-Length'] = Buffer.byteLength(data); }
    const req = http.request({ host: '127.0.0.1', port: Number(port), method, path: p, headers: all, timeout: 300000 }, (res) => {
      const chunks = [];
      res.on('data', (c) => chunks.push(c));
      res.on('end', () => { const text = Buffer.concat(chunks).toString('utf8'); let json = null; try { json = JSON.parse(text); } catch {} resolve({ status: res.statusCode, headers: res.headers, text, json }); });
    });
    req.on('error', reject);
    if (data !== undefined) req.write(data);
    req.end();
  });
}

async function mcp() {
  const auth = `Basic ${Buffer.from(`admin:${secret()}`).toString('base64')}`;
  let session = '';
  let id = 0;
  let route = '';
  const post = async (payload) => {
    const headers = { Authorization: auth, Accept: 'application/json, text/event-stream', 'MCP-Protocol-Version': '2025-06-18' };
    if (session) headers['Mcp-Session-Id'] = session;
    return request('POST', `/?rest_route=${encodeURIComponent(route)}`, { headers, body: payload });
  };
  const hello = { jsonrpc: '2.0', id: ++id, method: 'initialize', params: { protocolVersion: '2025-06-18', capabilities: {}, clientInfo: { name: 'digi-zt', version: '1' } } };
  route = '/digitalisimo/mcp';
  let init = await post(hello);
  // Sin el MCP con nombre propio (el «antes»), la capa se mide en la ruta vieja.
  if (init.status === 404) { route = '/elementor/mcp'; init = await post(hello); console.log('MCP: sin ruta nueva, se mide /elementor/mcp'); }
  check('M1', init.status === 200 && init.json?.result && route === '/digitalisimo/mcp', 'el MCP con nombre propio responde en /wp-json/digitalisimo/mcp', `${route} ${init.status} ${init.text.slice(0, 300)}`);
  session = init.headers['mcp-session-id'] || '';
  await post({ jsonrpc: '2.0', method: 'notifications/initialized' });
  add('mcp', count(init.text), 'initialize: ' + snippets(init.text));
  const tools = await post({ jsonrpc: '2.0', id: ++id, method: 'tools/list', params: {} });
  add('mcp', count(tools.text), 'tools/list: ' + snippets(tools.text));
  const names = (tools.json?.result?.tools || []).map((t) => t.name);
  check('M2', names.length > 10 && names.every((n) => !/elementor/i.test(n)), `tools/list con ${names.length} herramientas y ningún nombre elementor`, names.filter((n) => /elementor/i.test(n)).join(','));
  const res = await post({ jsonrpc: '2.0', id: ++id, method: 'resources/list', params: {} });
  add('mcp', count(res.text), 'resources/list: ' + snippets(res.text));
  const uri = (res.json?.result?.resources || []).map((r) => r.uri).find((u) => /best-practices/.test(u)) || (res.json?.result?.resources || [])[0]?.uri;
  if (uri) { const r = await post({ jsonrpc: '2.0', id: ++id, method: 'resources/read', params: { uri } }); add('mcp', count(r.text), `resources/read ${uri}: ` + snippets(r.text)); }
  const list = names.find((n) => n === 'digitalisimo-list-posts' || n === 'elementor-list-posts');
  if (list) { const r = await post({ jsonrpc: '2.0', id: ++id, method: 'tools/call', params: { name: list, arguments: {} } }); add('mcp', count(media(r.text).replace(/guía de Elementor/g, '')), 'tools/call list-posts: ' + snippets(r.text)); }
  const old = await request('POST', `/?rest_route=${encodeURIComponent('/elementor/mcp')}`, { headers: { Authorization: auth, Accept: 'application/json, text/event-stream', 'MCP-Protocol-Version': '2025-06-18' }, body: { jsonrpc: '2.0', id: 1, method: 'initialize', params: { protocolVersion: '2025-06-18', capabilities: {}, clientInfo: { name: 'digi-zt', version: '1' } } } });
  // La nota con la ruta nueva sólo sale con la marca en vigor (con la marca apagada, quien usa la ruta vieja no ve cambios).
  const marcaOn = (JSON.parse(fs.readFileSync(`${dir}/options.json`, 'utf8')).marca || 'on') === 'on';
  check('M3', old.status === 200 && (!marcaOn || /digitalisimo\\?\/mcp/.test(old.text)), `la ruta vieja sigue (alias)${marcaOn ? ' y avisa la nueva' : ''}`, `${old.status} ${old.text.slice(0, 200)}`);
}

(async () => {
  // API: índice y MCP.
  const index = await request('GET', '/?rest_route=%2F');
  add('wp_json', count(index.text), snippets(index.text));
  if (todos) add('todos_wp_json', countOthers(index.text), snippetsOthers(index.text));
  await mcp();
  // URL directas a archivos del paquete.
  const core = path.basename(String(setup.core || 'elementor/').replace(/\/$/, ''));
  for (const f of [`${core}/readme.txt`, `${core}/languages/elementor-es_MX.l10n.php`, `${core}/assets/css/frontend.min.css`, `${core}/assets/js/frontend.min.js`, 'assets/js/elements-handlers.min.js', 'readme.txt', 'marca/reglas.json']) {
    const r = await request('GET', `/wp-content/plugins/digitalisimo-elements/${f}`);
    const n = r.status === 200 ? count(r.text) + count(f) : 0;
    add('urls_directas', n, `${f} (${r.status}, ${n})`);
  }

  // Chrome con un perfil en /tmp: con el TMPDIR largo de pc-run.sh su socket no cabe («Socket path too long»).
  const profile = fs.mkdtempSync('/tmp/dzt-');
  const browser = await puppeteer.launch({ executablePath: process.env.CHROME || '/usr/bin/google-chrome', headless: 'new', userDataDir: profile, env: { ...process.env, TMPDIR: '/tmp' }, args: ['--no-sandbox', '--lang=es-MX'] });
  const page = await browser.newPage();
  const errors = [];
  page.on('pageerror', (e) => errors.push(e.message));
  page.on('console', (m) => { if (m.type() === 'error') errors.push(m.text() + (m.location() && m.location().url ? ` (${m.location().url})` : '')); });
  const assets = new Map();
  page.on('response', async (res) => {
    const u = res.url();
    if (res.status() >= 400) errors.push(`HTTP ${res.status()} ${u.replace(base, '')}`);
    if (/\.(css|js)(\?|$)/.test(u) && u.startsWith(base)) { try { assets.set(u, await res.text()); } catch {} }
  });
  // Front: visitante sin sesión.
  for (const p of ['/', `/?page_id=${setup.page}`]) {
    const r = await page.goto(base + p, { waitUntil: 'networkidle0', timeout: 180000 });
    const html = await r.text();
    add('front_html', count(media(html).replace(/guía de Elementor/g, '')), `${p}: ` + snippets(media(html).replace(/guía de Elementor/g, '')));
    if (todos) add('todos_front', countOthers(html), `${p}: ` + snippetsOthers(html));
    check('F0', html.includes(setup.image), `la imagen de prueba conserva su URL en ${p}`);
  }
  // Lightbox: abre con el HTML y el JS transformados, y su trozo sale del espejo (si hay espejo).
  const link = await page.$('a[data-dg-open-lightbox], a[data-elementor-open-lightbox]');
  if (link) {
    // Desde la página: el carrusel deja el enlace fuera de la vista y Puppeteer no lo considera clicable.
    await page.evaluate(() => { const a = document.querySelector('a[data-dg-open-lightbox], a[data-elementor-open-lightbox]'); if (a) a.click(); });
    await new Promise((r) => setTimeout(r, 3000));
    const open = await page.evaluate(() => !!document.querySelector('.dialog-lightbox-widget:not([style*="display: none"]), [id^="dg-lightbox"], [id^="elementor-lightbox"]'));
    check('F1', open, 'el lightbox del carrusel abre', errors.join(' | '));
  } else check('F1', false, 'no se encontró el enlace del lightbox');
  const chunk = [...assets.keys()].find((u) => /js\/chunks\/lightbox/.test(u));
  check('F2', !!chunk, `el trozo del lightbox se cargó: ${chunk || 'ninguno'}`);
  for (const [u, t] of assets) add('front_assets', count(t) + count(u.replace(base, '')), `${u.replace(base, '')} (${count(t)})`);
  if (todos) for (const [u, t] of assets) add('todos_assets', countOthers(t) + countOthers(u.replace(base, '')), `${u.replace(base, '')} (${countOthers(t)}): ${snippetsOthers(t)}`);
  check('F3', errors.length === 0, 'sin errores de consola en el front', errors.join(' | '));

  // Fase 3: el front tal como se ve (captura de página entera) y como queda calculado (por elemento: caja y estilos
  // calculados, con los nombres de clase normalizados) para compararlo entre corridas con compare.cjs; sin peticiones
  // fuera del sitio (se cortan y se anotan: ninguna al proveedor ni a la dirección neutra). Tiempos de respuesta y costo
  // de la capa (probe.php, ?digi_zt_bench).
  const outside = new Set();
  const vis = await browser.newPage();
  await vis.setViewport({ width: 1280, height: 900 });
  await vis.setRequestInterception(true);
  vis.on('request', (req) => {
    const u = req.url();
    if (/^https?:/i.test(u) && !u.startsWith(base)) { outside.add(u.split('?')[0].slice(0, 140)); req.abort().catch(() => {}); } else req.continue().catch(() => {});
  });
  const visualPages = [['portada', '/'], ['zt', `/?page_id=${setup.page}`]];
  if (setup.heavy) visualPages.push(['pesada', `/?page_id=${setup.heavy}`]);
  for (const [slug, p] of visualPages) {
    try {
      await vis.goto(base + p, { waitUntil: 'networkidle0', timeout: 180000 });
      await vis.evaluate(async () => { for (let y = 0; y < document.body.scrollHeight; y += 600) { window.scrollTo(0, y); await new Promise((r) => setTimeout(r, 150)); } window.scrollTo(0, 0); });
      await new Promise((r) => setTimeout(r, 2500));
      const digest = await vis.evaluate(() => {
        const props = ['display', 'position', 'float', 'color', 'background-color', 'background-image', 'font-family', 'font-size', 'font-weight', 'font-style', 'line-height', 'letter-spacing', 'text-align', 'text-transform', 'margin-top', 'margin-right', 'margin-bottom', 'margin-left', 'padding-top', 'padding-right', 'padding-bottom', 'padding-left', 'border-top-width', 'border-top-style', 'border-top-color', 'border-bottom-width', 'border-radius', 'opacity', 'visibility', 'z-index', 'transform', 'flex-direction', 'flex-wrap', 'justify-content', 'align-items', 'gap', 'box-shadow', 'overflow'];
        const norm = (t) => String(t || '').replace(/elementor|dg(?=[-_ ]|$)|digitalisimo/gi, 'X');
        const out = [];
        for (const el of document.body.querySelectorAll('*')) {
          if (/^(SCRIPT|STYLE|LINK|NOSCRIPT|TEMPLATE|META)$/.test(el.tagName) || el.closest('#wpadminbar')) continue;
          const cs = getComputedStyle(el);
          const r = el.getBoundingClientRect();
          const st = {};
          for (const k of props) { let v = cs.getPropertyValue(k); if (k === 'background-image') v = v.replace(/url\(([^)]*)\)/g, (m, u) => `url(${norm(u.replace(/["']/g, '').split('/').pop())})`); st[k] = v; }
          const before = getComputedStyle(el, '::before');
          if (before.content && before.content !== 'none') st['::before'] = `${before.content} ${before.fontFamily} ${before.fontSize} ${before.color}`;
          out.push({ t: el.tagName.toLowerCase(), c: norm(el.getAttribute('class')).slice(0, 140), r: [Math.round(r.x), Math.round(r.y + window.scrollY), Math.round(r.width), Math.round(r.height)], s: st });
        }
        return out;
      });
      fs.writeFileSync(`${dir}/visual-${slug}.json`, JSON.stringify(digest));
      fs.writeFileSync(`${dir}/visual-${slug}.html`, await vis.content());
      await vis.screenshot({ path: `${dir}/visual-${slug}.png`, fullPage: true });
      check(`V0-${slug}`, digest.length > 10, `captura visual de ${p} (${digest.length} elementos)`);
    } catch (e) { check(`V0-${slug}`, false, `captura visual de ${p}`, e.message); }
  }
  await vis.close();
  fs.writeFileSync(`${dir}/visual-fuera.json`, JSON.stringify([...outside], null, 1));
  check('V1', ![...outside].some((u) => /elementor|off\.invalid/i.test(u)), `el front no pide nada al proveedor ni a la dirección neutra (${outside.size} peticiones fuera del sitio cortadas)`, [...outside].join(' '));
  const tiempos = {};
  for (const [slug, p] of visualPages) {
    const t = [];
    for (let i = 0; i < 7; i++) { const s0 = Date.now(); await request('GET', p); t.push(Date.now() - s0); }
    t.sort((a, b) => a - b);
    tiempos[slug] = { mediana_ms: t[3], min_ms: t[0], max_ms: t[6] };
  }
  console.log(`Tiempos de respuesta (7 peticiones, Playground): ${JSON.stringify(tiempos)}`);
  for (const [, p] of visualPages) await request('GET', `${p}${p.includes('?') ? '&' : '?'}digi_zt_bench=15`);

  // Escritorio y editor, con sesión. Cualquier petición al proveedor o a la dirección neutra queda anotada (V2).
  const vendorReqs = new Set();
  page.on('request', (req) => { const u = req.url(); if (/^https?:\/\/([^/]*\.)?(elementor\.(com|cloud|red|io|net)|off\.invalid)(\/|$|:)/i.test(u)) vendorReqs.add(u.split('?')[0].slice(0, 140)); });
  await page.goto(`${base}/wp-login.php`, { waitUntil: 'networkidle0' });
  await page.type('#user_login', 'admin');
  await page.type('#user_pass', 'password');
  await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle0', timeout: 180000 }), page.click('#wp-submit')]);
  const screens = [
    ['escritorio', '/wp-admin/'],
    ['escritorio', '/wp-admin/admin.php?page=digitalisimo-elements-front'],
    ['escritorio', '/wp-admin/edit.php?post_type=elementor_library&tabs_group=library'],
    ['escritorio', '/wp-admin/admin.php?page=elementor-settings'],
    ['editor', `/wp-admin/post.php?post=${setup.page}&action=elementor`],
  ];
  // TODOS=1: cada pantalla del menú «Digitalisimo» (hasta 30), su texto visible, su HTML y la barra de direcciones.
  if (todos) {
    await page.goto(`${base}/wp-admin/`, { waitUntil: 'networkidle0', timeout: 180000 });
    const own = await page.evaluate(() => [...new Set([...document.querySelectorAll('#adminmenu a[href*="page=digitalisimo"]')].map((a) => a.getAttribute('href')))].slice(0, 30));
    for (const href of own) try {
      await page.goto(new URL(href, `${base}/wp-admin/`).href, { waitUntil: 'networkidle0', timeout: 180000 });
      const text = await page.evaluate(() => document.body ? document.body.innerText : '');
      add('todos_escritorio_texto', countOthers(text), `${href}: ${snippetsOthers(text)}`);
      add('todos_escritorio_url', countOthers(page.url()), `${href} → ${page.url()}`);
    } catch (e) { check(`T-${href}`, false, `la pantalla ${href} se recorrió`, e.message); }
  }
  for (const [layer, p] of screens) try {
    const r = await page.goto(base + p, { waitUntil: layer === 'editor' ? 'networkidle2' : 'networkidle0', timeout: 240000 }).catch((e) => null);
    if (layer === 'editor') await new Promise((res) => setTimeout(res, 8000));
    const url = page.url();
    const hrefs = await page.evaluate(() => [...document.querySelectorAll('a[href]')].map((a) => a.getAttribute('href')).filter((h) => /elementor/i.test(h)));
    const text = await page.evaluate(() => document.body ? document.body.innerText : '');
    const html = await page.content();
    // Copia del HTML para desglosar lo que queda (herramientas de desarrollo).
    fs.writeFileSync(`${dir}/html-${layer}-${screens.findIndex((x) => x[1] === p)}.html`, html);
    add(`${layer}_url`, count(url) + hrefs.length, `${p} → ${url}${hrefs.length ? ' · ' + hrefs.slice(0, 3).join(' ') : ''}`);
    add(`${layer}_texto`, count(media(text).replace(/guía de Elementor/g, '')), `${p}: ` + snippets(text));
    add(`${layer}_html`, count(html), `${p} (${count(html)}): ${snippets(html, 6)}`);
  } catch (e) { check(`P-${p}`, false, `la pantalla ${p} se recorrió`, e.message); }
  // Editor: abrir, editar, guardar y publicar. Con la marca encendida y el paquete transformado (PAQUETE=1) es la
  // validación de la D-12; en las otras variantes, la línea de base. El contenido del cliente («guía de Elementor») tiene
  // que quedar igual en la base de datos y la plantilla de página (`elementor_canvas`) también.
  const auth = `Basic ${Buffer.from(`admin:${secret()}`).toString('base64')}`;
  const meta = async (id) => (await request('GET', `/?rest_route=${encodeURIComponent(`/digi-zt/v1/meta/${id}`)}`, { headers: { Authorization: auth } })).json || {};
  async function editor(id, cmd, text, tag) {
    const errs = [];
    const onErr = (e) => errs.push(String(e.message || e));
    const onCon = async (m) => {
      if (m.type() !== 'error' || /favicon|Failed to load resource: the server responded with a status of 404/.test(m.text())) return;
      // Los errores que el editor registra como objetos: su mensaje y el comienzo de su pila.
      const parts = await Promise.all(m.args().map((a) => a.evaluate((x) => (x && x.message ? `${x.message} @ ${String(x.stack || '').split('\n').slice(0, 3).join(' < ')}` : typeof x === 'object' ? JSON.stringify(x).slice(0, 300) : String(x))).catch(() => ''))).catch(() => []);
      errs.push(parts.filter(Boolean).join(' ') || m.text());
    };
    page.on('pageerror', onErr);
    page.on('console', onCon);
    const failed = [];
    const onResp = async (r) => {
      if (r.status() < 400 || !r.url().startsWith(base) || /favicon/.test(r.url())) return;
      const req = r.request();
      const body = await r.text().catch(() => '');
      failed.push(`${r.status()} ${req.method()} ${r.url().replace(base, '')} ${String(req.postData() || '').replace(/actions=[^&]*/, 'actions=…')} → ${body.slice(0, 300)}`);
    };
    page.on('response', onResp);
    await page.goto(`${base}/wp-admin/post.php?post=${id}&action=elementor`, { waitUntil: 'networkidle2', timeout: 240000 }).catch(() => null);
    const ready = await page.waitForFunction(() => { const E = window.digitalisimo || window.elementor; try { return !!(E && window.$e && E.documents && E.documents.getCurrent() && E.getContainer && E.getPreviewView && E.getPreviewView()); } catch (e) { return false; } }, { timeout: 180000 }).then(() => true).catch(() => false);
    if (!ready) {
      // Diagnóstico: en qué se quedó el editor.
      const state = await page.evaluate(() => {
        const E = window.digitalisimo || window.elementor;
        const frame = document.querySelector('iframe#dg-preview-iframe, iframe#elementor-preview-iframe, iframe');
        let inner = '';
        try { inner = frame && frame.contentDocument ? (frame.contentDocument.body ? frame.contentDocument.body.className : '') + ' · frontend:' + typeof frame.contentWindow.digitalisimoFrontend + '/' + typeof frame.contentWindow.elementorFrontend : ''; } catch (e) { inner = String(e); }
        return { url: location.href, E: typeof E, e: typeof window.$e, loaded: E ? !!E.loaded : null, cfg: typeof (window.DigitalisimoConfig || window.ElementorConfig), frame: frame ? frame.getAttribute('src') : '', inner, loading: !!document.querySelector('#dg-loading, #elementor-loading'), body: document.body ? document.body.className : '' };
      }).catch((e) => ({ error: String(e) }));
      fs.writeFileSync(`${dir}/editor-${tag}.html`, await page.content().catch(() => ''));
      await page.screenshot({ path: `${dir}/editor-${tag}.png` }).catch(() => {});
      errs.unshift('estado: ' + JSON.stringify(state));
      fs.writeFileSync(`${dir}/editor-${tag}.json`, JSON.stringify({ state, errs, failed }, null, 1));
      console.log(`DIAGNÓSTICO ${tag}: ${JSON.stringify({ state, errs: errs.slice(1, 12), failed: failed.slice(0, 12) })}`);
    }
    check(`E1-${tag}`, ready, `el editor abre (${tag})`, errs.concat(failed).join(' | '));
    let saved = 'sin abrir';
    if (ready) {
      saved = await page.evaluate(async (cmd, text) => {
        const E = window.digitalisimo || window.elementor;
        const c = E.getContainer('b0000a2');
        if (!c) return 'no se encontró el botón en el documento';
        window.$e.run('document/elements/settings', { container: c, settings: { text } });
        try { await window.$e.run(cmd); } catch (e) { return 'guardar: ' + (e && e.message ? e.message : String(e)); }
        return 'ok';
      }, cmd, text).catch((e) => String(e));
      await new Promise((r) => setTimeout(r, 3000));
    }
    if (saved !== 'ok') {
      const nonce = await page.evaluate(async () => {
        const C = window.digitalisimoCommon || window.elementorCommon;
        const n = C && C.ajax ? C.ajax.getSettings('nonce') : null;
        const cfg = (window.digitalisimoCommonConfig || window.elementorCommonConfig || {}).ajax || null;
        const body = new URLSearchParams({ action: 'digi_zt_nonce', n: n || '' });
        const r = await fetch(cfg && cfg.url ? cfg.url : '/wp-admin/admin-ajax.php', { method: 'POST', body, credentials: 'same-origin' }).then((x) => x.text()).catch((e) => String(e));
        return { n, cfg, servidor: r };
      }).catch((e) => String(e));
      console.log(`DIAGNÓSTICO guardar ${tag}: ${JSON.stringify({ saved, nonce, failed: failed.slice(0, 3).map((f) => f.slice(0, 120) + ' … ' + (f.match(/_nonce=[^&\s]*/) || [''])[0]), errs: errs.slice(0, 3) })}`);
    }
    check(`E2-${tag}`, saved === 'ok', `editar y guardar con ${cmd} (${tag})`, saved + ' · ' + failed.concat(errs).join(' | '));
    const m = await meta(id);
    const data = String(m.data || '');
    check(`E3-${tag}`, data.includes(text) && /gu(\\u00ed|í)a de Elementor/.test(data), `lo editado quedó guardado y el contenido del cliente igual (${tag})`, data.slice(0, 600));
    // Las formas que produce la transformación (no los controles propios `digitalisimo_*` del plugin, que son legítimos).
    const leaked = data.match(/"dg[-_][\w-]*|data-dg-|_dg_\w*|digitalisimo_(?:library|canvas|header_footer|theme|ajax)|digitalisimo\\?\/v1|DigitalisimoConfig/g) || [];
    check(`E4-${tag}`, leaked.length === 0 && /"widgetType":"heading"/.test(data), `ningún nombre transformado dentro de los datos guardados (${tag})`, leaked.slice(0, 8).join(' ') + ' · ' + data.slice(0, 300));
    check(`E5-${tag}`, errs.length === 0, `sin errores de consola en el editor (${tag})`, errs.slice(0, 8).join(' | '));
    page.off('pageerror', onErr);
    page.off('console', onCon);
    page.off('response', onResp);
    return m;
  }
  const safe = async (f, tag) => { try { return await f(); } catch (e) { check(`E0-${tag}`, false, `el recorrido del editor (${tag}) terminó`, e.message); return {}; } };
  await safe(() => editor(setup.page, 'document/save/update', 'Comprar ahora', 'editar'), 'editar');
  const draft = await safe(() => editor(setup.draft, 'document/save/publish', 'Publicado', 'publicar'), 'publicar');
  check('E6', draft.status === 'publish' && draft.template === 'elementor_canvas', 'el borrador quedó publicado con su plantilla de página', JSON.stringify({ status: draft.status, template: draft.template }));
  const front = await request('GET', `/?page_id=${setup.page}`);
  check('E7', front.status === 200 && front.text.includes('Comprar ahora'), 'el front muestra lo editado');

  await browser.close();
  fs.rmSync(profile, { recursive: true, force: true });
  check('V2', !vendorReqs.size, `el escritorio y el editor no piden nada al proveedor ni a la dirección neutra`, [...vendorReqs].join(' '));
  const bench = fs.existsSync(`${dir}/bench.log`) ? fs.readFileSync(`${dir}/bench.log`, 'utf8').trim().split('\n').filter(Boolean).map((l) => JSON.parse(l)) : [];
  if (bench.length) console.log(`Costo de la capa del front (Front_Layer::page, Playground): ${JSON.stringify(bench)}`);
  const result = { capas, checks, failures: checks.filter((c) => !c.ok).length, tiempos, bench };
  fs.writeFileSync(`${dir}/result.json`, JSON.stringify(result, null, 1));
  for (const [k, v] of Object.entries(capas)) console.log(`${v.n ? 'CUENTA' : 'cero  '} · ${k}: ${v.n}${v.ejemplos.length ? ' · ' + v.ejemplos.slice(0, 3).join(' · ') : ''}`);
  process.exit(result.failures ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(2); });
