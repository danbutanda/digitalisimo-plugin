// Ensayo de punta a punta del dominio antes de pagar y de DIGITALÍSIMO Hosting en el MCP, contra el Playground que
// levantó hosting-checkout.sh (WooCommerce 11.2.1 fijado, Hosting y Elements del repositorio, Namecheap simulado):
//   M  MCP real (JSON-RPC a /wp-json/elementor/mcp con contraseñas de aplicación): digitalisimo-hosting-settings get sin
//      secretos, update que combina (la cuenta y las claves guardadas siguen), la cuenta de Namecheap no se escribe, una
//      gerente de tienda (sin manage_options) no configura pero sí marca el producto de transferencia
//   P  productos por extensión sin IDs: .com, .net y .mx por SKU, nunca .org
//   C  compras reales como invitada por la Store API: dominio nuevo (comprobado en Namecheap antes de pagar), plan sin
//      dominio rechazado, «Uno que ya tengo», transferencia con EPP (cifrado en el pedido, fuera de notas, de la REST v3 y
//      de la URL) y sin EPP rechazada, dominio ocupado rechazado
//   A  página del editor atómico con el formulario e-form, [resultado_dominio] y [digitalisimo_domain_search]: el HTML y,
//      con Chrome, la consulta real desde el navegador
//   N  carrito y pago CLÁSICOS estilo registrador (2026-11-27): un plan por compra sin reemplazar (?add-to-cart=…&variation_id=…),
//      «Dominio: x (nuevo, en tu carrito)» con «Cambiar», «Renovación: $X/año» con IVA, datos del titular y su validación al
//      pagar, sin el aviso rojo repetido, y el botón «Pagar con Mercado Pago»
//   B  el buscador estilo registrador ([digitalisimo_buscador_dominios]): su REST consulta todo en UNA llamada; el carrito
//      vacío de bloques lo lleva dentro de su bloque y, con Chrome, agregar desde ahí actualiza el carrito real sin barra
//      fija encima; con artículos no se pinta
// Escribe <dir>/result.txt y result.json; sale 1 si algo falla. Uso: node run.mjs <puerto> <host> <dir>
import http from 'node:http';
import { appendFileSync, existsSync, readFileSync, readdirSync, writeFileSync } from 'node:fs';
import { homedir } from 'node:os';
import { pathToFileURL } from 'node:url';

const [port, host, dir] = process.argv.slice(2);
const token = readFileSync(`${dir}/probe/token.txt`, 'utf8').trim();
const secrets = () => JSON.parse(readFileSync(`${dir}/probe/secrets.json`, 'utf8'));
const results = [];
let failures = 0;
let section = '';
const log = (line) => { appendFileSync(`${dir}/result.txt`, `${line}\n`); console.log(line); };
const check = (ok, what, detail = '') => {
  results.push({ section, what, ok: !!ok, detail: ok ? '' : String(detail).slice(0, 800) });
  if (ok) log(`ok · ${what}`); else { failures++; log(`FALLA · ${what}${detail ? ` · ${String(detail).slice(0, 800)}` : ''}`); }
  return !!ok;
};
const start = (name) => { section = name; log(`== ${name}`); };

function request(method, path, { headers = {}, body } = {}) {
  return new Promise((resolve, reject) => {
    const data = body === undefined ? undefined : JSON.stringify(body);
    const all = { Host: host, ...headers };
    if (data !== undefined) { all['Content-Type'] = 'application/json'; all['Content-Length'] = Buffer.byteLength(data); }
    const req = http.request({ host: '127.0.0.1', port: Number(port), method, path, headers: all, timeout: 600_000 }, (res) => {
      const chunks = [];
      res.on('data', (c) => chunks.push(c));
      res.on('end', () => { const text = Buffer.concat(chunks).toString('utf8'); let json = null; try { json = JSON.parse(text); } catch {} resolve({ status: res.statusCode, headers: res.headers, text, json }); });
    });
    req.on('error', reject);
    req.on('timeout', () => req.destroy(new Error(`tiempo agotado en ${method} ${path}`)));
    if (data !== undefined) req.write(data);
    req.end();
  });
}
const probe = async (step, args = {}) => {
  const res = await request('GET', `/?${new URLSearchParams({ digi_hc: step, token, ...args })}`);
  if (res.status !== 200 || !res.json) throw new Error(`sonda ${step}: HTTP ${res.status} ${res.text.slice(0, 400)}`);
  return res.json;
};

class Client {
  constructor(user) { this.user = user; this.id = 0; this.session = ''; this.names = {}; }
  auth() { return `Basic ${Buffer.from(`${this.user}:${secrets()[`password:${this.user}`]}`).toString('base64')}`; }
  post(payload) {
    const headers = { Authorization: this.auth(), Accept: 'application/json, text/event-stream', 'MCP-Protocol-Version': '2025-06-18' };
    if (this.session) headers['Mcp-Session-Id'] = this.session;
    return request('POST', `/?rest_route=${encodeURIComponent('/elementor/mcp')}`, { headers, body: payload });
  }
  async rpc(method, params = {}) { const res = await this.post({ jsonrpc: '2.0', id: ++this.id, method, params }); if (!res.json) throw new Error(`${method}: HTTP ${res.status} ${res.text.slice(0, 300)}`); return res; }
  async init() {
    const res = await this.rpc('initialize', { protocolVersion: '2025-06-18', capabilities: {}, clientInfo: { name: 'digi-hosting-e2e', version: '1.0.0' } });
    this.session = res.headers['mcp-session-id'] || '';
    await this.post({ jsonrpc: '2.0', method: 'notifications/initialized' });
  }
  async tools() { const res = await this.rpc('tools/list', {}); const tools = res.json?.result?.tools || []; tools.forEach((t) => { this.names[t.name] = t.name; }); return tools.map((t) => t.name); }
  async call(name, args) {
    const res = await this.rpc('tools/call', { name, arguments: args });
    const result = res.json?.result; const error = res.json?.error;
    const text = (result?.content || []).map((c) => c.text || '').join('\n');
    let data = result?.structuredContent; if (!data && text) { try { data = JSON.parse(text); } catch { data = null; } }
    return { isError: !!(result?.isError || error), text: error ? JSON.stringify(error) : text, data: data || {} };
  }
}

/** Una compra como invitada por la Store API: líneas { id, body, query }, checkout con cheque. */
async function buy(lines) {
  const cart = await request('GET', '/?rest_route=/wc/store/v1/cart');
  const h = { Nonce: cart.headers.nonce, 'Cart-Token': cart.headers['cart-token'] };
  if (!h.Nonce || !h['Cart-Token']) throw new Error(`Store API sin Nonce/Cart-Token: ${cart.status}`);
  const added = [];
  for (const l of lines) {
    const q = l.query ? `&${new URLSearchParams(l.query)}` : '';
    const r = await request('POST', `/?rest_route=/wc/store/v1/cart/add-item${q}`, { headers: h, body: { id: l.id, quantity: 1, ...(l.body || {}) } });
    added.push(r);
    if (r.status !== 201 && r.status !== 200) return { added, addError: r };
  }
  const address = { first_name: 'Ana', last_name: 'López', company: '', address_1: 'Av. Juárez 100', address_2: '', city: 'Guadalajara', state: 'JA', postcode: '44100', country: 'MX', email: 'ana@cliente.test', phone: '33 1234 5678' };
  const co = await request('POST', '/?rest_route=/wc/store/v1/checkout', { headers: h, body: { billing_address: address, shipping_address: address, payment_method: 'cheque' } });
  return { added, checkout: co, order: co.json?.order_id || 0, cart: added.at(-1) };
}
const message = (r) => JSON.stringify(r?.json || r?.text || '').slice(0, 600);

try {
  start('Tienda');
  const store = await probe('store');
  const P = store.products;
  check(store.gateways.includes('cheque'), `Tienda en MXN con cheque · WooCommerce ${store.woocommerce}`);

  start('MCP: digitalisimo-hosting-settings y digitalisimo-hosting-domain-product');
  const admin = new Client('admin');
  await admin.init();
  const tools = await admin.tools();
  check(tools.includes('digitalisimo-hosting-settings') && tools.includes('digitalisimo-hosting-domain-product'), 'El MCP del sitio ofrece digitalisimo-hosting-settings y digitalisimo-hosting-domain-product', tools.join(', '));
  let r = await admin.call('digitalisimo-hosting-settings', { action: 'get' });
  const S = secrets();
  const leaked = [S.namecheap, S.webuzo, S.banxico, S.nc_user, '203.0.113.5'].filter((v) => r.text.includes(v));
  check(!r.isError && !leaked.length && r.data.secrets_set?.api_key === true && r.data.namecheap?.configured === true, 'get: todos los ajustes, sin ningún secreto (sólo si están puestos)', leaked.length ? `fuga: ${leaked.length}` : r.text.slice(0, 300));
  const doms = Object.fromEntries((r.data.domains || []).map((d) => [d.tld + '/' + d.kind, d.product_id]));
  check(doms['.com/register'] === P.com && doms['.net/register'] === P.net && doms['.mx/register'] === P.mx && !doms['.org/register'] && !r.text.includes('|') && r.data.settings?.domain_products === undefined, 'get: la tienda vieja (lista de fábrica con .org y SKU) quedó migrada: .com, .net y .mx detectados, sin «|» ni IDs en los ajustes', JSON.stringify(r.data.domains));
  check((r.data.hosting_products || []).some((h) => h.product_id === P.plan && h.plan === 'digitalisimo_starter' && h.period === 'Anual'), 'get: el plan (antes por la categoría de hosting) quedó detectado como hosting anual', JSON.stringify(r.data.hosting_products));
  let opt = await probe('option', { plan: P.plan });
  // Desde la revisión crítica (c09ef045) las claves viejas quedan tal cual en los ajustes (volver a una versión anterior no
  // pierde nada); el código nuevo no las lee y el MCP no las muestra (comprobado arriba en «get»).
  check(opt.migrated?.settings && opt.migrated?.products && opt.plan_kind === 'hosting' && opt.resolved?.['.com'] === P.com && !opt.resolved?.['.org'], 'La migración corrió una vez al actualizar: lo viejo queda de respaldo y lo detectado manda (sin .org)', JSON.stringify(opt));
  r = await admin.call('digitalisimo-hosting-settings', { action: 'update', data: { ask_domain: true, require_domain_hosting: true, registrar_by_tld: { '.mx': 'namecheap' } } });
  opt = await probe('option');
  check(!r.isError && opt.same_account && opt.registrar_by_tld?.['.mx'] === 'namecheap' && String(opt.ask_domain) === '1' && String(opt.provision_enabled) === '0', 'update combina: guarda lo enviado y la cuenta, las claves y lo demás siguen igual', JSON.stringify(opt) + r.text.slice(0, 200));
  check(Array.isArray(r.data.changed) && r.data.changed.includes('require_domain_hosting') && r.data.settings?.require_domain_hosting === true, 'update devuelve el valor resultante', r.text.slice(0, 300));
  r = await admin.call('digitalisimo-hosting-settings', { action: 'update', data: { domain_products: '.com|1' } });
  check(r.isError && r.text.includes('Ya no existe'), 'update: «domain_products» (IDs con «|») ya no existe y lo explica', r.text.slice(0, 200));
  r = await admin.call('digitalisimo-hosting-settings', { action: 'update', data: { api_key: 'ROBADA-123456', simplify_checkout: true } });
  opt = await probe('option');
  check(r.isError && opt.same_account && !r.text.includes('ROBADA'), 'La cuenta de Namecheap no se escribe por MCP y no se guarda nada del lote', r.text.slice(0, 300));
  r = await admin.call('digitalisimo-hosting-settings', { action: 'update', data: { pricing_fee: 0, pricing_min_margin: 0 } });
  check(r.isError, 'Los porcentajes del freno de pérdida no se cambian por MCP', r.text.slice(0, 200));
  r = await admin.call('digitalisimo-hosting-settings', { action: 'update', data: { provision_enabled: true } });
  check(r.isError && String((await probe('option')).provision_enabled) === '0', 'La venta automática no se enciende por MCP');
  const manager = new Client('lectora');
  await manager.init();
  const mtools = await manager.tools();
  r = await manager.call('digitalisimo-hosting-settings', { action: 'update', data: { ask_domain: false } });
  check(r.isError && String((await probe('option')).ask_domain) === '1', 'Una gerente de tienda (sin manage_options) no cambia los ajustes de Hosting', mtools.join(', ') + ' · ' + r.text.slice(0, 200));
  r = await manager.call('digitalisimo-hosting-domain-product', { action: 'mark', product_id: P.transfer, kind: 'transfer' });
  check(!r.isError && r.data.product?.kind === 'transfer', 'Con manage_woocommerce marca el producto de transferencia', r.text.slice(0, 300));
  r = await admin.call('digitalisimo-hosting-settings', { action: 'log' });
  check(!r.isError && r.data.total >= 4 && !r.text.includes('ROBADA') && !r.text.includes('.com|'), 'La bitácora anota las escrituras sin valores', r.text.slice(0, 300));

  start('Productos por extensión');
  opt = await probe('option');
  check(JSON.stringify(opt.resolved) === JSON.stringify({ '.com': P.com, '.net': P.net, '.mx': P.mx }), 'Sin IDs: .com, .net y .mx (marcados por la migración desde su SKU); el producto .org no se vende', JSON.stringify(opt.resolved));

  start('Editor de producto (WooCommerce de verdad)');
  const ed = await probe('editor');
  check(/<a href="#digitalisimo_hosting_data"[^>]*><span>DIGITALÍSIMO Hosting<\/span><\/a>/.test(ed.box) && ed.box.includes('id="digitalisimo_hosting_data"') && /<select id="dh-p\d+-tld" name="digitalisimo_hosting\[tld\]"/.test(ed.box) && !/name="digitalisimo_hosting\[tld\]"[^>]*type="text"/.test(ed.box), 'La caja «Datos del producto» tiene la pestaña «DIGITALÍSIMO Hosting» con la extensión en un desplegable', ed.box.slice(0, 200));
  check(ed.box.includes('<option value=".lat">.lat</option>') && ed.box.includes('<option value=".com">.com</option>') && ed.box.includes('type="search"'), 'El desplegable trae las extensiones de los registradores, con buscador', '');
  check(ed.variation.includes('esta variación es…') && ed.variation.includes('name="digitalisimo_hosting_var[0][type]"') && ed.variation.includes('<option value="1">Mensual</option>'), 'Cada variación tiene su bloque con el periodo de cobro', ed.variation.slice(0, 200));
  check(ed.map['.lat'] === ed.ids.lat && ed.kind_lat === 'register', 'Guardado por WooCommerce: el producto simple queda como Dominio .lat y se detecta', JSON.stringify(ed.map));
  const per = Object.values(ed.periods).map((p) => p.join(':')).sort();
  check(JSON.stringify(per) === JSON.stringify(['digitalisimo_starter:1', 'digitalisimo_starter:12', 'digitalisimo_starter:36']), 'Guardado por WooCommerce: el plan variable es Hosting y cada variación tiene su periodo (mensual, anual y trianual)', JSON.stringify(ed.periods) + JSON.stringify(ed.errors));
  check(!/<textarea[^>]*name="hosting\[/.test(ed.settings) && !ed.settings.includes('hosting[domain_products]') && ed.settings.includes('name="hosting[registrar_by_tld][.lat]"') && ed.settings.includes('data-dh-order'), 'Los ajustes de Hosting: sin campos de IDs ni «|»; una fila por extensión detectada (también .lat) y el orden ordenable', '');

  start('Compras como invitada (Store API)');
  let b = await buy([{ id: P.com, query: { domain_name: 'nuevonegocio.com' } }, { id: P.plan }]);
  let calls = (await probe('calls')).calls;
  const checks = calls.filter((c) => c.cmd === 'namecheap.domains.check' && c.fields.DomainList === 'nuevonegocio.com');
  check(b.order && checks.length >= 1 && checks.every((c) => c.key_ok && !c.key_in_url) && checks.some((c) => !/checkout/.test(c.uri)), 'Dominio nuevo: comprobado en Namecheap antes de pagar (al añadirlo), con la clave en el cuerpo', message(b.checkout));
  let s = await probe('state', { id: b.order });
  check(s.customer === 0 && s.items.some((i) => i.product === P.com && i.meta.Dominio === 'nuevonegocio.com'), 'El pedido de invitada lleva el dominio en su línea («Dominio»)', JSON.stringify(s.items));
  b = await buy([{ id: P.plan }]);
  check(!b.order && /Elige el dominio de tu plan/.test(message(b.checkout)), 'Un plan sin dominio no se paga: pide «Dominio nuevo» o «Uno que ya tengo»', message(b.checkout));
  b = await buy([{ id: P.plan, body: { digitalisimo_domain_mode: 'new', digitalisimo_domain: 'miempresa.com' } }]);
  check(!b.order && /Elige el dominio de tu plan/.test(message(b.checkout)), '«Dominio nuevo» con texto en el campo de «ya tengo»: se ignora y sigue pidiendo el dominio', message(b.checkout));
  b = await buy([{ id: P.plan, body: { digitalisimo_domain_mode: 'own', digitalisimo_domain: 'MiEmpresa.com' } }]);
  s = b.order ? await probe('state', { id: b.order }) : { items: [] };
  check(b.order && s.items.length === 1 && s.items[0].meta.Dominio === 'miempresa.com', '«Uno que ya tengo»: el nombre exacto queda en la línea del plan y se paga sin producto de dominio (con «Exigir dominio y hosting juntos»)', message(b.checkout) + JSON.stringify(s.items));
  b = await buy([{ id: P.com, query: { domain_name: 'ocupado.com' } }]);
  check(b.addError && /ya está registrado/.test(message(b.addError)), 'Un dominio ocupado no entra al carrito', message(b.addError));
  b = await buy([{ id: P.transfer, body: { digitalisimo_domain: 'ajeno.com' } }, { id: P.plan }]);
  check(!b.order && /EPP/.test(message(b.checkout)), 'Transferencia sin código EPP: no se paga', message(b.checkout));
  b = await buy([{ id: P.transfer, body: { digitalisimo_domain: 'ajeno.com' }, query: { digitalisimo_epp: 'EN-LA-URL-1234' } }, { id: P.plan }]);
  check(!b.order && /EPP/.test(message(b.checkout)), 'Un EPP en la URL se ignora (el carrito lo sigue pidiendo)', message(b.checkout));
  b = await buy([{ id: P.transfer, body: { digitalisimo_domain: 'ajeno.mx', digitalisimo_epp: S.epp } }]);
  check(b.addError && /no se pueden transferir/.test(message(b.addError)), 'Una extensión que Namecheap no transfiere por la API no entra', message(b.addError));
  b = await buy([{ id: P.transfer, body: { digitalisimo_domain: 'ajeno.lat', digitalisimo_epp: S.epp } }]);
  check(b.addError && /no se transfieren aquí/.test(message(b.addError)), 'Transferencia de una extensión sin producto de registro (.lat): no se vende', message(b.addError));
  b = await buy([{ id: P.transfer, body: { digitalisimo_domain: 'ajeno.net', digitalisimo_epp: S.epp } }]);
  check(b.addError && /a este precio/.test(message(b.addError)) && !/USD/.test(message(b.addError)), 'Transferencia cuyo costo en Namecheap no deja el margen mínimo: no se vende', message(b.addError));
  b = await buy([{ id: P.transfer, body: { digitalisimo_domain: 'ajeno.com', digitalisimo_epp: S.epp } }, { id: P.plan }]);
  check(b.order && !b.cart.text.includes(S.epp) && !b.checkout.text.includes(S.epp), 'Transferencia con dominio y EPP: se paga; el EPP no vuelve en el carrito ni en el checkout', message(b.checkout));
  s = await probe('state', { id: b.order });
  check(s.epp_ok === true && s.meta_keys.includes('_digitalisimo_epp') && !JSON.stringify(s.items).includes(S.epp) && !JSON.stringify(s.items).toLowerCase().includes('epp'), 'El EPP se guarda cifrado en el pedido (descifra al del ensayo) y nunca en la línea', JSON.stringify(s.items));
  check(s.rest_status === 200 && !s.rest_meta_keys.includes('_digitalisimo_epp') && !s.rest_json.includes(S.epp), 'La REST v3 de pedidos no devuelve el EPP, ni cifrado', s.rest_meta_keys.join(','));
  check(!s.notes.join('\n').includes(S.epp), 'Las notas del pedido no llevan el EPP');
  calls = (await probe('calls')).calls;
  check(calls.some((c) => c.cmd === 'namecheap.domains.getTldList') && !JSON.stringify(calls).includes(S.epp), 'La transferencia se comprueba con getTldList y el EPP nunca viaja a Namecheap al validar');

  start('Página del editor atómico');
  const page = await probe('page');
  check(page.atomic && page.atomic_form, 'Editor atómico y formulario atómico activos', JSON.stringify(page));
  const html = (await request('GET', `/?page_id=${page.id}`)).text;
  writeFileSync(`${dir}/atomic-page.html`, html);
  const config = (html.match(/var digitalisimoHosting = (\{.*?\});/) || [])[1] || '';
  check(/data-element_type="e-form"/.test(html) && /name="?dominio"?/.test(html), 'La página pinta el formulario atómico (e-form) con el campo «dominio»');
  check(html.includes('class="digitalisimo-domain-search"') && !/<form[^>]*digitalisimo-domain-search/.test(html) && html.includes('digitalisimo-hosting-result'), '[digitalisimo_domain_search] (un <div>) y [resultado_dominio] se pintan en la página atómica');
  check(/domain-form\.js/.test(html) && config.includes('.com') && config.includes('.net') && config.includes('.mx') && !config.includes('.org'), 'El script y su configuración con .com, .net y .mx (sin .org)', config.slice(0, 300));
  const options = [...html.matchAll(/<option value="([^"]+)"/g)].map((m) => m[1]);
  check(JSON.stringify(options) === '[".com",".net",".mx"]', `El buscador ofrece .com, .net y .mx (${options})`);

  // Con Chrome: la consulta real desde el navegador en la página atómica.
  const chrome = process.env.CHROME_PATH || '/usr/bin/google-chrome';
  const npx = `${homedir()}/.npm/_npx`;
  const found = existsSync(npx) ? readdirSync(npx).map((d) => `${npx}/${d}/node_modules/puppeteer-core`).find((d) => existsSync(d + '/package.json')) : '';
  const pptrDir = process.env.PUPPETEER_PATH ? process.env.PUPPETEER_PATH.replace(/\/$/, '') + '/puppeteer-core' : found || '';
  const entry = ['/lib/puppeteer/puppeteer-core.js', '/lib/esm/puppeteer/puppeteer-core.js'].map((f) => pptrDir + f).find((f) => existsSync(f));
  if (!existsSync(chrome) || !entry) log(`AVISO: sin Chrome o puppeteer-core se salta la parte del navegador (${chrome}, ${pptrDir})`);
  else {
    const { default: puppeteer } = await import(pathToFileURL(entry).href);
    const browser = await puppeteer.launch({ executablePath: chrome, headless: true, args: ['--no-sandbox', '--disable-gpu', `--host-resolver-rules=MAP ${host.split(':')[0]} 127.0.0.1`] });
    try {
      const tab = await browser.newPage();
      // Playground atiende con un solo proceso: la página y sus recursos llegan de uno en uno.
      tab.setDefaultTimeout(180000); tab.setDefaultNavigationTimeout(180000);
      const errors = []; tab.on('pageerror', (e) => errors.push(e.message));
      await tab.goto(`http://${host}/?page_id=${page.id}`, { waitUntil: 'load' });
      await tab.waitForFunction(() => window.digitalisimoHosting && document.querySelector('form[data-element_type="e-form"] input[name="dominio"]'));
      await tab.type('form[data-element_type="e-form"] input[name="dominio"]', 'minegocio');
      await tab.click('form[data-element_type="e-form"] button[type="submit"], form[data-element_type="e-form"] [type="submit"]');
      await tab.waitForFunction(() => document.querySelectorAll('.digitalisimo-hosting-result .digitalisimo-hosting-option').length === 3, { timeout: 180000 });
      const rows = await tab.$$eval('.digitalisimo-hosting-result .digitalisimo-hosting-option', (ps) => ps.map((p) => p.textContent));
      check(rows.length === 3 && rows.every((t) => /disponible/.test(t)) && rows.some((t) => t.includes('minegocio.net')) && !rows.some((t) => t.includes('.org')), `Chrome: el formulario atómico consulta .com, .net y .mx en la REST real y no se envía (${rows.join(' | ')})`);
      const link = await tab.$eval('.digitalisimo-hosting-result a', (a) => a.href);
      check(/add-to-cart=\d+/.test(link) && /domain_name=minegocio\.com/.test(link), `Chrome: «Registrar» lleva al carrito con el dominio (${link})`);
      await tab.type('.digitalisimo-domain-search input[name="domain"]', 'ocupado');
      await tab.select('.digitalisimo-domain-search select', '.com');
      await tab.click('.digitalisimo-domain-search button');
      await tab.waitForFunction(() => /no está disponible/.test(document.querySelector('.digitalisimo-domain-search .digitalisimo-domain-result')?.textContent || ''), { timeout: 180000 });
      check(true, 'Chrome: [digitalisimo_domain_search] consulta en la página atómica');
      check(!errors.length, `Chrome: sin errores de JavaScript${errors.length ? ': ' + errors.join(' | ') : ''}`);
    } finally { await browser.close(); }
  }

  start('Buscador estilo registrador y carrito de bloques');
  const fp = await probe('finder_page');
  check(fp.block_cart, 'La página del carrito usa el bloque de carrito de WooCommerce', JSON.stringify(fp));
  const fhtml = (await request('GET', `/?page_id=${fp.id}`)).text;
  const fconf = JSON.parse((fhtml.match(/window\.digitalisimoFinder=(\{.*?\});/) || [])[1] || '{}');
  check(fhtml.includes('data-digitalisimo-finder') && /finder\.js/.test(fhtml) && fconf.nonce && fconf.store, '[digitalisimo_buscador_dominios] pinta el buscador con su script y su configuración', JSON.stringify(fconf).slice(0, 200));
  const before = (await probe('calls')).calls.length;
  const fr = await request('POST', '/?rest_route=/digitalisimo-hosting/v1/finder', { headers: { 'X-Digitalisimo-Finder': '1' }, body: { q: 'buscadorreal', nonce: fconf.nonce } });
  const fcalls = (await probe('calls')).calls.slice(before).filter((c) => c.cmd === 'namecheap.domains.check');
  check(fr.status === 200 && fr.json?.main?.domain === 'buscadorreal.com' && fr.json.rows.length >= 2 && fcalls.length === 1 && fcalls[0].fields.DomainList.split(',').length >= 3, 'La REST del buscador consulta todas las extensiones en UNA llamada a Namecheap', message(fr) + JSON.stringify(fcalls.map((c) => c.fields.DomainList)));
  const emptyCart = (await request('GET', `/?page_id=${fp.cart}`)).text;
  writeFileSync(`${dir}/cart-empty.html`, emptyCart);
  check(/wp-block-woocommerce-empty-cart-block[\s\S]*digitalisimo-finder-empty-cart/.test(emptyCart), 'Carrito vacío (bloques): el buscador va dentro del bloque «carrito vacío»');
  // Con artículos (en el navegador, con su sesión), WooCommerce pinta igual el bloque vacío: el buscador ya no va.
  if (existsSync(chrome) && entry) {
    const { default: puppeteer } = await import(pathToFileURL(entry).href);
    const browser = await puppeteer.launch({ executablePath: chrome, headless: true, args: ['--no-sandbox', '--disable-gpu', `--host-resolver-rules=MAP ${host.split(':')[0]} 127.0.0.1`] });
    try {
      const tab = await browser.newPage();
      await tab.setViewport({ width: 375, height: 800, isMobile: true });
      tab.setDefaultTimeout(180000); tab.setDefaultNavigationTimeout(180000);
      const errors = []; tab.on('pageerror', (e) => errors.push(e.message));
      await tab.goto(`http://${host}/?page_id=${fp.cart}`, { waitUntil: 'load' });
      await tab.waitForSelector('.wp-block-woocommerce-empty-cart-block .digitalisimo-finder input[name="dominio"]', { visible: true });
      check(true, 'Chrome: el carrito vacío de bloques muestra el buscador');
      await tab.type('.digitalisimo-finder input[name="dominio"]', 'desdecarrito');
      await tab.click('.digitalisimo-finder__submit');
      await tab.waitForSelector('.digitalisimo-finder__main .digitalisimo-finder__add');
      await tab.click('.digitalisimo-finder__main .digitalisimo-finder__add');
      // Al agregar, el carrito de bloques se vuelve a pintar (el bloque «vacío», con el buscador, desaparece): se espera
      // el carrito lleno con el dominio o un aviso del buscador.
      await tab.waitForFunction(() => /desdecarrito\.com/.test(document.querySelector('.wp-block-woocommerce-filled-cart-block')?.textContent || '') || /No se pudo|Busca primero|Intenta/.test(document.querySelector('.digitalisimo-finder__status')?.textContent || ''), { timeout: 180000 }).catch(() => {});
      const filled = await tab.evaluate(() => /desdecarrito\.com/.test(document.querySelector('.wp-block-woocommerce-filled-cart-block')?.textContent || ''));
      const said = await tab.evaluate(() => document.querySelector('.digitalisimo-finder__status')?.textContent || '(sin buscador en pantalla)');
      writeFileSync(`${dir}/cart-after-add.html`, await tab.content());
      check(filled, 'Chrome: al agregar desde el carrito vacío, el carrito de bloques se actualiza solo (evento wc-blocks_added_to_cart) y muestra el dominio', said);
      check(!(await tab.$('.digitalisimo-finder-cartbar:not([hidden])')), 'Chrome: en la página del carrito no aparece la barra fija encima del carrito real');
      await tab.goto(`http://${host}/?page_id=${fp.cart}`, { waitUntil: 'load' });
      await tab.waitForFunction(() => /desdecarrito\.com/.test(document.querySelector('.wp-block-woocommerce-filled-cart-block')?.textContent || ''));
      check(!(await tab.$('.digitalisimo-finder-empty-cart')) && !(await tab.$('.digitalisimo-finder-cartbar:not([hidden])')), 'Chrome: con artículos, el carrito no trae el buscador ni la barra');
      check(!errors.length, `Chrome: sin errores de JavaScript en el carrito${errors.length ? ': ' + errors.join(' | ') : ''}`);
    } finally { await browser.close(); }
  }

  // ── N. Carrito clásico estilo registrador (pendientes del propietario del 2026-11-27) ──────────────────────────────
  start('N  Carrito y pago clásicos estilo registrador (WooCommerce real)');
  {
  const N = await probe('carrito');
  globalThis.digiN = N; // la sección R usa los mismos productos
  check(N.kind_parent === '' && N.kind_anual === 'hosting' && N.gateways.includes('woo-mercado-pago-basic') && N.gateways.includes('cheque'), 'Plan variable marcado por variación (el producto sin tipo); cheque y Mercado Pago (de prueba) disponibles', JSON.stringify(N));
  const jar = new Map();
  const web = (method, path, form) => new Promise((resolve, reject) => {
    const headers = { Host: host, Cookie: [...jar].map(([k, v]) => `${k}=${v}`).join('; ') };
    const data = form ? new URLSearchParams(form).toString() : undefined;
    if (data !== undefined) { headers['Content-Type'] = 'application/x-www-form-urlencoded'; headers['Content-Length'] = Buffer.byteLength(data); }
    const req = http.request({ host: '127.0.0.1', port: Number(port), method, path, headers, timeout: 600_000 }, (res) => {
      const chunks = [];
      res.on('data', (c) => chunks.push(c));
      res.on('end', () => {
        for (const c of [].concat(res.headers['set-cookie'] || [])) { const kv = c.split(';')[0]; const i = kv.indexOf('='); const k = kv.slice(0, i); const v = kv.slice(i + 1); if (!v || v === 'deleted' || /expires=[^;]*1970/i.test(c)) jar.delete(k); else jar.set(k, v); }
        const text = Buffer.concat(chunks).toString('utf8'); let json = null; try { json = JSON.parse(text); } catch {}
        resolve({ status: res.statusCode, headers: res.headers, text, json });
      });
    });
    req.on('error', reject);
    req.on('timeout', () => req.destroy(new Error(`tiempo agotado en ${method} ${path}`)));
    if (data !== undefined) req.write(data);
    req.end();
  });
  const planRows = (html) => html.split('woocommerce-cart-form__cart-item').slice(1).map((seg) => seg.split('</tr>')[0]).filter((seg) => seg.includes('Plan Nube'));
  // 1. Un solo plan por compra, sin reemplazar: por enlace con la variación, como el botón de una landing.
  await web('GET', `/?add-to-cart=${N.parent}&variation_id=${N.mensual}&attribute_periodo=Mensual`);
  await web('GET', `/?add-to-cart=${N.parent}&variation_id=${N.anual}&attribute_periodo=Anual`);
  let page = await web('GET', `/?page_id=${N.cart}`);
  writeFileSync(`${dir}/n-cart-plan.html`, page.text);
  let rows = planRows(page.text);
  check(rows.length === 1 && rows[0].includes('Mensual') && !rows[0].includes('Anual'), '1. Por enlace (?add-to-cart=…&variation_id=…): el anual NO reemplaza al mensual; queda el que estaba', `${rows.length} líneas del plan`);
  check(page.text.includes('Ya tienes un plan en tu carrito. Cada plan se compra por separado con su dominio'), '1. Con el aviso «Ya tienes un plan en tu carrito. Cada plan se compra por separado con su dominio…»');
  check(rows.length === 1 && !/type="number"/.test(rows[0]), '1. El plan no deja cambiar su cantidad (se vende de a uno)', (rows[0] || '').match(/<input[^>]*qty[^>]*>/)?.[0] || '');
  // 6. El panel «Tu dominio» pide el dominio; sin el aviso rojo repetido.
  check(page.text.includes('digitalisimo-hosting-domain-panel') && !/Elige el dominio de tu plan/.test(page.text), '6. Plan sin dominio: el panel «Tu dominio» lo pide y no se repite el aviso rojo «Elige el dominio…»');
  // 4 y 2. El dominio nuevo: bajo el plan, el dominio con «Cambiar»; bajo el dominio, su renovación.
  await web('GET', `/?add-to-cart=${N.com}&domain_name=nuevoreal.com`);
  page = await web('GET', `/?page_id=${N.cart}`);
  writeFileSync(`${dir}/n-cart-domain.html`, page.text);
  rows = planRows(page.text);
  check(rows.length === 1 && rows[0].includes('nuevoreal.com (nuevo, en tu carrito)') && />Cambiar<\/a>/.test(rows[0]), '4. Bajo el plan: «Dominio: nuevoreal.com (nuevo, en tu carrito)» con «Cambiar»', (rows[0] || '').replace(/\s+/g, ' ').slice(0, 600));
  check(/Renovaci[^<]*<\/dt>\s*<dd[^>]*>\s*(<p>)?\$522\/año/.test(page.text), '2. Bajo el dominio: «Renovación: $522/año» (450 sin IVA + 16 %: el sitio muestra con IVA)', (page.text.match(/Renovaci[\s\S]{0,200}/) || [''])[0]);
  const href = ((rows[0] || '').match(/href="([^"]*dh_cambiar=[^"]*)"/) || [])[1] || '';
  const changePath = href.replace(/&amp;/g, '&').replace(/^https?:\/\/[^/]+/, '').replace(/#.*$/, '');
  page = changePath ? await web('GET', changePath) : { text: '' };
  check(page.text.includes('id="dh-dominio"') && page.text.includes('Ahora: nuevoreal.com.') && page.text.includes('digitalisimo-domain-search'), '4. «Cambiar» abre el panel «Tu dominio» de ese plan, con el buscador para elegir otro', changePath);
  // 5 y 7. El pago clásico.
  page = await web('GET', `/?page_id=${N.checkout}`);
  writeFileSync(`${dir}/n-checkout.html`, page.text);
  const has = (name) => new RegExp(`name="${name}"`).test(page.text);
  check(['billing_first_name', 'billing_last_name', 'billing_country', 'billing_address_1', 'billing_city', 'billing_state', 'billing_postcode', 'billing_phone', 'billing_email'].every(has) && !has('billing_company') && !has('order_comments'), '5. «Simplificar checkout» con un dominio nuevo (venta automática apagada): pide los datos del titular');
  const mpRadio = (page.text.match(/<input[^>]*value="woo-mercado-pago-basic"[^>]*>/) || [''])[0];
  const button = (page.text.match(/<button[^>]*id="place_order"[^>]*>[^<]*<\/button>/) || [''])[0];
  check(/data-order_button_text="Pagar con Mercado Pago"/.test(mpRadio) && button && !button.includes('Mercado Pago'), '7. Con cheque y Mercado Pago: el botón queda neutro y Mercado Pago lleva «Pagar con Mercado Pago» (WooCommerce lo pone al elegirlo)', `${mpRadio} · ${button}`);
  await probe('cheque', { on: 'no' });
  const only = await web('GET', `/?page_id=${N.checkout}`);
  const button2 = (only.text.match(/<button[^>]*id="place_order"[^>]*>[^<]*<\/button>/) || [''])[0];
  check(/>\s*Pagar con Mercado Pago\s*</.test(button2), '7. Con Mercado Pago como única forma de pago: «Pagar con Mercado Pago»', button2);
  await probe('cheque', { on: 'yes' });
  const nonce = (page.text.match(/name="woocommerce-process-checkout-nonce" value="([^"]+)"/) || [])[1] || '';
  const form = { billing_first_name: 'Ana', billing_last_name: 'López', billing_country: 'MX', billing_address_1: 'Av. Juárez 100', billing_city: 'Guadalajara', billing_state: 'JA', billing_postcode: '44100', billing_phone: '1234', billing_email: 'ana@cliente.test', payment_method: 'cheque', 'woocommerce-process-checkout-nonce': nonce, _wp_http_referer: `/?page_id=${N.checkout}` };
  let co = await web('POST', '/?wc-ajax=checkout', form);
  check(co.json?.result === 'failure' && /lada/.test(co.json?.messages || ''), '5. Al pagar: un teléfono sin lada no pasa («con lada»)', JSON.stringify(co.json || co.text).slice(0, 400));
  co = await web('POST', '/?wc-ajax=checkout', { ...form, billing_phone: '33 1234 5678' });
  const oid = Number(((co.json?.redirect || '').match(/order-received(?:=|\/)(\d+)/) || [])[1] || 0);
  check(co.json?.result === 'success' && oid, '5. Con los datos del titular completos se paga', JSON.stringify(co.json || co.text).slice(0, 400));
  if (oid) {
    const st = await probe('state', { id: oid });
    const dom = st.items.find((i) => i.meta.Dominio === 'nuevoreal.com');
    check(dom && dom.meta['Precio de renovación hoy'] === '$522/año', '2. En el pedido, la línea del dominio guarda «Precio de renovación hoy: $522/año» (con IVA, como lo muestra el sitio)', JSON.stringify(st.items));
  }
  }

  // ── R. Revisión crítica: B1 con pedidos reales, I2 y I3 por la Store API ────────────────────────────────────────
  start('R  Revisión crítica: re-precio seguro, pago de la Store API y datos del titular (WooCommerce real)');
  {
    const N = globalThis.digiN;
    const R = await probe('renov');
    check(R.normal?.lines?.[0] === 520 && R.normal?.total > 520, 'B1: un pedido de renovación pendiente sin pago iniciado se pone al día (450 → 520, con IVA en el total)', JSON.stringify(R.normal));
    check(R.pagado?.lines?.[0] === 450 && R.pagado?.status === 'processing', 'B1: un pedido que se pagó después de cargarlo no se re-precia (se relee de la base)', JSON.stringify(R.pagado));
    check(R.ficha?.lines?.[0] === 450 && (R.ficha?.notes || []).some((n) => /ya empezó a pagarlo/.test(n)), 'B1: un pedido con la ficha de Mercado Pago generada (pendiente con forma de pago) no se re-precia, con nota', JSON.stringify(R.ficha).slice(0, 400));
    // Segunda revisión: N1 con el pay_action real (términos sin marcar) y N3 con el pedido en la caché de la petición.
    check(R.intento_terminos && R.intento_terminos.method === '' && !R.intento_terminos.charged, 'N1: «Pagar» sin marcar los términos (pay_action real) no anota nada como cobrado', JSON.stringify(R.intento_terminos));
    check(R.intento?.lines?.[0] === 520 && R.intento?.status === 'on-hold' && R.intento?.cobrado === 520, 'N1: puesto al día a 520 y pagado con cheque: lo cobrado para el freno es 520, no el 450 del intento fallido', JSON.stringify(R.intento).slice(0, 500));
    check(R.cache?.lines?.[0] === 450 && (R.cache?.notes || []).some((n) => /ya empezó a pagarlo/.test(n)), `N3: con la forma de pago ya escrita en la base y el pedido viejo en la caché (${R.cache?.hpos ? 'HPOS' : 'tabla clásica'}), no se re-precia`, JSON.stringify(R.cache).slice(0, 500));
    const raw = (method, path, headers = {}, body) => request(method, path, { headers, body });
    const storeH = async () => { const c = await request('GET', '/?rest_route=/wc/store/v1/cart'); return { Nonce: c.headers.nonce, 'Cart-Token': c.headers['cart-token'] }; };
    const address = (over = {}) => ({ first_name: 'Ana', last_name: 'López', company: '', address_1: 'Av. Juárez 100', address_2: '', city: 'Guadalajara', state: 'JA', postcode: '44100', country: 'MX', email: 'ana@cliente.test', phone: '33 1234 5678', ...over });
    const payload = (over = {}) => ({ billing_address: address(over), shipping_address: address(over), payment_method: 'cheque' });
    const flat = (obj, prefix = '') => Object.entries(obj).flatMap(([k, v]) => (v && typeof v === 'object' ? flat(v, prefix ? `${prefix}[${k}]` : k) : [[prefix ? `${prefix}[${k}]` : k, String(v)]]));
    const plan = N.anual;
    // I2: un plan sin dominio no se paga por ningún camino de la Store API.
    let h = await storeH(); await raw('POST', '/?rest_route=/wc/store/v1/cart/add-item', h, { id: plan, quantity: 1 });
    let r = await raw('GET', `/?${new URLSearchParams([['rest_route', '/wc/store/v1/checkout'], ['_method', 'POST'], ...flat(payload())])}`, h);
    check(!r.json?.order_id && /Elige el dominio/.test(r.text), 'I2: GET …/checkout&_method=POST: no se paga sin dominio («Elige el dominio…»)', r.text.slice(0, 300));
    h = await storeH(); await raw('POST', '/?rest_route=/wc/store/v1/cart/add-item', h, { id: plan, quantity: 1 });
    r = await raw('GET', '/?rest_route=/wc/store/v1/checkout', { ...h, 'X-HTTP-Method-Override': 'POST' }, payload());
    check(!r.json?.order_id && /Elige el dominio/.test(r.text), 'I2: cabecera X-HTTP-Method-Override: POST: tampoco', r.text.slice(0, 300));
    h = await storeH(); await raw('POST', '/?rest_route=/wc/store/v1/cart/add-item', h, { id: plan, quantity: 1 });
    r = await raw('POST', '/?rest_route=/wc/store/v1/batch', h, { requests: [{ path: '/wc/store/v1/checkout', method: 'POST', headers: h, body: payload() }] });
    const br = r.json?.responses?.[0];
    check(!br?.body?.order_id && /Elige el dominio/.test(JSON.stringify(br?.body || r.json || r.text)), 'I2: un lote /batch con el pago dentro: tampoco', JSON.stringify(br || r.json || r.text).slice(0, 300));
    // I3: con un dominio nuevo, la Store API no deja pagar sin un teléfono del titular que sirva.
    for (const [label, over] of [['teléfono vacío', { phone: '' }], ['teléfono «1234»', { phone: '1234' }], ['teléfono «+52 1 33 1234 5678 9999»', { phone: '+52 1 33 1234 5678 9999' }]]) {
      h = await storeH();
      await raw('POST', `/?rest_route=/wc/store/v1/cart/add-item&domain_name=r${Math.random().toString(36).slice(2, 9)}.com`, h, { id: N.com, quantity: 1 });
      await raw('POST', '/?rest_route=/wc/store/v1/cart/add-item', h, { id: plan, quantity: 1 });
      r = await raw('POST', '/?rest_route=/wc/store/v1/checkout', h, payload(over));
      // El mensaje se lee del JSON ya decodificado: el texto crudo trae «tel\u00e9fono» escapado (segunda revisión, N6).
      check(!r.json?.order_id && r.status >= 400 && /tel[eé]fono/i.test(r.json?.message || ''), `I3: Store API con dominio nuevo y ${label}: no se paga`, `${r.status} ${r.json?.message || r.text.slice(0, 300)}`);
    }
    h = await storeH();
    await raw('POST', `/?rest_route=/wc/store/v1/cart/add-item&domain_name=r${Math.random().toString(36).slice(2, 9)}.com`, h, { id: N.com, quantity: 1 });
    await raw('POST', '/?rest_route=/wc/store/v1/cart/add-item', h, { id: plan, quantity: 1 });
    r = await raw('POST', '/?rest_route=/wc/store/v1/checkout', h, payload());
    check(r.json?.order_id, 'I3: con los datos del titular completos sí se paga', `${r.status} ${r.text.slice(0, 300)}`);
  }
} catch (e) {
  failures++;
  log(`FALLA · ${section} · ${e.stack || e}`);
}
writeFileSync(`${dir}/result.json`, JSON.stringify({ checks: results.length, failures, results }, null, 1));
log(failures ? `== ${failures} fallas` : `== todo bien (${results.length} comprobaciones)`);
process.exit(failures ? 1 : 0);
