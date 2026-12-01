// Ensayo de DIGITALÍSIMO Tienda contra el Playground que levantó store.sh (WooCommerce 11.2.1 real; transferencia,
// cheque —hace las veces de SPEI— y contra entrega de WooCommerce; nada sale del sitio):
//   S  estado: activo, módulos apagados de fábrica, compatibilidad declarada con HPOS y con el pago de bloques
//   R  encender el módulo y crear las reglas: contra entrega sólo en 64000–64999, cheque desde $5,000, tarifa fija sólo
//      en Nuevo León y sin envíos a Tijuana (22*)
//   B  pago de bloques (Store API): formas de pago y envíos en la CDMX y en Monterrey, cheque al llegar a $5,000, pedido
//      con contra entrega en Monterrey, contra entrega rechazada en la CDMX y destino bloqueado con su mensaje
//   C  pago clásico (shortcode): las formas de pago del fragmento de update_order_review y el destino bloqueado al pagar
//   A  escritorio: Digitalisimo → Tienda (módulos y reglas) y «Probar una compra»
//   X  convivencia: con el original simulado activo el módulo duerme; el cambio en un clic importa y lo desactiva
// Escribe <dir>/result.txt y result.json; sale 1 si algo falla. Uso: node run.mjs <puerto> <host> <dir>
import http from 'node:http';
import { appendFileSync, readFileSync, writeFileSync } from 'node:fs';

const [port, host, dir] = process.argv.slice(2);
const token = readFileSync(`${dir}/probe/token.txt`, 'utf8').trim();
const hposMode = readFileSync(`${dir}/probe/hpos.txt`, 'utf8').trim();
const results = [];
let failures = 0;
let section = '';
const log = (line) => { appendFileSync(`${dir}/result.txt`, `${line}\n`); console.log(line); };
const check = (ok, what, detail = '') => {
  results.push({ section, what, ok: !!ok, detail: ok ? '' : String(detail).slice(0, 800) });
  if (ok) log(`ok · ${what}`); else { failures++; log(`FALLA · ${what}${detail ? ` · ${String(detail).slice(0, 800)}` : ''}`); }
  return !!ok;
};
const start = (name) => { section = name; log(`== ${name} (HPOS ${hposMode})`); };

class Jar {
  constructor() { this.cookies = {}; this.cartToken = ''; this.nonce = ''; }
  header() { return Object.entries(this.cookies).map(([k, v]) => `${k}=${v}`).join('; '); }
  take(res) {
    for (const c of [].concat(res.headers['set-cookie'] || [])) { const [pair] = c.split(';'); const i = pair.indexOf('='); const k = pair.slice(0, i).trim(); const v = pair.slice(i + 1).trim(); if (/deleted|^$/.test(v)) delete this.cookies[k]; else this.cookies[k] = v; }
    if (res.headers['cart-token']) this.cartToken = res.headers['cart-token'];
    if (res.headers.nonce) this.nonce = res.headers.nonce;
  }
}
function request(method, path, { jar, headers = {}, body, form } = {}) {
  return new Promise((resolve, reject) => {
    let data;
    const all = { Host: host, ...headers };
    if (form) { data = new URLSearchParams(form).toString(); all['Content-Type'] = 'application/x-www-form-urlencoded'; }
    else if (body !== undefined) { data = JSON.stringify(body); all['Content-Type'] = 'application/json'; }
    if (data !== undefined) all['Content-Length'] = Buffer.byteLength(data);
    if (jar) {
      if (Object.keys(jar.cookies).length) all.Cookie = jar.header();
      if (jar.cartToken) all['Cart-Token'] = jar.cartToken;
      if (jar.nonce) all.Nonce = jar.nonce;
    }
    const req = http.request({ host: '127.0.0.1', port: Number(port), method, path, headers: all, timeout: 600_000 }, (res) => {
      const chunks = [];
      res.on('data', (c) => chunks.push(c));
      res.on('end', () => { if (jar) jar.take(res); const text = Buffer.concat(chunks).toString('utf8'); let json = null; try { json = JSON.parse(text); } catch {} resolve({ status: res.statusCode, headers: res.headers, text, json }); });
    });
    req.on('error', reject);
    req.on('timeout', () => req.destroy(new Error('timeout')));
    if (data !== undefined) req.write(data);
    req.end();
  });
}
const probe = async (step, params = {}) => {
  const qs = new URLSearchParams({ digi_store: step, token, ...params }).toString();
  const r = await request('GET', `/?${qs}`);
  return r.json ?? { error: `sin JSON (${r.status}): ${r.text.slice(0, 300)}` };
};
const store = (route, jar, method = 'GET', body) => request(method, `/?rest_route=${encodeURIComponent(`/wc/store/v1/${route}`)}`, { jar, body });
const address = (postcode, state, extra = {}) => ({ first_name: 'Ana', last_name: 'Prueba', address_1: 'Calle 1', city: 'Ciudad', state, postcode, country: 'MX', email: 'ana@example.test', phone: '8100000000', ...extra });
const rates = (cart) => (cart?.shipping_rates?.[0]?.shipping_rates || []).map((r) => r.rate_id);
const newCart = async (product, quantity = 1) => {
  const jar = new Jar();
  await store('cart', jar);
  const add = await store('cart/add-item', jar, 'POST', { id: product, quantity });
  return { jar, add };
};
const setCustomer = (jar, postcode, state) => store('cart/update-customer', jar, 'POST', { billing_address: address(postcode, state), shipping_address: address(postcode, state) });

try {
  start('S · estado');
  const s0 = await probe('state');
  check(s0.active && '1.0.0' === s0.version, 'DIGITALÍSIMO Tienda activo con WooCommerce real', JSON.stringify(s0));
  check(Array.isArray(s0.enabled) && 0 === s0.enabled.length && 'off' === s0.state, 'Todos los módulos apagados de fábrica', JSON.stringify(s0));
  check(s0.compatible?.hpos === true && s0.compatible?.blocks === true, 'Compatibilidad declarada con HPOS y con el pago de bloques', JSON.stringify(s0.compatible));
  check(('on' === hposMode) === s0.hpos, `HPOS ${hposMode}`, JSON.stringify(s0));
  const seed = await probe('seed');
  check(seed.product > 0 && seed.flat && seed.checkout_url, 'Tienda de prueba: producto, zona México y páginas clásicas', JSON.stringify(seed));
  // Sin reglas (módulo apagado) contra entrega se ve en la CDMX.
  let c = await newCart(seed.product);
  let cart = (await setCustomer(c.jar, '06600', 'DF')).json;
  check(cart?.payment_methods?.includes('cod') && rates(cart).includes(seed.flat), 'Con el módulo apagado no cambia nada: contra entrega y tarifa fija en la CDMX', JSON.stringify(cart?.payment_methods));

  start('R · reglas');
  const on = await probe('rules');
  check(on.enabled?.ok && 'on' === on.enabled.state, 'Módulo de reglas encendido', JSON.stringify(on));
  const made = await probe('create_rules');
  check(4 === (made.created || []).filter((r) => r?.ok).length, 'Cuatro reglas creadas por la API del MCP', JSON.stringify(made).slice(0, 600));

  start('B · pago de bloques (Store API)');
  c = await newCart(seed.product);
  check(201 === c.add.status || 200 === c.add.status, 'Producto en el carrito', c.add.text.slice(0, 300));
  cart = (await setCustomer(c.jar, '06600', 'DF')).json;
  check(Array.isArray(cart?.payment_methods) && !cart.payment_methods.includes('cod') && !cart.payment_methods.includes('cheque') && cart.payment_methods.includes('bacs'), 'CDMX, $1,000: sin contra entrega ni cheque; con transferencia', JSON.stringify(cart?.payment_methods));
  check(!rates(cart).includes(seed.flat) && rates(cart).includes(seed.pickup), 'CDMX: sin tarifa fija (sólo Nuevo León); recoger en tienda sí', JSON.stringify(rates(cart)));
  cart = (await setCustomer(c.jar, '64000', 'NL')).json;
  check(cart?.payment_methods?.includes('cod') && !cart.payment_methods.includes('cheque'), 'Monterrey 64000, $1,000: contra entrega visible; cheque no', JSON.stringify(cart?.payment_methods));
  check(rates(cart).includes(seed.flat), 'Nuevo León: tarifa fija visible', JSON.stringify(rates(cart)));
  const items = cart?.items || [];
  await store('cart/update-item', c.jar, 'POST', { key: items[0]?.key, quantity: 5 });
  cart = (await store('cart', c.jar)).json;
  check(cart?.payment_methods?.includes('cheque'), 'Con $5,000 o más, el cheque (SPEI) aparece', `${cart?.totals?.total_price} ${JSON.stringify(cart?.payment_methods)}`);
  await store('cart/update-item', c.jar, 'POST', { key: items[0]?.key, quantity: 1 });
  let out = await store('checkout', c.jar, 'POST', { billing_address: address('64000', 'NL'), shipping_address: address('64000', 'NL'), payment_method: 'cod' });
  check(200 === out.status && out.json?.order_id > 0, 'Pedido con contra entrega en Monterrey', `${out.status} ${out.text.slice(0, 400)}`);
  if (out.json?.order_id) {
    const order = await probe('order', { id: out.json.order_id });
    check('cod' === order.payment && '64000' === order.postcode && ['processing', 'pending', 'on-hold'].includes(order.status), `El pedido queda con contra entrega (${order.status}, ${order.type})`, JSON.stringify(order));
  }
  c = await newCart(seed.product);
  await setCustomer(c.jar, '06600', 'DF');
  out = await store('checkout', c.jar, 'POST', { billing_address: address('06600', 'DF'), shipping_address: address('06600', 'DF'), payment_method: 'cod' });
  check(400 <= out.status && !out.json?.order_id, 'Contra entrega en la CDMX: la Store API rechaza el pago', `${out.status} ${out.text.slice(0, 300)}`);
  // «Pagar pedido» por la Store API (checkout/{id}): las reglas miran el pedido, no el carrito de la sesión.
  const payOrder = async (postcode, state, sessionPostcode, sessionState, method) => {
    const po = await probe('pending_order', { product: seed.product, postcode, state });
    const pc = await newCart(seed.product);
    await setCustomer(pc.jar, sessionPostcode, sessionState);
    const r = await store(`checkout/${po.id}`, pc.jar, 'POST', { key: po.key, billing_email: 'ana@example.test', billing_address: address(postcode, state), payment_method: method });
    return { po, r };
  };
  let pay = await payOrder('06600', 'DF', '64000', 'NL', 'cod');
  check(pay.po.id > 0 && 400 <= pay.r.status && !pay.r.json?.order_id, 'Pagar pedido (Store API) de la CDMX con contra entrega: se rechaza aunque la sesión diga Monterrey', `${pay.r.status} ${pay.r.text.slice(0, 300)}`);
  pay = await payOrder('06600', 'DF', '64000', 'NL', 'bacs');
  check(200 === pay.r.status && pay.r.json?.order_id === pay.po.id, 'Pagar pedido (Store API) de la CDMX con transferencia: se paga', `${pay.r.status} ${pay.r.text.slice(0, 300)}`);
  pay = await payOrder('64000', 'NL', '06600', 'DF', 'cod');
  check(200 === pay.r.status && pay.r.json?.order_id === pay.po.id, 'Pagar pedido (Store API) de Monterrey con contra entrega: se paga aunque la sesión diga CDMX', `${pay.r.status} ${pay.r.text.slice(0, 300)}`);
  c = await newCart(seed.product);
  await setCustomer(c.jar, '22000', 'BC');
  out = await store('checkout', c.jar, 'POST', { billing_address: address('22000', 'BC'), shipping_address: address('22000', 'BC'), payment_method: 'bacs' });
  check(400 <= out.status && /Tijuana/.test(out.text), 'Destino bloqueado (22000): la Store API no deja pagar y muestra el mensaje', `${out.status} ${out.text.slice(0, 400)}`);

  start('C · pago clásico');
  const jar = new Jar();
  await request('GET', `/?add-to-cart=${seed.product}`, { jar });
  const page = await request('GET', new URL(seed.checkout_url).pathname + (new URL(seed.checkout_url).search || ''), { jar });
  const reviewNonce = (page.text.match(/"update_order_review_nonce":"([a-f0-9]+)"/) || [])[1];
  const checkoutNonce = (page.text.match(/name="woocommerce-process-checkout-nonce" value="([a-f0-9]+)"/) || [])[1];
  check(reviewNonce && checkoutNonce, 'Página de pago clásica con sus nonces', page.text.slice(0, 200));
  const review = async (postcode, state) => {
    const r = await request('POST', '/?wc-ajax=update_order_review', { jar, form: { security: reviewNonce, payment_method: 'bacs', country: 'MX', state, postcode, city: 'Ciudad', address: 'Calle 1', s_country: 'MX', s_state: state, s_postcode: postcode, s_city: 'Ciudad', s_address: 'Calle 1', has_full_address: 'true', post_data: '' } });
    return JSON.stringify(r.json?.fragments || {});
  };
  let fragments = await review('06600', 'DF');
  check(fragments.includes('payment_method_bacs') && !fragments.includes('payment_method_cod'), 'Clásico, CDMX: sin contra entrega', fragments.slice(0, 300));
  fragments = await review('64010', 'NL');
  check(fragments.includes('payment_method_cod'), 'Clásico, Monterrey: contra entrega visible', fragments.slice(0, 300));
  const form = { billing_first_name: 'Ana', billing_last_name: 'Prueba', billing_country: 'MX', billing_address_1: 'Calle 1', billing_city: 'Tijuana', billing_state: 'BC', billing_postcode: '22010', billing_phone: '6640000000', billing_email: 'ana@example.test', payment_method: 'bacs', 'shipping_method[0]': seed.pickup, 'woocommerce-process-checkout-nonce': checkoutNonce, _wp_http_referer: '/' };
  await review('22010', 'BC');
  const done = await request('POST', '/?wc-ajax=checkout', { jar, form });
  check('failure' === done.json?.result && /Tijuana/.test(done.json?.messages || ''), 'Clásico, Tijuana: no deja pagar y muestra el mensaje', done.text.slice(0, 400));

  start('A · escritorio');
  const admin = await probe('admin');
  check(admin.modules?.has_title && admin.modules?.has_rules_tab, 'Digitalisimo → Tienda → Módulos se dibuja', JSON.stringify(admin.modules));
  check(admin.rules?.has_simulator && admin.rules?.has_cod, 'La pestaña de reglas lista las reglas y «Probar una compra»', JSON.stringify(admin.rules));
  check(admin.simulated?.shows_hidden && admin.simulated?.cod_hidden, '«Probar una compra» en la CDMX dice que no se vería contra entrega', JSON.stringify(admin.simulated));
  const sim = await probe('simulate', { total: 6000, postcode: '64000', state: 'NL' });
  check(sim.payment?.visible?.includes('cod') && sim.payment?.visible?.includes('cheque') && sim.shipping?.visible?.includes(seed.flat), 'simulate en Monterrey con $6,000: todo visible (formas de pago y envíos reales del sitio)', JSON.stringify(sim).slice(0, 400));

  start('X · convivencia con el original');
  await probe('csp_seed');
  await probe('fake_original');
  const asleep = await probe('state');
  check('sleeping' === asleep.state && !asleep.loaded, 'Con el original activo, el módulo duerme', JSON.stringify(asleep));
  c = await newCart(seed.product);
  cart = (await setCustomer(c.jar, '06600', 'DF')).json;
  check(cart?.payment_methods?.includes('cod'), 'Dormido, las reglas no aplican (contra entrega en la CDMX)', JSON.stringify(cart?.payment_methods));
  const sw = await probe('switch');
  check(!sw.error && 1 === sw.adopted?.created && !(sw.active_plugins || []).some((p) => p.includes('conditional-shipping')), 'El cambio en un clic importa la regla y desactiva el original', JSON.stringify(sw).slice(0, 400));
  const awake = await probe('state');
  check('on' === awake.state && awake.loaded, 'Después del cambio, el módulo trabaja', JSON.stringify(awake));
  c = await newCart(seed.product);
  cart = (await setCustomer(c.jar, '06600', 'DF')).json;
  check(Array.isArray(cart?.payment_methods) && !cart.payment_methods.includes('cod'), 'Y las reglas vuelven a aplicar', JSON.stringify(cart?.payment_methods));
} catch (error) {
  check(false, 'El ensayo no terminó', error.stack || error);
}
writeFileSync(`${dir}/result.json`, JSON.stringify({ failures, results }, null, 2));
log(failures ? `== ${failures} falla(s)` : '== todo bien');
process.exit(failures ? 1 : 0);
