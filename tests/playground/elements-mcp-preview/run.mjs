// Ensayo de punta a punta del enlace de vista previa de `create-preview-link` (DIGITALÍSIMO Elements), contra el
// Playground que levantó elements-mcp-preview.sh: JSON-RPC real contra /wp-json/elementor/mcp con contraseñas de
// aplicación (administradora y autora) y la sonda (?digi_pv=…) para preparar páginas, autoguardados y revisiones.
//   C  la página del enlace carga lo mismo que la publicada: cada hoja y cada script (tema, constructor, widgets)
//   A  el enlace pinta el contenido más reciente: el autoguardado más nuevo que la página (también si después hay una
//      revisión más nueva que él), la página si su autoguardado es viejo, y un enlace ya emitido sigue mostrando su
//      instantánea aunque el autoguardado cambie o se publique
//   B  vigencia: 24 h por defecto, `expires_in_minutes` con tope de 7 días y mínimo de 5 minutos
//   R  historial y revocación (revisiones críticas): las instantáneas no desplazan revisiones reales (vigentes o
//      vencidas, también con un límite por tipo de entrada), no encienden revisiones apagadas, y si no se pueden
//      guardar el enlace da revision_failed sin sellar la revisión del núcleo
//   S  seguridad: token alterado, token de otra página, autora sin permiso sobre la página, cabeceras privadas
// Escribe <dir>/result.txt y result.json; sale 1 si algo falla. Con EXPECT_FAIL=1 (código anterior) sale 0 sólo si
// fallan exactamente las comprobaciones de BEFORE_FIX.
// Uso: node run.mjs <puerto> <host> <dir>
import http from 'node:http';
import { appendFileSync, existsSync, mkdirSync, mkdtempSync, readFileSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { pathToFileURL } from 'node:url';

const [port, host, dir] = process.argv.slice(2);
const expectFail = process.env.EXPECT_FAIL === '1';
const token = readFileSync(`${dir}/probe/token.txt`, 'utf8').trim();
const secrets = () => JSON.parse(readFileSync(`${dir}/probe/secrets.json`, 'utf8'));
const results = [];
let failures = 0;
let section = '';
const log = (line) => { appendFileSync(`${dir}/result.txt`, `${line}\n`); console.log(line); };
const check = (id, ok, what, detail = '') => {
  results.push({ id, section, what, ok: !!ok, detail: ok ? '' : String(detail).slice(0, 900) });
  if (ok) log(`ok · ${id} · ${what}`);
  else { failures++; log(`FALLA · ${id} · ${what}${detail ? ` · ${String(detail).slice(0, 900)}` : ''}`); }
  return !!ok;
};
const note = (what) => { results.push({ id: 'nota', section, what, ok: true, note: true }); log(`nota · ${what}`); };
const start = (name) => { section = name; log(`== ${name}`); };

// Las que fallan con DIGITALÍSIMO Elements 4.3.0.229 (v529) sin el arreglo; se completa tras la primera corrida.
const BEFORE_FIX = (process.env.BEFORE_FIX || '').split(',').filter(Boolean);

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

const probe = async (step, value = '') => {
  const res = await request('GET', `/?digi_pv=${step}&token=${token}&value=${encodeURIComponent(value)}`);
  if (res.status !== 200) throw new Error(`sonda ${step}: HTTP ${res.status} ${res.text.slice(0, 300)}`);
  return step === 'login' ? res : res.json;
};

class Client {
  constructor(user) { this.user = user; this.id = 0; this.session = ''; this.names = {}; }
  auth() { return `Basic ${Buffer.from(`${this.user}:${secrets()[`password:${this.user}`]}`).toString('base64')}`; }
  async post(payload) {
    const headers = { Authorization: this.auth(), Accept: 'application/json, text/event-stream', 'MCP-Protocol-Version': '2025-06-18' };
    if (this.session) headers['Mcp-Session-Id'] = this.session;
    return request('POST', `/?rest_route=${encodeURIComponent('/elementor/mcp')}`, { headers, body: payload });
  }
  async rpc(method, params = {}) {
    const res = await this.post({ jsonrpc: '2.0', id: ++this.id, method, params });
    if (!res.json) throw new Error(`${method}: respuesta no JSON (HTTP ${res.status}) ${res.text.slice(0, 300)}`);
    return res;
  }
  async init() {
    const res = await this.rpc('initialize', { protocolVersion: '2025-06-18', capabilities: {}, clientInfo: { name: 'digi-mcp-preview-e2e', version: '1.0.0' } });
    this.session = res.headers['mcp-session-id'] || '';
    await this.post({ jsonrpc: '2.0', method: 'notifications/initialized' });
    return res;
  }
  async tools() {
    const res = await this.rpc('tools/list', {});
    const tools = res.json?.result?.tools || [];
    for (const t of tools) this.names[t.name.replace(/^elementor[-/]/, '')] = t.name;
    return tools;
  }
  async call(slug, args) {
    const name = this.names[slug] || `elementor-${slug}`;
    const res = await this.rpc('tools/call', { name, arguments: args });
    const result = res.json?.result;
    const error = res.json?.error;
    const text = (result?.content || []).map((c) => c.text || '').join('\n');
    let data = result?.structuredContent;
    if (!data && text) { try { data = JSON.parse(text); } catch { data = null; } }
    return { isError: !!(result?.isError || error), text: error ? JSON.stringify(error) : text, data: data || {}, raw: res.text };
  }
}

const decode = (u) => String(u || '').replace(/&#038;|&amp;/g, '&');
const pathOf = (u) => { const url = new URL(decode(u), `http://${host}`); return url.pathname + url.search; };

// Abre una página (visitante, sin sesión) y lista las hojas y los scripts que carga por su id de WordPress.
let pageNo = 0;
async function view(path) {
  const res = await request('GET', path);
  const html = res.text;
  const tags = [...html.matchAll(/<(link|script)\b([^>]*)>/g)];
  const styles = new Set();
  const scripts = new Set();
  for (const [, tag, attrs] of tags) {
    const id = (attrs.match(/\bid=['"]([^'"]+)['"]/) || [])[1] || '';
    if (tag === 'link' && /\brel=['"]stylesheet['"]/.test(attrs) && id) styles.add(id.replace(/-css$/, ''));
    if (tag === 'script' && /\bsrc=/.test(attrs) && id) scripts.add(id.replace(/-js$/, ''));
  }
  const inline = new Set([...html.matchAll(/<style\b[^>]*\bid=['"]([^'"]+)-inline-css['"]/g)].map((m) => m[1]));
  const n = String(++pageNo).padStart(2, '0');
  mkdirSync(`${dir}/pages`, { recursive: true });
  writeFileSync(`${dir}/pages/${n}.html`, html);
  writeFileSync(`${dir}/pages/${n}.json`, JSON.stringify({ path: path.replace(/elementor_preview_token=[^&]+/, 'elementor_preview_token=…'), section, status: res.status, styles: [...styles], scripts: [...scripts], headers: res.headers }, null, 1));
  const title = (html.match(/<h2[^>]*class="[^"]*elementor-heading-title[^"]*"[^>]*>([^<]*)</) || [])[1] || '';
  return { status: res.status, html, styles, scripts, inline, headers: res.headers, title, n };
}


// En Chrome real (si hay puppeteer-core): la publicada y el enlace, con sus errores de consola y de JavaScript, las
// peticiones que fallan, los estilos calculados del título, del contenedor y del botón, si el JavaScript de la cuenta
// regresiva corrió (pinta los dígitos) y una captura de cada una en pages/.
let browser = null;
async function chrome() {
  const base = process.env.PUPPETEER_PATH;
  const entry = base ? [`${base}/puppeteer-core/lib/puppeteer/puppeteer-core.js`, `${base}/puppeteer-core/lib/esm/puppeteer/puppeteer-core.js`].find((f) => existsSync(f)) : '';
  if (browser || !entry || process.env.CHROME === '0') return browser;
  const { default: puppeteer } = await import(pathToFileURL(entry).href);
  const profile = mkdtempSync(existsSync('/tmp') ? '/tmp/dpv-' : `${tmpdir()}/dpv-`);
  browser = await puppeteer.launch({ userDataDir: profile, executablePath: process.env.CHROME_PATH || '/usr/bin/google-chrome', headless: true, args: ['--no-sandbox', '--disable-gpu', '--disable-dev-shm-usage', '--host-resolver-rules=MAP * ~NOTFOUND, EXCLUDE 127.0.0.1'] });
  return browser;
}
async function render(path, shot, cookies = []) {
  const b = await chrome();
  if (!b) return null;
  const ctx = await b.createBrowserContext();
  const tab = await ctx.newPage();
  if (cookies.length) await tab.setCookie(...cookies);
  const errors = [];
  const failed = [];
  tab.on('pageerror', (e) => errors.push(`js: ${e.message}`));
  tab.on('console', (m) => { if (m.type() === 'error') errors.push(`consola: ${m.text()}`); });
  tab.on('requestfailed', (r) => { if (new URL(r.url()).host === host) failed.push(`${r.url()} ${r.failure()?.errorText}`); });
  tab.on('response', (r) => { if (r.status() >= 400 && new URL(r.url()).host === host) failed.push(`${r.url()} HTTP ${r.status()}`); });
  try {
    await tab.setViewport({ width: 1280, height: 900 });
    await tab.goto(`http://${host}${path}`, { waitUntil: 'networkidle0', timeout: 300_000 });
    await new Promise((r) => setTimeout(r, 1500));
    const got = await tab.evaluate(() => {
      const css = (sel, prop) => { const el = document.querySelector(sel); return el ? getComputedStyle(el)[prop] : null; };
      return {
        heading: css('.elementor-heading-title, .e-heading-base, h2', 'color') + ' ' + css('.elementor-heading-title, .e-heading-base, h2', 'fontSize'),
        container: css('.elementor-element-c0a1b2c, .e-flexbox-base', 'backgroundColor'),
        button: css('.elementor-button', 'backgroundColor'),
        countdown: (document.querySelector('.elementor-countdown-days')?.textContent || '').trim(),
        frontend: typeof window.elementorFrontend === 'object' && !!window.elementorFrontend?.elements,
        sheets: document.styleSheets.length,
      };
    });
    await tab.screenshot({ path: `${dir}/pages/${shot}.png`, fullPage: true });
    return { ...got, errors, failed };
  } catch (e) {
    return { error: e.message, errors, failed };
  } finally {
    await ctx.close();
  }
}
async function compare(id, label, livePath, previewPath, cookies = []) {
  const a = await render(livePath, `${id}-publicada`, cookies);
  const b = await render(previewPath, `${id}-enlace`, cookies);
  if (!a || !b) { note(`${label}: sin Chrome, no se compara el pintado`); return; }
  note(`${label}: publicada ${JSON.stringify(a)} · enlace ${JSON.stringify(b)}`);
  check(`${id}-chrome-failed`, !b.error && b.failed.length === 0, `${label}: en Chrome el enlace no tiene peticiones fallidas`, b.error || b.failed.join(' | '));
  check(`${id}-chrome-errors`, b.errors.length <= a.errors.length, `${label}: en Chrome el enlace no tiene más errores de JavaScript que la publicada`, b.errors.join(' | '));
  check(`${id}-chrome-js`, b.frontend === a.frontend && b.countdown === a.countdown, `${label}: el JavaScript del constructor y de los widgets corre igual (cuenta regresiva «${b.countdown}»)`, JSON.stringify({ a: [a.frontend, a.countdown], b: [b.frontend, b.countdown] }));
  check(`${id}-chrome-styles`, a.heading === b.heading && a.container === b.container && a.button === b.button, `${label}: los estilos calculados del título, el contenedor y el botón son los de la publicada`, JSON.stringify({ a, b }));
}

// Cookies de la sesión de la administradora (como el dueño, que abre el enlace con su sesión de WordPress iniciada).
async function adminCookies() {
  const res = await probe('login');
  return [].concat(res.headers['set-cookie'] || []).map((c) => c.split(';')[0]).filter((c) => /^wordpress_/.test(c)).map((c) => {
    const i = c.indexOf('=');
    return { name: c.slice(0, i), value: c.slice(i + 1), domain: '127.0.0.1', path: '/' };
  });
}

const admin = new Client('admin');
const author = new Client('autora');
const minus = (a, b) => [...a].filter((x) => !b.has(x));
// Hojas de la publicada que faltan en el enlace sin su CSS en línea: en una publicada, el enlace pinta en línea (sin
// archivo) el CSS de la página (`post-<id>.css`) y sus hojas atómicas (`local-<id>-frontend-<punto>`), por diseño.
const missingSheets = (live, pv) => minus(live.styles, pv.styles).filter((h) => {
  if (/^elementor-post-\d+$/.test(h)) return !pv.inline.has(`digitalisimo-mcp-preview-post-${h.split('-').pop()}`);
  const m = h.match(/^(local|global)-\d+-frontend-(.+)$/);
  return !(m && pv.inline.has(`digitalisimo-mcp-preview-${m[1]}-${m[2]}`));
});

async function link(id, extra = {}) {
  const r = await admin.call('create-preview-link', { post_id: id, ...extra });
  return { r, url: r.data?.url ? pathOf(r.data.url) : '', exp: Number(r.data?.expires_at_unix || 0), rev: Number(r.data?.revision_id || 0) };
}

async function main() {
  start('P0 Preparación');
  const ping = await probe('ping');
  check('P0-ping', ping.ready && ping.abilities, `sitio listo: WordPress ${ping.wp}, PHP ${ping.php}, tema ${ping.theme}, arreglo ${ping.fix}`, JSON.stringify(ping));
  await probe('users');
  check('P0-init', (await admin.init()).status === 200 && admin.session, 'initialize de la administradora');
  await admin.tools();
  check('P0-tool', !!admin.names['create-preview-link'], 'tools/list ofrece create-preview-link', Object.keys(admin.names).join(', '));
  await author.init();
  await author.tools();

  // -----------------------------------------------------------------------------------------------------------------
  start('C Lo que carga la página del enlace');
  const q = (await probe('page', 'publish|Publicada C')).id;
  const live = await view(`/?page_id=${q}`);
  check('C0-live', live.status === 200 && live.title === 'Publicada C', 'la publicada responde con su título', `${live.status} «${live.title}»`);
  note(`publicada: hojas ${[...live.styles].join(', ')} · scripts ${[...live.scripts].join(', ')}`);
  let l = await link(q);
  check('C1-link', !l.r.isError && /elementor_preview_token=/.test(l.url), 'create-preview-link devuelve el enlace', l.r.text.slice(0, 300));
  let p = await view(l.url);
  check('C1-http', p.status === 200 && p.title === 'Publicada C', 'el enlace responde 200 con el título de la página', `${p.status} «${p.title}»`);
  note(`enlace: hojas ${[...p.styles].join(', ')} · scripts ${[...p.scripts].join(', ')}`);
  const missStyles = missingSheets(live, p);
  const missScripts = minus(live.scripts, p.scripts);
  check('C1-styles', missStyles.length === 0, `el enlace carga cada hoja de la publicada (${live.styles.size})`, `faltan: ${missStyles.join(', ')}`);
  check('C1-scripts', missScripts.length === 0, `el enlace carga cada script de la publicada (${live.scripts.size})`, `faltan: ${missScripts.join(', ')}`);
  check('C1-theme', [...p.styles].some((s) => /^hello-elementor/.test(s)) || ping.theme !== 'hello-elementor', 'el enlace carga la hoja del tema', [...p.styles].join(', '));
  check('C1-frontend', p.scripts.has('elementor-frontend') && p.styles.has('elementor-frontend'), 'el enlace carga el script y la hoja del constructor', `${[...p.scripts].join(', ')}`);
  check('C1-body', /<body[^>]*class="[^"]*elementor-page-\d+/.test(p.html) || !/elementor-page-\d+/.test(live.html), 'el <body> lleva las clases de la página de Elementor', (p.html.match(/<body[^>]*>/) || [''])[0]);
  await compare('C1', 'clásica publicada', `/?page_id=${q}`, l.url);
  const draft = (await probe('page', 'draft|Borrador C')).id;
  l = await link(draft);
  p = await view(l.url);
  check('C2-draft', p.status === 200 && p.title === 'Borrador C', 'el enlace de un borrador lo pinta', `${p.status} «${p.title}»`);
  const missDraft = minus(live.styles, p.styles).filter((s) => !/^elementor-post-\d+$/.test(s));
  check('C2-styles', missDraft.length === 0 && minus(live.scripts, p.scripts).length === 0, 'el enlace de un borrador carga las mismas hojas y scripts', `faltan: ${missDraft.concat(minus(live.scripts, p.scripts)).join(', ')}`);

  // El autoguardado (o la revisión) trae un widget que la página guardada no tiene: el enlace carga sus hojas y sus
  // scripts (los de la página guardada no bastan), en un borrador y en una publicada.
  for (const status of ['draft', 'publish']) {
    const pid = (await probe('page', `${status}|Sin cuenta ${status}|sin`)).id;
    const auto = await probe('autosave', `${pid}|Con cuenta ${status}`);
    const lk = await link(pid);
    const pv = await view(lk.url);
    const tag = status === 'draft' ? 'C4-draft' : 'C4-live';
    check(`${tag}-content`, pv.title === `Con cuenta ${status}` && pv.html.includes('elementor-countdown'), `${status}: el enlace pinta el autoguardado con la cuenta regresiva`, `«${pv.title}» · autoguardado ${auto.autosave}`);
    check(`${tag}-assets`, pv.styles.has('widget-countdown') && pv.scripts.has('pro-elements-handlers'), `${status}: el enlace carga la hoja y el script de la cuenta regresiva que sólo tiene la instantánea`, `hojas ${[...pv.styles].join(', ')} · scripts ${[...pv.scripts].join(', ')}`);
    await compare(tag, `${status} con un widget nuevo`, `/?page_id=${q}`, lk.url);
    const after = await probe('state', String(pid));
    check(`${tag}-meta`, after.text === `Sin cuenta ${status}`, `${status}: la página guardada no cambia`, JSON.stringify(after).slice(0, 300));
  }

  // Un enlace emitido de un borrador cuyo widget la página quitó después: la instantánea lo sigue pintando y el enlace
  // carga su hoja y su script (la lista de recursos guardada de la página ya no los tiene) sin escribir esa lista.
  {
    const pid = (await probe('page', 'draft|Con cuenta C5')).id;
    const lk = await link(pid);
    const saved = await probe('save', `${pid}|Sin cuenta C5|sin`);
    check('C5-saved', !JSON.stringify(saved.assets || '').includes('countdown'), 'el borrador guardado sin la cuenta regresiva ya no la lista en sus recursos', JSON.stringify(saved.assets));
    const pv = await view(lk.url);
    check('C5-content', pv.title === 'Con cuenta C5' && pv.html.includes('elementor-countdown'), 'el enlace emitido antes pinta su instantánea con la cuenta regresiva', `«${pv.title}»`);
    check('C5-assets', pv.styles.has('widget-countdown') && pv.scripts.has('pro-elements-handlers'), 'y carga la hoja y el script de la cuenta regresiva', `hojas ${[...pv.styles].join(', ')} · scripts ${[...pv.scripts].join(', ')}`);
    await compare('C5', 'enlace viejo de un borrador', `/?page_id=${q}`, lk.url);
    const after = await probe('state', String(pid));
    check('C5-meta', after.text === 'Sin cuenta C5' && !JSON.stringify(after.assets || '').includes('countdown'), 'el borrador no cambia: ni su contenido ni su lista de recursos', JSON.stringify(after.assets));
  }

  // Como el sitio del incidente: enlaces bonitos, portada estática, cabecera del tema para todo el sitio y una página V4
  // hecha con el MCP (create-page, build-composition y publish-document).
  start('C3 Sitio con enlaces bonitos, portada estática, cabecera y página V4 del MCP');
  const site = await probe('site');
  note(`portada ${site.front} (${site.permalink}) · cabecera ${site.header}`);
  for (const [id, label] of [[q, 'clásica'], [null, 'V4 del MCP']]) {
    let pid = id;
    if (!pid) {
      const made = await admin.call('create-page', { title: 'Página V4' });
      pid = Number(made.data?.post_id || made.data?.id || 0);
      check('C3-create', pid > 0, 'create-page crea la página V4', made.text.slice(0, 300));
      const built = await admin.call('build-composition', { post_id: pid, mode: 'replace_children', xml_structure: '<e-flexbox configuration-id="Seccion"><e-heading configuration-id="Titulo"></e-heading><e-paragraph configuration-id="Texto"></e-paragraph></e-flexbox>', element_config: { Titulo: { title: 'Título V4' }, Texto: { paragraph: 'Texto V4' } }, style: { Seccion: 'display: flex; padding: 20px; background-color: #f0f0f0;', Titulo: 'color: #aa0000; font-size: 33px;' } });
      check('C3-build', !built.isError, 'build-composition', built.text.slice(0, 300));
      const pub = await admin.call('publish-document', { post_id: pid });
      check('C3-publish', !pub.isError, 'publish-document', pub.text.slice(0, 300));
    }
    const permalink = (await probe('state', String(pid))).permalink || `/?page_id=${pid}`;
    const pl = await view(pathOf(permalink));
    const lk = await link(pid);
    const pv = await view(lk.url);
    check(`C3-${id ? 'v3' : 'v4'}-http`, pv.status === 200 && pl.status === 200 && (pv.title === pl.title || pv.html.includes('Título V4')), `${label}: el enlace responde 200 con la página`, `${pv.status}/${pl.status} «${pv.title}» frente a «${pl.title}» · ${lk.url.slice(0, 40)}`);
    const ms = missingSheets(pl, pv);
    const mj = minus(pl.scripts, pv.scripts);
    check(`C3-${id ? 'v3' : 'v4'}-assets`, ms.length === 0 && mj.length === 0, `${label}: el enlace carga las hojas y scripts de la publicada (${pl.styles.size} y ${pl.scripts.size})`, `faltan hojas: ${ms.join(', ')} · faltan scripts: ${mj.join(', ')}`);
    check(`C3-${id ? 'v3' : 'v4'}-header`, !pl.html.includes('Cabecera del sitio') || pv.html.includes('Cabecera del sitio'), `${label}: el enlace lleva la cabecera del tema`, '');
    await compare(`C3-${id ? 'v3' : 'v4'}`, label, pathOf(permalink), lk.url);
    await compare(`C3-${id ? 'v3' : 'v4'}-sesion`, `${label}, con la sesión de la administradora`, pathOf(permalink), lk.url, await adminCookies());
    note(`${label}: publicada ${[...pl.styles].join(', ')} | ${[...pl.scripts].join(', ')} · enlace ${[...pv.styles].join(', ')} | ${[...pv.scripts].join(', ')}`);
  }

  // -----------------------------------------------------------------------------------------------------------------
  start('A Contenido más reciente');
  const a1 = (await probe('page', 'publish|Inicial A1')).id;
  await probe('autosave', `${a1}|Pendiente A1`);
  const l1 = await link(a1);
  p = await view(l1.url);
  check('A1-autosave', p.title === 'Pendiente A1', 'publicada con autoguardado más nuevo: el enlace pinta el autoguardado', `«${p.title}»`);
  const a2 = (await probe('page', 'publish|Actual A2')).id;
  await probe('autosave', `${a2}|Vieja A2|vieja`);
  p = await view((await link(a2)).url);
  check('A2-stale', p.title === 'Actual A2', 'publicada con un autoguardado más viejo que ella: el enlace pinta la página, no el autoguardado viejo', `«${p.title}» · ${JSON.stringify(await probe('state', String(a2)))}`);
  const a3 = (await probe('page', 'publish|Inicial A3')).id;
  await probe('autosave', `${a3}|Pendiente A3`);
  await probe('revision', String(a3));
  p = await view((await link(a3)).url);
  check('A3-after-rev', p.title === 'Pendiente A3', 'autoguardado más nuevo y una revisión posterior de la publicada: el enlace pinta el autoguardado', `«${p.title}» · ${JSON.stringify(await probe('state', String(a3)))}`);
  // Un enlace ya emitido es una instantánea: no cambia con el autoguardado ni muere al publicarlo.
  await probe('autosave', `${a1}|Pendiente A1 bis`);
  p = await view(l1.url);
  check('A4-frozen', p.title === 'Pendiente A1', 'un enlace emitido sigue pintando su instantánea aunque el autoguardado cambie', `«${p.title}»`);
  const l1b = await link(a1);
  p = await view(l1b.url);
  check('A4-new', p.title === 'Pendiente A1 bis', 'un enlace nuevo pinta el autoguardado nuevo', `«${p.title}»`);
  const pub = await admin.call('publish-document', { post_id: a1 });
  check('A4-publish', !pub.isError, 'publish-document promueve el autoguardado', pub.text.slice(0, 300));
  p = await view(l1.url);
  check('A4-after-publish', p.title === 'Pendiente A1', 'tras publicar (el autoguardado se borra) el enlace viejo sigue pintando su instantánea', `«${p.title}»`);
  const live2 = await view(pathOf((await probe('state', String(a1))).permalink));
  check('A4-live', live2.title === 'Pendiente A1 bis', 'la publicada muestra lo promovido', `«${live2.title}»`);

  // -----------------------------------------------------------------------------------------------------------------
  start('B Vigencia');
  const now = () => Math.floor(Date.now() / 1000);
  l = await link(q);
  let left = l.exp - now();
  check('B1-default', left > 86400 - 300 && left <= 86400 + 5, `vigencia por defecto de 24 h (${left} s)`, `${left} s`);
  l = await link(q, { expires_in_minutes: 60 });
  left = l.exp - now();
  check('B2-param', left > 3600 - 300 && left <= 3600 + 5, `expires_in_minutes: 60 → 1 h (${left} s)`, `${left} s · ${l.r.text.slice(0, 200)}`);
  l = await link(q, { expires_in_minutes: 999999 });
  left = l.exp - now();
  check('B3-cap', !l.r.isError && left > 7 * 86400 - 300 && left <= 7 * 86400 + 5, `tope de 7 días (${left} s)`, `${left} s · ${l.r.text.slice(0, 200)}`);
  p = await view(l.url);
  check('B3-works', p.title === 'Publicada C', 'el enlace con el tope funciona', `«${p.title}»`);

  // -----------------------------------------------------------------------------------------------------------------
  // Revisión crítica (2026-11-27).
  start('R Historial, autoguardado ajeno, revocación, barras invertidas y revisiones apagadas');
  // R1 (I1): con límite de 3 revisiones, tres ciclos «edición pendiente + enlace» no borran las revisiones reales, y un
  // guardado real después no mata los enlaces emitidos.
  await probe('set', 'keep|3');
  const r1 = (await probe('page', 'publish|Real R1')).id;
  for (const t of ['Real R1 b', 'Real R1 c']) await probe('set', `realsave|${r1}|${t}`);
  const realBefore = (await probe('state', String(r1))).revisions.filter((r) => !r.snapshot).map((r) => r.id);
  const links = [];
  for (const n of [1, 2, 3]) {
    await probe('autosave', `${r1}|Pendiente R1 ${n}|mas`);
    links.push([n, await link(r1)]);
  }
  let st = await probe('state', String(r1));
  const realAfter = st.revisions.filter((r) => !r.snapshot).map((r) => r.id);
  check('R1-real-kept', realBefore.every((id) => realAfter.includes(id)), `límite 3: las revisiones reales (${realBefore.join(', ')}) siguen tras tres enlaces`, JSON.stringify(st.revisions));
  check('R1-no-dup', st.revisions.length <= realBefore.length + 3 + 1, `y cada enlace crea a lo sumo su instantánea (${st.revisions.length} revisiones)`, JSON.stringify(st.revisions));
  await probe('set', `realsave|${r1}|Real R1 d`);
  for (const [n, lk] of links) {
    p = await view(lk.url);
    check(`R1-link-${n}`, p.title === `Pendiente R1 ${n}`, `tras un guardado real, el enlace ${n} sigue pintando su instantánea`, `«${p.title}» · ${JSON.stringify((await probe('state', String(r1))).revisions)}`);
  }
  // R1 (segunda revisión, N1): los tres enlaces vencen (nadie pide otro) y después hay un guardado real que deja una
  // revisión, más nueva que todo (como el caso de la revisión: R1, R2, R3, las instantáneas y R4). Con el límite de 3
  // quedan R2, R3 y R4, como sin enlaces, y las instantáneas vencidas se borran en esa poda. (Un guardado del editor
  // deja a veces dos o tres revisiones y entonces el resultado depende del segundo en que cae cada una; la revisión
  // única de `revision` lo hace determinista.)
  const real = (s) => s.revisions.filter((r) => !r.snapshot);
  const e1 = (await probe('page', 'publish|Real E1')).id;
  for (const t of ['Real E2', 'Real E3']) await probe('set', `realsave|${e1}|${t}`);
  const realE = real(await probe('state', String(e1))).map((r) => r.id);
  for (const n of [1, 2, 3]) { await probe('live', `${e1}|Agente E${n}`); await link(e1); }
  st = await probe('state', String(e1));
  check('R1-expire-setup', realE.length === 3 && st.revisions.filter((r) => r.snapshot).length === 3 && realE.every((id) => st.revisions.some((r) => r.id === id)), `límite 3: revisiones reales ${realE.join(', ')} y tres instantáneas`, JSON.stringify(st.revisions));
  await probe('set', `expire|${e1}`);
  await probe('set', `touch|${e1}`);
  const r4e = (await probe('revision', String(e1))).revision;
  st = await probe('state', String(e1));
  const keptE = real(st).map((r) => r.id);
  check('R1-expire-real', r4e > 0 && JSON.stringify(keptE) === JSON.stringify([...realE.slice(-2), r4e]), `el enlace vence y luego hay un guardado real: las revisiones reales ${realE.slice(-2).join(', ')} sobreviven junto a la nueva ${r4e} (quedan ${keptE.join(', ')})`, JSON.stringify(st.revisions));
  check('R1-expire-gone', st.revisions.every((r) => !r.snapshot), 'y las instantáneas vencidas se borran en esa poda', JSON.stringify(st.revisions));
  await probe('set', 'keep|');
  // R1 (N2): sin límite general y con un límite de 3 para las páginas (wp_page_revisions_to_keep), tres enlaces vigentes
  // y un guardado real: quedan 3 revisiones reales (las instantáneas no les quitan sitio) y los enlaces siguen valiendo.
  await probe('set', 'typekeep|3');
  const t1 = (await probe('page', 'publish|Real T1')).id;
  for (const t of ['Real T2', 'Real T3']) await probe('set', `realsave|${t1}|${t}`);
  const realT = real(await probe('state', String(t1))).map((r) => r.id);
  const linksT = [];
  for (const n of [1, 2, 3]) { await probe('live', `${t1}|Agente T${n}`); linksT.push(await link(t1)); }
  await probe('set', `realsave|${t1}|Real T4`);
  st = await probe('state', String(t1));
  check('R1-type-real', realT.length >= 1 && real(st).length === 3 && real(st).some((r) => r.text === 'Real T4'), `límite por tipo de entrada: quedan 3 revisiones reales, con la del guardado (${real(st).map((r) => r.id).join(', ')})`, JSON.stringify(st.revisions));
  p = await view(linksT[2].url);
  check('R1-type-links', st.revisions.filter((r) => r.snapshot).length === 3 && p.title === 'Agente T3', 'y las tres instantáneas vigentes siguen, con sus enlaces', `«${p.title}» · ${JSON.stringify(st.revisions)}`);
  await probe('set', 'typekeep|');
  // R2 (I2): el autoguardado más nuevo de otra persona no se pinta; se avisa.
  const r2 = (await probe('page', 'publish|Publicada R2')).id;
  await probe('autosave', `${r2}|ADMIN R2|mas`);
  await probe('autosave', `${r2}|EDITORA R2|mas2|editora`);
  const l2 = await link(r2);
  p = await view(l2.url);
  check('R2-own', p.title === 'ADMIN R2', 'con un autoguardado más nuevo de la editora, el enlace de la administradora pinta el suyo', `«${p.title}»`);
  check('R2-notice', /another person/i.test(String(l2.r.data?.notice || '')), 'y lo avisa en notice', l2.r.text.slice(0, 400));
  // R3 (I3): al pasar la página de publicada a borrador (o privada), el enlace deja de valer.
  const r3 = (await probe('page', 'publish|Publicada R3')).id;
  await probe('autosave', `${r3}|Pendiente R3|mas`);
  const l3 = await link(r3, { expires_in_minutes: 10080 });
  p = await view(l3.url);
  check('R3-before', p.title === 'Pendiente R3', 'el enlace vale antes del cambio de estado', `«${p.title}»`);
  await probe('set', `status|${r3}|draft`);
  p = await view(l3.url);
  check('R3-draft', !p.html.includes('Pendiente R3'), 'publicada → borrador: el enlace deja de pintar la instantánea', `«${p.title}»`);
  const l3b = await link(r3);
  await probe('set', `status|${r3}|private`);
  p = await view(l3b.url);
  check('R3-private', !p.html.includes('Pendiente R3'), 'borrador → privada: tampoco', `«${p.title}»`);
  const l3c = await link(r3);
  const l3d = await link(r3, { revoke_previous_links: true });
  check('R3-revoke', !(await view(l3c.url)).html.includes('Pendiente R3') && (await view(l3d.url)).title === 'Pendiente R3', 'revoke_previous_links: el anterior deja de valer y el nuevo vale', '');
  const author3 = await author.call('create-preview-link', { post_id: (await probe('page', 'draft|Ajena R3')).id });
  check('R3-author', author3.isError, 'la autora sigue sin poder pedir el enlace de una página ajena', author3.text.slice(0, 200));
  // R4 (I4): ajustes con una barra invertida: se conservan y la instantánea se reutiliza.
  const r4 = (await probe('page', 'publish|Barra R4')).id;
  const css = (await probe('set', `css|${r4}`)).css;
  const l4a = await link(r4);
  const l4b = await link(r4);
  st = await probe('state', String(r4));
  const snap4 = st.revisions.find((r) => r.id === l4a.rev);
  check('R4-reuse', l4a.rev === l4b.rev && l4a.rev > 0, `dos enlaces seguidos usan la misma instantánea (${l4a.rev}, ${l4b.rev})`, JSON.stringify(st.revisions.map((r) => r.id)));
  check('R4-backslash', JSON.stringify(snap4?.css) === JSON.stringify(css) && /\\f101/.test(JSON.stringify(css)), 'la instantánea guarda los ajustes con la barra invertida', `${JSON.stringify(snap4?.css)} frente a ${JSON.stringify(css)}`);
  // R5 (M2): con las revisiones apagadas, el enlace sale igual.
  await probe('set', 'keep|0');
  const r5 = (await probe('page', 'publish|Sin revisiones R5')).id;
  await probe('autosave', `${r5}|Pendiente R5|mas`);
  const l5 = await link(r5);
  p = l5.url ? await view(l5.url) : { title: '' };
  check('R5-no-revisions', !l5.r.isError && p.title === 'Pendiente R5', 'revisiones apagadas: el enlace sale y pinta lo pendiente', l5.r.text.slice(0, 300));
  // N3: con el enlace vigente, un guardado real no crea revisiones (el enlace no las enciende).
  // Se cuentan las revisiones escritas (una creada y podada en el mismo guardado no queda en la lista).
  const st5 = await probe('state', String(r5));
  await probe('set', `realsave|${r5}|Guardado R5`);
  st = await probe('state', String(r5));
  check('R5-stays-off', real(st).length === real(st5).length && st.puts === st5.puts, `revisiones apagadas y un enlace vigente: un guardado real no escribe revisiones (${st5.puts} → ${st.puts} escritas)`, JSON.stringify(st.revisions));
  await probe('set', 'keep|');
  // R6 (N4): si no se puede guardar la instantánea, el enlace da revision_failed; nunca usa ni sella la revisión que
  // dio el núcleo (aquí, «la última por número»: el autoguardado de la editora).
  const r6 = (await probe('page', 'publish|Publicada R6')).id;
  await probe('autosave', `${r6}|EDITORA R6|mas|editora`);
  await probe('set', 'putfail|1');
  const l6 = await link(r6);
  await probe('set', 'putfail|');
  st = await probe('state', String(r6));
  check('R6-put-failed', l6.r.isError && !l6.url && /revision_failed|preview snapshot/i.test(l6.r.text), 'si no se puede guardar la instantánea: error revision_failed, sin enlace', l6.r.text.slice(0, 300));
  check('R6-no-seal', st.autosaves.concat(st.revisions).every((r) => !r.sealed), 'y ninguna revisión ni autoguardado queda sellado', JSON.stringify({ autosaves: st.autosaves, revisions: st.revisions }));

  // -----------------------------------------------------------------------------------------------------------------
  start('S Seguridad');
  l = await link(draft);
  const good = new URL(l.url, `http://${host}`).searchParams.get('elementor_preview_token');
  p = await view(l.url);
  check('S0-good', p.title === 'Borrador C', 'el enlace bueno del borrador lo pinta', `«${p.title}»`);
  check('S0-headers', /noindex/.test(String(p.headers['x-robots-tag'] || '')) && /no-store/.test(String(p.headers['cache-control'] || '')) && /no-referrer/.test(String(p.headers['referrer-policy'] || '')), 'cabeceras privadas (noindex, no-store, no-referrer)', JSON.stringify(p.headers));
  check('S0-litespeed', /no-cache/.test(String(p.headers['x-litespeed-cache-control'] || '')), 'la caché de LiteSpeed no guarda el enlace (X-LiteSpeed-Cache-Control: no-cache)', JSON.stringify(p.headers));
  const [payload, sig] = good.split('.');
  const bad = `${payload}.${sig.slice(0, -2)}${sig.slice(-2) === 'AA' ? 'AB' : 'AA'}`;
  p = await view(`/?elementor_preview_token=${encodeURIComponent(bad)}`);
  check('S1-tampered', !p.html.includes('Borrador C'), 'token con la firma alterada: no pinta el borrador', `«${p.title}»`);
  const claims = JSON.parse(Buffer.from(payload.replace(/-/g, '+').replace(/_/g, '/'), 'base64').toString('utf8'));
  const other = Buffer.from(JSON.stringify({ ...claims, p: q })).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
  p = await view(`/?elementor_preview_token=${encodeURIComponent(`${other}.${sig}`)}`);
  check('S2-other-post', !p.html.includes('Borrador C') && p.title !== 'Publicada C', 'token con otra página y la firma de la primera: no pinta ninguna', `«${p.title}»`);
  const longer = Buffer.from(JSON.stringify({ ...claims, e: claims.e + 86400 })).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
  p = await view(`/?elementor_preview_token=${encodeURIComponent(`${longer}.${sig}`)}`);
  check('S3-extended', !p.html.includes('Borrador C'), 'token con la caducidad alargada a mano: no pinta el borrador', `«${p.title}»`);
  const before = (await probe('state', String(draft))).revisions.length;
  const denied = await author.call('create-preview-link', { post_id: draft, expires_in_minutes: 60 });
  check('S4-author', denied.isError && !/elementor_preview_token/.test(denied.text), 'la autora no puede pedir el enlace de una página ajena', denied.text.slice(0, 300));
  check('S4-no-revision', (await probe('state', String(draft))).revisions.length === before, 'y no se crea ninguna revisión', '');
}

try {
  await main();
} catch (e) {
  check('excepcion', false, 'el ensayo terminó sin excepción', e.stack || String(e));
}
if (browser) await browser.close();
const failed = results.filter((r) => !r.ok).map((r) => r.id);
const unexpected = failed.filter((id) => !BEFORE_FIX.includes(id));
const missing = BEFORE_FIX.filter((id) => !failed.includes(id));
writeFileSync(`${dir}/result.json`, JSON.stringify({ checks: results.filter((r) => !r.note).length, failures, failed, results }, null, 1));
log(`== ${results.filter((r) => !r.note).length} comprobaciones, ${failures} fallas${failed.length ? `: ${failed.join(', ')}` : ''}`);
if (expectFail) {
  log(`== código anterior: ${unexpected.length ? `fallas no esperadas ${unexpected.join(', ')}` : 'sólo las esperadas'}${missing.length ? ` · esperadas que no fallaron ${missing.join(', ')}` : ''}`);
  process.exit(unexpected.length || missing.length ? 1 : 0);
}
process.exit(failures ? 1 : 0);
