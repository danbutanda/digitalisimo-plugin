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
//   P  complementos (fase 2): la ficha, el formulario clásico (obligatorios, precio con IVA, pedido y correo), la Store
//      API (addons_configuration, obligatorios y opción inválida) y el botón de la lista
//   Q  códigos (fase 2): un código por pedido pagado (correo con su imagen PNG, alias del original), nada sin pagar,
//      escáner por REST (entrada una sola vez, sin pagar no, sin sesión no), gracias y escritorio, y guardar otra vez
//   Y  convivencia de la fase 2: con Product Add-Ons y Order Barcodes simulados duermen; el cambio en un clic
//   O  ofertas (fase 3) con dos formas de pago de prueba sin cobro (OXXO con ficha y tarjeta): la oferta en el carrito
//      entra en el MISMO pedido por la Store API y por el pago clásico (con OXXO y con tarjeta; doble clic = un renglón;
//      precio y piezas del servidor; sale si se quita lo que la activa); tras la compra, un pedido hijo por aceptación con
//      dos clics a la vez, el padre con ficha OXXO sin cambio de monto ni de ficha, el hijo con su propia ficha, «no,
//      gracias», el hijo pendiente cancelado con su padre y el informe por oferta
//   U  pago en una página: el alias del original dibuja el widget, el carrito sólo acepta los productos de la página
//      (lista firmada) y se paga en la misma página
//   K  campañas de cupones: fechas (todavía no empieza, ya terminó), límite de pedidos entre todos sus cupones (pago de
//      bloques y clásico), cancelar devuelve el uso, lo que anota al pagarse y el informe por campaña
//   Z  convivencia de la fase 3: con los tres originales simulados duermen; el cambio en un clic (Ofertas pide aceptar que
//      sus embudos se apagan y trae sus ofertas en el carrito apagadas)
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
  check(s0.active && /^\d+\.\d+\.\d+$/.test(s0.version || ''), 'DIGITALÍSIMO Tienda activo con WooCommerce real', JSON.stringify(s0));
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

  start('P · complementos');
  let r = await probe('module_on', { module: 'addons' });
  check(r.enabled?.ok && 'on' === r.enabled.state, 'Módulo de complementos encendido', JSON.stringify(r));
  const ad = await probe('addons_seed', { product: seed.product });
  check(2 === ad.own && ad.group > 0 && ad.fields?.Grabado && ad.fields?.Envoltura && ad.plain > 0, 'Complementos del producto y grupo para toda la tienda, por la API del MCP', JSON.stringify(ad));
  await probe('taxes', { mode: 'on' });
  const pUrl = new URL(ad.permalink);
  const productPath = pUrl.pathname + pUrl.search;
  const pjar = new Jar();
  const page1 = await request('GET', productPath, { jar: pjar });
  check(page1.text.includes('data-digitalisimo-addons') && page1.text.includes(`name="${ad.fields.Grabado.field}"`) && page1.text.includes('Papel de regalo'), 'La ficha muestra los complementos del producto y los del grupo', page1.text.slice(0, 300));
  const noReq = await request('POST', productPath, { jar: pjar, form: { 'add-to-cart': String(seed.product), quantity: '1', [ad.fields['Tamaño'].field]: '1' } });
  // La página del carrito puede redirigir a su enlace permanente: se sigue una vez.
  const getCart = async () => {
    let res = await request('GET', `/?page_id=${seed.pages.cart}`, { jar: pjar });
    if ([301, 302].includes(res.status) && res.headers.location) { const u = new URL(res.headers.location); res = await request('GET', u.pathname + u.search, { jar: pjar }); }
    return res;
  };
  let cartPage = await getCart();
  check(/Grabado/.test(noReq.text) && /obligatorio/.test(noReq.text) && !/Taladro de prueba/.test(cartPage.text.split('woocommerce-cart-form')[1] || ''), 'Ficha clásica sin lo obligatorio: no se agrega y dice qué falta', noReq.text.match(/woocommerce-error[\s\S]{0,300}/)?.[0] || noReq.status);
  await request('POST', productPath, { jar: pjar, form: { 'add-to-cart': String(seed.product), quantity: '2', [ad.fields.Grabado.field]: 'Feliz cumple', [ad.fields['Tamaño'].field]: '1', [`${ad.fields.Envoltura.field}[]`]: '0' } });
  cartPage = await getCart();
  check(/Feliz cumple/.test(cartPage.text) && /Papel de regalo/.test(cartPage.text) && /1,225\.00/.test(cartPage.text), 'Carrito clásico: lo elegido bajo el producto y $1,225.00 por pieza ($1,000 + $100 + 10 % + $50 entre 2)', `${cartPage.status} ${cartPage.headers.location || ''} ${(cartPage.text.match(/(woocommerce-cart-form|wp-block-woocommerce-cart|cart-empty)[\s\S]{0,1500}/)?.[0] || cartPage.text.slice(0, 400)).replace(/\s+/g, ' ').slice(0, 700)}`);
  const cpage = await request('GET', new URL(seed.checkout_url).pathname + (new URL(seed.checkout_url).search || ''), { jar: pjar });
  const rNonce = (cpage.text.match(/"update_order_review_nonce":"([a-f0-9]+)"/) || [])[1];
  const cNonce = (cpage.text.match(/name="woocommerce-process-checkout-nonce" value="([a-f0-9]+)"/) || [])[1];
  await request('POST', '/?wc-ajax=update_order_review', { jar: pjar, form: { security: rNonce, payment_method: 'cod', country: 'MX', state: 'NL', postcode: '64000', city: 'Monterrey', address: 'Calle 1', s_country: 'MX', s_state: 'NL', s_postcode: '64000', s_city: 'Monterrey', s_address: 'Calle 1', has_full_address: 'true', post_data: '' } });
  const paid = await request('POST', '/?wc-ajax=checkout', { jar: pjar, form: { billing_first_name: 'Ana', billing_last_name: 'Prueba', billing_country: 'MX', billing_address_1: 'Calle 1', billing_city: 'Monterrey', billing_state: 'NL', billing_postcode: '64000', billing_phone: '8100000000', billing_email: 'ana@example.test', payment_method: 'cod', 'shipping_method[0]': seed.flat, 'woocommerce-process-checkout-nonce': cNonce, _wp_http_referer: '/' } });
  const classicId = Number((paid.json?.redirect || '').match(/order-received[=/](\d+)/)?.[1] || 0);
  check('success' === paid.json?.result && classicId > 0, 'Pago clásico con complementos', paid.text.slice(0, 400));
  let oi = await probe('order_items', { id: classicId });
  const line = oi.items?.[0] || {};
  check(2450 === line.subtotal && 392 === line.subtotal_tax && 450 === Number(line.pao_total) && 3 === (line.pao_ids || []).length, 'En el pedido: $2,450 + IVA $392, _pao_total $450 y _pao_ids con los tres (formato del original)', JSON.stringify(oi).slice(0, 600));
  check(/Feliz cumple/.test(line.visible?.Grabado || '') && /Doble/.test(line.visible?.['Tamaño'] || '') && 2992 === oi.total, 'Se ven en el pedido (Mi cuenta y escritorio) y el total es $2,992 con IVA y envío', JSON.stringify(line.visible));
  let mails = (await probe('emails')).emails || [];
  check(mails.some((m) => /Feliz cumple/.test(m.message) && /Grabado/.test(m.message)), 'El correo del pedido dice lo elegido', JSON.stringify(mails.map((m) => m.subject)));
  // Store API (pago de bloques).
  const sjar = new Jar();
  await store('cart', sjar);
  let add = await store('cart/add-item', sjar, 'POST', { id: seed.product, quantity: 1, addons_configuration: { [ad.fields['Tamaño'].id]: 1 } });
  check(400 === add.status && /Grabado/.test(add.text), 'Store API sin lo obligatorio: 400 y dice qué falta', `${add.status} ${add.text.slice(0, 300)}`);
  add = await store('cart/add-item', sjar, 'POST', { id: seed.product, quantity: 1, addons_configuration: { [ad.fields.Grabado.id]: 'Luis', [ad.fields['Tamaño'].id]: 7 } });
  check(400 === add.status, 'Store API con una opción que no existe: 400', `${add.status} ${add.text.slice(0, 300)}`);
  add = await store('cart/add-item', sjar, 'POST', { id: seed.product, quantity: 1, addons_configuration: { [ad.fields.Grabado.id]: 'Luis', [ad.fields['Tamaño'].id]: 0 } });
  const sitem = add.json?.items?.[0];
  check(201 === add.status && '110000' === sitem?.prices?.price && (sitem?.item_data || []).some((d) => /Luis/.test(d.value)), 'Store API: agregado con complementos, $1,100 por pieza y lo elegido en item_data', `${add.status} ${JSON.stringify(sitem?.prices)} ${JSON.stringify(sitem?.item_data)}`);
  await setCustomer(sjar, '64000', 'NL');
  out = await store('checkout', sjar, 'POST', { billing_address: address('64000', 'NL'), shipping_address: address('64000', 'NL'), payment_method: 'cod' });
  check(200 === out.status && out.json?.order_id > 0, 'Pago de bloques con complementos', `${out.status} ${out.text.slice(0, 300)}`);
  oi = await probe('order_items', { id: out.json?.order_id });
  check(1100 === oi.items?.[0]?.subtotal && 176 === oi.items?.[0]?.subtotal_tax && /Luis/.test(oi.items?.[0]?.visible?.Grabado || ''), 'En el pedido de bloques: $1,100 + IVA $176 y el grabado', JSON.stringify(oi.items?.[0]).slice(0, 400));
  const shop = await request('GET', '/?post_type=product');
  check(/Elegir opciones/.test(shop.text), 'En la lista de productos, el botón lleva a la ficha («Elegir opciones»)', shop.status);
  await probe('taxes', { mode: 'off' });

  start('Q · códigos');
  r = await probe('module_on', { module: 'codes' });
  check(r.enabled?.ok && 'on' === r.enabled.state, 'Módulo de códigos encendido', JSON.stringify(r));
  const buy = async (method) => {
    const j = new Jar();
    await store('cart', j);
    await store('cart/add-item', j, 'POST', { id: ad.plain, quantity: 1 });
    await setCustomer(j, '64000', 'NL');
    return store('checkout', j, 'POST', { billing_address: address('64000', 'NL'), shipping_address: address('64000', 'NL'), payment_method: method });
  };
  const o1 = await buy('cod');
  const o2 = await buy('bacs');
  check(o1.json?.order_id > 0 && o2.json?.order_id > 0, 'Dos pedidos: contra entrega (pagado al entregar: en proceso) y transferencia (en espera)', `${o1.text.slice(0, 200)} ${o2.text.slice(0, 200)}`);
  const i1 = await probe('order_items', { id: o1.json?.order_id });
  const i2 = await probe('order_items', { id: o2.json?.order_id });
  check(/^[A-HJ-NP-Z2-9]{12}$/.test(i1.code) && /^[A-HJ-NP-Z2-9]{12}$/.test(i2.code) && i1.code !== i2.code, 'Cada pedido tiene su código único (también el que falta pagar)', `${i1.code} ${i2.code}`);
  mails = (await probe('emails')).emails || [];
  check(mails.some((m) => m.message.includes(`digitalisimo_codigo=${i1.code}`)), 'El correo del pedido pagado lleva la imagen del código', JSON.stringify(mails.map((m) => m.subject)));
  check(!mails.some((m) => m.message.includes(i2.code)), 'El del pedido sin pagar no lleva el código', '');
  const img = await request('GET', `/?digitalisimo_codigo=${i1.code}`);
  check(200 === img.status && /image\/png/.test(img.headers['content-type'] || '') && img.text.includes('IHDR'), 'La imagen del código es un PNG', `${img.status} ${img.headers['content-type']}`);
  const alias = await request('GET', `/?wc_barcode=${i1.code}`);
  check(200 === alias.status && /image\/png/.test(alias.headers['content-type'] || ''), 'También con la dirección del original (correos viejos)', `${alias.status}`);
  const none = await request('GET', '/?digitalisimo_codigo=ZZZZZZZZZZZZ');
  check(404 === none.status, 'Un código que no existe: 404', `${none.status}`);
  let sc = await probe('scan', { code: i1.code, act: 'checkin' });
  check(200 === sc.status && 'done' === sc.data?.result, 'Escáner (REST): entrada registrada', JSON.stringify(sc));
  sc = await probe('scan', { code: i1.code, act: 'checkin' });
  check(200 === sc.status && 'already' === sc.data?.result, 'Escanear otra vez no registra otra entrada', JSON.stringify(sc));
  sc = await probe('scan', { code: i2.code, act: 'checkin' });
  check(409 === sc.status && /no está pagado/.test(sc.data?.message || ''), 'Un pedido sin pagar no registra entrada', JSON.stringify(sc));
  sc = await probe('scan', { code: i1.code, act: 'lookup', user: 0 });
  check(401 === sc.status || 403 === sc.status, 'Sin sesión el escáner no responde', JSON.stringify(sc).slice(0, 200));
  const anon = await request('POST', `/?rest_route=${encodeURIComponent('/digitalisimo-store/v1/codes/scan')}`, { body: { code: i1.code, action: 'lookup' } });
  check(401 === anon.status && !anon.text.includes('Ana'), 'Por internet sin sesión: 401 y nada del pedido', `${anon.status} ${anon.text.slice(0, 200)}`);
  const re = await probe('resave', { id: o1.json?.order_id });
  check(re.code === i1.code && 'completed' === re.status, 'Guardar, reanudar y completar el pedido no cambia su código', JSON.stringify(re));
  const rd = await probe('render', { id: o1.json?.order_id });
  check(1 === rd.thankyou_svg && rd.thankyou_code && 0 === rd.tracking_svg, 'Gracias (con la clave del pedido): el código una sola vez; sin la clave (rastreo), no', JSON.stringify(rd).slice(0, 200));
  check(/data-digitalisimo-scanner/.test(rd.scanner) && /value="checkin" selected/.test(rd.alias), 'El escáner y su alias [scan_barcode] (con la acción elegida)', `${String(rd.scanner).slice(0, 200)}`);
  check(/<svg/.test(rd.box || '') && /digitalisimo_code_checked/.test(rd.box || '') && rd.tab_codes > 0 && rd.tab_addons_html, 'Escritorio: el cuadro del pedido y las pestañas Códigos y Complementos', JSON.stringify({ tab_codes: rd.tab_codes, tab_addons: rd.tab_addons_html }));
  const guest = await probe('render', { id: o1.json?.order_id, user: 0 });
  check(!/data-digitalisimo-scanner/.test(guest.scanner) && /personal de la tienda/.test(guest.scanner), 'Sin sesión, el escáner no se muestra', String(guest.scanner).slice(0, 200));

  start('Y · convivencia de la fase 2');
  await probe('fake_originals_f2');
  let st = await probe('states');
  check('sleeping' === st.addons?.state && 'sleeping' === st.codes?.state && 'on' === st.rules?.state, 'Con los originales simulados, Complementos y Códigos duermen; Reglas sigue', JSON.stringify(st));
  const page2 = await request('GET', productPath);
  check(!page2.text.includes('data-digitalisimo-addons'), 'Dormido, la ficha no muestra nuestros campos', '');
  const sleepingImg = await request('GET', `/?digitalisimo_codigo=${i1.code}`);
  check(!/image\/png/.test(sleepingImg.headers['content-type'] || ''), 'Dormido, no responde la imagen', `${sleepingImg.status} ${sleepingImg.headers['content-type']}`);
  const sw2 = await probe('switch_f2');
  check(!sw2.addons?.error && !sw2.codes?.error && !(sw2.active_plugins || []).some((p) => /product-addons|order-barcodes/.test(p)) && 'code128' === sw2.codes_settings?.type, 'El cambio en un clic desactiva los dos originales y adopta el tipo de código', JSON.stringify(sw2).slice(0, 500));
  st = await probe('states');
  check('on' === st.addons?.state && st.addons?.loaded && 'on' === st.codes?.state && st.codes?.loaded, 'Después del cambio, los dos trabajan', JSON.stringify(st));
  const page3 = await request('GET', productPath);
  check(page3.text.includes('data-digitalisimo-addons'), 'Y la ficha vuelve a mostrar los complementos (los mismos datos)', '');

  start('O · ofertas');
  for (const module of ['offers', 'onepage', 'campaigns']) {
    r = await probe('module_on', { module });
    check(r.enabled?.ok && 'on' === r.enabled.state, `Módulo ${module} encendido`, JSON.stringify(r));
  }
  const of = await probe('offers_seed');
  check(of.pilas > 0 && /^of/.test(of.cart) && /^of/.test(of.after), 'Ofertas creadas por la API del MCP: pilas con 20 % en el carrito y garantía con 10 % tras la compra', JSON.stringify(of));
  const offerBox = (cartJson) => cartJson?.extensions?.['digitalisimo-store-offers']?.available || [];
  const blocksOrder = async (method, withOffer) => {
    const j = new Jar();
    await store('cart', j);
    await store('cart/add-item', j, 'POST', { id: of.main, quantity: 1 });
    let cartNow = (await setCustomer(j, '64000', 'NL')).json;
    if (withOffer) {
      const ext = await store('cart/extensions', j, 'POST', { namespace: 'digitalisimo-store-offers', data: { offer: of.cart, accept: true } });
      cartNow = ext.json;
      await store('cart/extensions', j, 'POST', { namespace: 'digitalisimo-store-offers', data: { offer: of.cart, accept: true } });
      cartNow = (await store('cart', j)).json;
    }
    const placed = await store('checkout', j, 'POST', { billing_address: address('64000', 'NL'), shipping_address: address('64000', 'NL'), payment_method: method });
    return { jar: j, cart: cartNow, placed, id: placed.json?.order_id };
  };
  // Pago de bloques: la oferta aparece en el carrito (Store API), se acepta y entra con su precio del servidor.
  let oj = new Jar();
  await store('cart', oj);
  await store('cart/add-item', oj, 'POST', { id: of.main, quantity: 1 });
  let ocart = (await setCustomer(oj, '64000', 'NL')).json;
  const shown = offerBox(ocart).find((o) => o.id === of.cart);
  check(shown && 160 === shown.unit_price && !shown.in_cart, 'Store API: la oferta de pilas aparece en el carrito con su precio ($160)', JSON.stringify(ocart?.extensions));
  let ext = await store('cart/extensions', oj, 'POST', { namespace: 'digitalisimo-store-offers', data: { offer: of.cart, accept: true } });
  ext = await store('cart/extensions', oj, 'POST', { namespace: 'digitalisimo-store-offers', data: { offer: of.cart, accept: true } });
  const pilasLines = (ext.json?.items || []).filter((i) => i.id === of.pilas);
  check(200 === ext.status && 1 === pilasLines.length && '16000' === pilasLines[0]?.prices?.price && 1 === pilasLines[0]?.quantity, 'Aceptar dos veces (doble clic): un solo renglón de pilas a $160', `${ext.status} ${JSON.stringify(pilasLines)}`);
  await store('cart/update-item', oj, 'POST', { key: pilasLines[0]?.key, quantity: 5 });
  ocart = (await store('cart', oj)).json;
  check(1 === (ocart?.items || []).find((i) => i.id === of.pilas)?.quantity, 'Las piezas de la oferta no se cambian (siguen en 1)', JSON.stringify((ocart?.items || []).map((i) => [i.id, i.quantity])));
  await store('cart/remove-item', oj, 'POST', { key: (ocart?.items || []).find((i) => i.id === of.main)?.key });
  ocart = (await store('cart', oj)).json;
  check(Array.isArray(ocart?.items) && 0 === ocart.items.length, 'Al quitar el taladro, la oferta sale del carrito', JSON.stringify((ocart?.items || []).map((i) => i.name)));
  const ob1 = await blocksOrder('digi_oxxo', true);
  let fo1 = await probe('order_full', { id: ob1.id });
  const p1 = fo1.items?.find((i) => i.product === of.pilas);
  check('on-hold' === fo1.status && p1 && 160 === p1.subtotal && of.cart === p1.offer && 'yes' === p1.bump && (fo1.bumps || []).map(String).includes(String(of.pilas)), 'Bloques + OXXO: la oferta va en el MISMO pedido ($160, marcada como del original) y el pedido queda en espera con su ficha', `${JSON.stringify(fo1).slice(0, 600)} · ${ob1.placed.status} ${ob1.placed.text.slice(0, 400)}`);
  check(fo1.ficha === `FICHA-${ob1.id}-${fo1.total.toFixed(2)}` && Math.abs(fo1.total - (1000 + 160 + fo1.shipping)) < 0.01, 'La ficha OXXO es por el total con la oferta incluida', `${fo1.ficha} ${fo1.total}`);
  const ob2 = await blocksOrder('digi_card', true);
  let fo2 = await probe('order_full', { id: ob2.id });
  check('processing' === fo2.status && 160 === fo2.items?.find((i) => i.product === of.pilas)?.subtotal, 'Bloques + tarjeta: la oferta en el mismo pedido, pagado', JSON.stringify(fo2).slice(0, 400));
  // Pago clásico: la casilla en el pago y su ?wc-ajax=.
  const cj = new Jar();
  await request('GET', `/?add-to-cart=${of.main}`, { jar: cj });
  const cpath = new URL(seed.checkout_url).pathname + (new URL(seed.checkout_url).search || '');
  let cp = await request('GET', cpath, { jar: cj });
  const offerNonce = (cp.text.match(/data-digitalisimo-offers[^>]*data-nonce="([a-f0-9]+)"/) || [])[1];
  const offerAjax = (cp.text.match(/data-digitalisimo-offers[^>]*data-ajax="([^"]+)"/) || [])[1];
  check(offerNonce && cp.text.includes(`value="${of.cart}"`) && cp.text.includes('Agrega pilas con 20'), 'Pago clásico: la casilla de la oferta antes de las formas de pago', cp.text.match(/digitalisimo-offers[\s\S]{0,300}/)?.[0] || '');
  const ajaxPath = offerAjax ? new URL(offerAjax.replace(/&amp;/g, '&'), 'http://x').pathname + new URL(offerAjax.replace(/&amp;/g, '&'), 'http://x').search : '/?wc-ajax=digitalisimo_store_offer';
  const acc = await Promise.all([1, 2].map(() => request('POST', ajaxPath, { jar: cj, form: { security: offerNonce, offer: of.cart, accept: '1' } })));
  check(acc.every((x) => x.json?.success), 'Aceptar por ?wc-ajax= (dos veces a la vez)', acc.map((x) => x.text.slice(0, 120)).join(' | '));
  cp = await request('GET', cpath, { jar: cj });
  const rn = (cp.text.match(/"update_order_review_nonce":"([a-f0-9]+)"/) || [])[1];
  const cn = (cp.text.match(/name="woocommerce-process-checkout-nonce" value="([a-f0-9]+)"/) || [])[1];
  await request('POST', '/?wc-ajax=update_order_review', { jar: cj, form: { security: rn, payment_method: 'digi_card', country: 'MX', state: 'NL', postcode: '64000', city: 'Monterrey', address: 'Calle 1', s_country: 'MX', s_state: 'NL', s_postcode: '64000', s_city: 'Monterrey', s_address: 'Calle 1', has_full_address: 'true', post_data: '' } });
  const cdone = await request('POST', '/?wc-ajax=checkout', { jar: cj, form: { billing_first_name: 'Ana', billing_last_name: 'Prueba', billing_country: 'MX', billing_address_1: 'Calle 1', billing_city: 'Monterrey', billing_state: 'NL', billing_postcode: '64000', billing_phone: '8100000000', billing_email: 'ana@example.test', payment_method: 'digi_card', 'shipping_method[0]': seed.flat, 'woocommerce-process-checkout-nonce': cn, _wp_http_referer: '/' } });
  const ob3 = Number((cdone.json?.redirect || '').match(/order-received[=/](\d+)/)?.[1] || 0);
  const fo3 = await probe('order_full', { id: ob3 });
  const p3 = (fo3.items || []).filter((i) => i.product === of.pilas);
  check('success' === cdone.json?.result && 'processing' === fo3.status && 1 === p3.length && 1 === p3[0].qty && 160 === p3[0].subtotal, 'Pago clásico + tarjeta: un solo renglón de la oferta ($160) en el mismo pedido', `${cdone.text.slice(0, 200)} ${JSON.stringify(fo3.items)}`);
  // Tras la compra: el padre OXXO (ob1). Dos clics a la vez → un solo hijo; el padre no cambia.
  const afterPage = async (full, jar) => request('GET', new URL(full.received_url).pathname + new URL(full.received_url).search, { jar });
  const aj = new Jar();
  let ap = await afterPage(fo1, aj);
  const anonce = (ap.text.match(/name="_wpnonce" value="([a-f0-9]+)"/) || [])[1];
  check(ap.text.includes('data-digitalisimo-after-offer') && ap.text.includes('Extiende tu garantía') && /450\.00/.test(ap.text) && anonce, 'Gracias (con la clave del pedido): la oferta tras la compra con su precio ($450)', ap.text.match(/digitalisimo-after-offer[\s\S]{0,400}/)?.[0] || ap.status);
  const noKey = await request('GET', new URL(fo1.received_url).pathname + new URL(fo1.received_url).search.replace(/key=[^&]+/, 'key=otra'));
  check(!noKey.text.includes('data-digitalisimo-after-offer'), 'Sin la clave del pedido, no se ve', '');
  const postAfter = (full, jar, nonce, act) => request('POST', new URL(full.received_url).pathname + new URL(full.received_url).search, { jar, form: { digitalisimo_offer_do: act, digitalisimo_offer_order: String(full.id), digitalisimo_offer_key: full.key, digitalisimo_offer_id: of.after, _wpnonce: nonce } });
  const both = await Promise.all([postAfter(fo1, aj, anonce, 'accept'), postAfter(fo1, aj, anonce, 'accept')]);
  const locs = both.map((x) => x.headers.location || '');
  const childId = Number((locs[0].match(/order-pay[=/](\d+)/) || [])[1] || 0);
  check(both.every((x) => 302 === x.status) && childId > 0 && locs[0] === locs[1], 'Dos clics a la vez en «Agregar»: los dos llevan a pagar el MISMO pedido hijo', JSON.stringify(locs));
  const fo1b = await probe('order_full', { id: ob1.id });
  check(1 === fo1b.by_parent.length && fo1b.by_parent[0] === childId, 'Un solo pedido hijo por aceptación', JSON.stringify(fo1b.by_parent));
  check(fo1b.total === fo1.total && fo1b.ficha === fo1.ficha && fo1b.items.length === fo1.items.length && 'on-hold' === fo1b.status, 'El padre con ficha OXXO no cambió: mismo monto, misma ficha, mismos renglones, en espera', `${fo1.total}→${fo1b.total} ${fo1.ficha}→${fo1b.ficha}`);
  let fc = await probe('order_full', { id: childId });
  check(1 === fc.offer_id_rows, 'El hijo guarda su oferta una sola vez (sin metas repetidas)', JSON.stringify(fc.offer_id_rows));
  check('pending' === fc.status && 0 === fc.parent && String(ob1.id) === fc.offer_parent && 450 === fc.total && 'yes' === fc.items?.[0]?.upsell, 'El hijo: pendiente de pago, del padre por sus metas (sin parent: borrar el padre no lo borra), $450 calculado en el servidor', JSON.stringify(fc).slice(0, 400));
  const payChild = async (full, method) => {
    const pj = new Jar();
    await store('cart', pj);
    return store(`checkout/${full.id}`, pj, 'POST', { key: full.key, billing_email: 'ana@example.test', billing_address: address('64000', 'NL'), payment_method: method });
  };
  let childPaid = await payChild(fc, 'digi_oxxo');
  fc = await probe('order_full', { id: childId });
  check(200 === childPaid.status && 'on-hold' === fc.status && fc.ficha === `FICHA-${childId}-450.00` && fc.ficha !== fo1.ficha, 'El hijo se paga aparte con OXXO: SU propia ficha por $450', `${childPaid.status} ${childPaid.text.slice(0, 200)} ${fc.ficha}`);
  check((await probe('order_full', { id: ob1.id })).ficha === fo1.ficha, 'Y la ficha del padre sigue igual', '');
  // Padre con tarjeta (ob2): aceptar y pagar el hijo con tarjeta.
  const bj = new Jar();
  ap = await afterPage(fo2, bj);
  const bnonce = (ap.text.match(/name="_wpnonce" value="([a-f0-9]+)"/) || [])[1];
  const bAcc = await postAfter(fo2, bj, bnonce, 'accept');
  const child2 = Number(((bAcc.headers.location || '').match(/order-pay[=/](\d+)/) || [])[1] || 0);
  childPaid = await payChild(await probe('order_full', { id: child2 }), 'digi_card');
  const fc2 = await probe('order_full', { id: child2 });
  check(child2 > 0 && 'processing' === fc2.status && (await probe('order_full', { id: ob2.id })).total === fo2.total, 'Padre con tarjeta: el hijo se paga aparte con tarjeta y el padre no cambia', `${bAcc.status} ${childPaid.status} ${fc2.status}`);
  // «No, gracias» (ob3).
  const dj = new Jar();
  ap = await afterPage(fo3, dj);
  const dnonce = (ap.text.match(/name="_wpnonce" value="([a-f0-9]+)"/) || [])[1];
  const dec = await postAfter(fo3, dj, dnonce, 'decline');
  ap = await afterPage(fo3, dj);
  check(302 === dec.status && !ap.text.includes('data-digitalisimo-after-offer') && 0 === (await probe('order_full', { id: ob3 })).by_parent.length, '«No, gracias»: no se crea nada y ya no se ofrece', `${dec.status}`);
  // Padre cancelado: su hijo pendiente se cancela.
  const ob4 = await blocksOrder('digi_oxxo', false);
  const fo4 = await probe('order_full', { id: ob4.id });
  const ej = new Jar();
  ap = await afterPage(fo4, ej);
  const eAcc = await postAfter(fo4, ej, (ap.text.match(/name="_wpnonce" value="([a-f0-9]+)"/) || [])[1], 'accept');
  const child4 = Number(((eAcc.headers.location || '').match(/order-pay[=/](\d+)/) || [])[1] || 0);
  await probe('cancel', { id: ob4.id });
  check(child4 > 0 && 'cancelled' === (await probe('order_full', { id: child4 })).status, 'El padre se cancela (su ficha venció): el hijo pendiente de pago se cancela también', `${eAcc.status} ${child4}`);
  const ost = await probe('offer_stats');
  const scart = (ost.offers || []).find((o) => o.id === of.cart) || {};
  const sa = (ost.offers || []).find((o) => o.id === of.after) || {};
  check(3 === scart.accepted && 2 === scart.paid && 1 === scart.pending && 320 === scart.revenue, 'Informe de la oferta en el carrito: 3 aceptadas, 2 pagadas por $320 (la de OXXO en espera, pendiente)', JSON.stringify(scart));
  check(3 === sa.accepted && 1 === sa.paid && 450 === sa.revenue && 1 === sa.declined, 'Informe de la oferta tras la compra: 3 aceptadas, 1 pagada por $450, 1 «no, gracias»', JSON.stringify(sa));

  // Revisión crítica A1: borrar el padre (con su hijo pagado) no borra el hijo.
  const del = await probe('delete', { id: ob2.id });
  const fc2b = await probe('order_full', { id: child2 });
  check(del.deleted && !fc2b.missing && 'processing' === fc2b.status && 450 === fc2b.total, 'A1: borrar el pedido padre no borra su hijo pagado', JSON.stringify({ del, status: fc2b.status, total: fc2b.total }));
  // Revisión crítica A2: el renglón de la oferta no lleva complementos aunque el navegador mande sus campos (POST o dirección).
  const envField = ad.fields?.Envoltura?.field;
  const a2c = new Jar();
  await request('GET', `/?add-to-cart=${of.main}`, { jar: a2c });
  const a2p = await request('GET', cpath, { jar: a2c });
  const a2n = (a2p.text.match(/data-digitalisimo-offers[^>]*data-nonce="([a-f0-9]+)"/) || [])[1];
  await request('POST', ajaxPath, { jar: a2c, form: { security: a2n, offer: of.cart, accept: '1', [`${envField}[]`]: '0' } });
  const a2o = await request('POST', '/?wc-ajax=update_order_review', { jar: a2c, form: { security: (a2p.text.match(/"update_order_review_nonce":"([a-f0-9]+)"/) || [])[1], payment_method: 'digi_card', country: 'MX', state: 'NL', postcode: '64000', has_full_address: 'true', post_data: '' } });
  const a2frag = JSON.stringify(a2o.json?.fragments || {});
  check(envField && /Pilas de prueba/.test(a2frag) && !/Papel de regalo/.test(a2frag) && /160\.00/.test(a2frag), 'A2 (pago clásico): con el campo de la envoltura en el POST, la oferta queda a $160 y sin envoltura', a2frag.slice(0, 600));
  const a2s = new Jar();
  await store('cart', a2s);
  await store('cart/add-item', a2s, 'POST', { id: of.main, quantity: 1 });
  const a2e = await request('POST', `/?rest_route=${encodeURIComponent('/wc/store/v1/cart/extensions')}&${encodeURIComponent(`${envField}[]`)}=0`, { jar: a2s, body: { namespace: 'digitalisimo-store-offers', data: { offer: of.cart, accept: true } } });
  const a2line = (a2e.json?.items || []).find((i) => i.id === of.pilas);
  check(200 === a2e.status && '16000' === a2line?.prices?.price && !(a2line?.item_data || []).some((d) => /Papel de regalo/.test(d.value || '')), 'A2 (Store API): con el campo en la dirección, la oferta queda a $160 y sin envoltura', `${a2e.status} ${JSON.stringify(a2line?.prices)} ${JSON.stringify(a2line?.item_data)}`);
  // Con IVA (16 %): precios sin IVA y con IVA incluido; la oferta y el pedido hijo llevan el IVA de la tienda.
  for (const mode of ['on', 'incl']) {
    await probe('taxes', { mode });
    const t = await blocksOrder('digi_card', true);
    const tf = await probe('order_full', { id: t.id });
    const tp = tf.items?.find((i) => i.product === of.pilas) || {};
    const lineGross = Math.round((tp.total + tp.tax) * 100) / 100;
    const expected = 'on' === mode ? 185.6 : 160;
    const label = 'on' === mode ? 'sin incluir' : 'incluido';
    check('processing' === tf.status && lineGross === expected, `IVA ${label}: la oferta en el carrito cuesta $${expected} con IVA`, JSON.stringify(tp));
    const tj = new Jar();
    const tpage = await afterPage(tf, tj);
    const tAcc = await postAfter(tf, tj, (tpage.text.match(/name="_wpnonce" value="([a-f0-9]+)"/) || [])[1], 'accept');
    const tchild = Number(((tAcc.headers.location || '').match(/order-pay[=/](\d+)/) || [])[1] || 0);
    const tcf = await probe('order_full', { id: tchild });
    const childExpected = 'on' === mode ? 522 : 450;
    check(tchild > 0 && Math.abs(tcf.total - childExpected) < 0.01 && tcf.tax > 0, `IVA ${label}: el pedido hijo cuesta $${childExpected} con IVA (el mismo precio que se le mostró)`, JSON.stringify({ total: tcf.total, tax: tcf.tax, items: tcf.items }));
    check((await probe('order_full', { id: t.id })).total === tf.total, `IVA ${label}: el padre no cambia`, '');
  }
  await probe('taxes', { mode: 'off' });

  start('U · pago en una página');
  const op = await probe('onepage_seed');
  const opPath = (url) => new URL(url).pathname + new URL(url).search;
  const uj = new Jar();
  let up = await request('GET', opPath(op.alias_url), { jar: uj });
  const uNonce = (up.text.match(/data-digitalisimo-onepage[^>]*data-nonce="([a-f0-9]+)"/) || [])[1];
  const uIds = (up.text.match(/data-digitalisimo-onepage[^>]*data-ids="([0-9,]+)"/) || [])[1];
  const uSig = (up.text.match(/data-digitalisimo-onepage[^>]*data-sig="([a-f0-9]+)"/) || [])[1];
  check(200 === up.status && uNonce && `${op.products[0]},${op.products[1]}` === uIds && up.text.includes('Café de olla') && up.text.includes('Pan dulce') && up.text.includes('Elige un producto'), 'El alias [woocommerce_one_page_checkout] dibuja el widget con sus productos (carrito vacío: invita a elegir)', up.text.match(/digitalisimo-onepage[\s\S]{0,300}/)?.[0] || up.status);
  const own = await request('GET', opPath(op.own_url));
  check(own.text.includes(`data-ids="${uIds}"`), 'El shortcode propio dibuja lo mismo', '');
  const setQty = (product, quantity, sig = uSig) => request('POST', '/?wc-ajax=digitalisimo_store_onepage', { jar: uj, form: { security: uNonce, ids: uIds, sig, product: String(product), quantity: String(quantity) } });
  let uq = await setQty(op.products[2], 1);
  check(!uq.json?.success, 'Un producto que no está en la página no entra', uq.text.slice(0, 200));
  uq = await setQty(op.products[0], 1, 'firma-falsa');
  check(!uq.json?.success, 'Con la lista alterada, nada entra', uq.text.slice(0, 200));
  uq = await setQty(op.products[0], 2);
  check(uq.json?.success && 2 === uq.json?.data?.quantity, 'Café × 2 al carrito desde la página', uq.text.slice(0, 200));
  up = await request('GET', opPath(op.alias_url), { jar: uj });
  const un = (up.text.match(/name="woocommerce-process-checkout-nonce" value="([a-f0-9]+)"/) || [])[1];
  const urn = (up.text.match(/"update_order_review_nonce":"([a-f0-9]+)"/) || [])[1];
  check(un && urn && /form[^>]+name="checkout"/.test(up.text) && /value="2"/.test(up.text), 'La misma página trae ahora el formulario de pago (con sus scripts) y las piezas elegidas', up.text.slice(0, 200));
  await request('POST', '/?wc-ajax=update_order_review', { jar: uj, form: { security: urn, payment_method: 'digi_card', country: 'MX', state: 'NL', postcode: '64000', city: 'Monterrey', address: 'Calle 1', has_full_address: 'true', post_data: '' } });
  const upaid = await request('POST', '/?wc-ajax=checkout', { jar: uj, form: { billing_first_name: 'Ana', billing_last_name: 'Prueba', billing_country: 'MX', billing_address_1: 'Calle 1', billing_city: 'Monterrey', billing_state: 'NL', billing_postcode: '64000', billing_phone: '8100000000', billing_email: 'ana@example.test', payment_method: 'digi_card', 'woocommerce-process-checkout-nonce': un, _wp_http_referer: opPath(op.alias_url) } });
  const uo = Number((upaid.json?.redirect || '').match(/order-received[=/](\d+)/)?.[1] || 0);
  const uf = await probe('order_full', { id: uo });
  check('success' === upaid.json?.result && 'processing' === uf.status && 240 === uf.items?.[0]?.subtotal && 2 === uf.items?.[0]?.qty, 'Se paga en la misma página: Café × 2 = $240, con tarjeta', `${upaid.text.slice(0, 200)} ${JSON.stringify(uf.items)}`);

  start('K · campañas de cupones');
  const cs = await probe('campaign_seed');
  check(cs.verano?.id > 0 && 2 === cs.verano.assigned && 1 === cs.futuro?.assigned && 1 === cs.pasada?.assigned, 'Campañas con fechas y límite, y sus cupones, por la API del MCP', JSON.stringify(cs));
  const couponCart = async () => {
    const j = new Jar();
    await store('cart', j);
    await store('cart/add-item', j, 'POST', { id: ad.plain, quantity: 1 });
    await setCustomer(j, '64000', 'NL');
    return j;
  };
  let kj = await couponCart();
  let kc = await store('cart/apply-coupon', kj, 'POST', { code: 'futuro5' });
  check(400 <= kc.status && /empieza/.test(kc.text), 'Un cupón de una campaña que todavía no empieza no vale (y lo dice)', `${kc.status} ${kc.text.slice(0, 200)}`);
  kc = await store('cart/apply-coupon', kj, 'POST', { code: 'viejo5' });
  check(400 <= kc.status && /termin/.test(kc.text), 'Uno de una campaña que ya terminó tampoco', `${kc.status} ${kc.text.slice(0, 200)}`);
  kc = await store('cart/apply-coupon', kj, 'POST', { code: 'verano10' });
  check(200 === kc.status, 'Uno vigente sí', `${kc.status} ${kc.text.slice(0, 200)}`);
  const k1 = await store('checkout', kj, 'POST', { billing_address: address('64000', 'NL'), shipping_address: address('64000', 'NL'), payment_method: 'digi_card' });
  let kf1 = await probe('order_full', { id: k1.json?.order_id });
  check('processing' === kf1.status && kf1.coupons?.includes('verano10') && '1' === kf1.processed && kf1.campaigns?.includes(cs.verano.id) && (kf1.claimed || []).map(Number).includes(cs.verano.id), 'Bloques: pedido con el cupón; la campaña queda en el pedido y toma un uso', JSON.stringify(kf1).slice(0, 500));
  // Pago clásico con el otro cupón de la campaña y OXXO: segundo uso (pendiente de pago, también cuenta).
  const kcj = new Jar();
  await request('GET', `/?add-to-cart=${ad.plain}`, { jar: kcj });
  let kp = await request('GET', cpath, { jar: kcj });
  const applyNonce = (kp.text.match(/"apply_coupon_nonce":"([a-f0-9]+)"/) || [])[1];
  const kapply = await request('POST', '/?wc-ajax=apply_coupon', { jar: kcj, form: { security: applyNonce, coupon_code: 'verano20' } });
  kp = await request('GET', cpath, { jar: kcj });
  const kcn = (kp.text.match(/name="woocommerce-process-checkout-nonce" value="([a-f0-9]+)"/) || [])[1];
  const k2 = await request('POST', '/?wc-ajax=checkout', { jar: kcj, form: { billing_first_name: 'Ana', billing_last_name: 'Prueba', billing_country: 'MX', billing_address_1: 'Calle 1', billing_city: 'Monterrey', billing_state: 'NL', billing_postcode: '64000', billing_phone: '8100000000', billing_email: 'luis@example.test', payment_method: 'digi_oxxo', 'woocommerce-process-checkout-nonce': kcn, _wp_http_referer: '/' } });
  const k2id = Number((k2.json?.redirect || '').match(/order-received[=/](\d+)/)?.[1] || 0);
  const kf2 = await probe('order_full', { id: k2id });
  check('success' === k2.json?.result && 'on-hold' === kf2.status && kf2.coupons?.includes('verano20') && 280 === kf2.total, 'Clásico + OXXO con el otro cupón de la campaña ($300 − $20): segundo uso', `${kapply.text.slice(0, 120)} ${k2.text.slice(0, 200)} ${kf2.total}`);
  kj = await couponCart();
  kc = await store('cart/apply-coupon', kj, 'POST', { code: 'verano10' });
  check(400 <= kc.status && /agot/.test(kc.text), 'Con 2 de 2, el cupón ya no vale: «ya se agotó»', `${kc.status} ${kc.text.slice(0, 200)}`);
  await probe('cancel', { id: k1.json?.order_id });
  kj = await couponCart();
  kc = await store('cart/apply-coupon', kj, 'POST', { code: 'verano10' });
  check(200 === kc.status, 'Cancelar un pedido devuelve su uso: el cupón vuelve a valer', `${kc.status} ${kc.text.slice(0, 200)}`);
  const k3 = await store('checkout', kj, 'POST', { billing_address: address('64000', 'NL'), shipping_address: address('64000', 'NL'), payment_method: 'digi_card' });
  const kst = (await probe('campaign_state', { id: cs.verano.id })).campaigns?.[0] || {};
  check(200 === k3.status && 1 === kst.orders && 1 === kst.pending && 1 === kst.cancelled && 270 === kst.revenue && 30 === kst.discount && 2 === kst.used && 2 === kst.limit && 'exhausted' === kst.status, 'Informe de la campaña: 1 pagado ($270, $30 de descuento), 1 pendiente (OXXO), 1 cancelado; 2 de 2 usos', JSON.stringify(kst));

  start('Z · convivencia de la fase 3');
  await probe('fake_originals_f3', { product: of.pilas });
  let s3 = await probe('states3');
  check('sleeping' === s3.offers?.state && 'sleeping' === s3.onepage?.state && 'sleeping' === s3.campaigns?.state && 'on' === s3.rules?.state, 'Con los originales simulados, Ofertas, Pago en una página y Campañas duermen; Reglas sigue', JSON.stringify(s3));
  const sleepingPage = await request('GET', opPath(op.alias_url));
  check(!sleepingPage.text.includes('data-digitalisimo-onepage'), 'Dormido, el alias no lo dibuja este plugin (lo haría el original)', '');
  const sw3 = await probe('switch_f3');
  check(!sw3.onepage?.error && !sw3.campaigns?.error && 'digitalisimo_store_switch_confirm' === sw3.offers_unconfirmed?.error && !sw3.offers?.error && 1 === sw3.offers?.adopted?.created && !(sw3.active_plugins || []).some((p) => /one-page|coupon-campaigns|wpfnl/.test(p)), 'El cambio en un clic: Ofertas pide aceptar que los embudos se apagan, trae su oferta en el carrito y desactiva los tres', JSON.stringify(sw3).slice(0, 600));
  check(false === sw3.imported?.enabled && 'percent' === sw3.imported?.discount_type && 15 === sw3.imported?.discount_value, 'La oferta traída queda apagada para revisarla', JSON.stringify(sw3.imported));
  s3 = await probe('states3');
  check('on' === s3.offers?.state && s3.offers?.loaded && 'on' === s3.onepage?.state && s3.onepage?.loaded && 'on' === s3.campaigns?.state && s3.campaigns?.loaded, 'Después del cambio, los tres trabajan', JSON.stringify(s3));
  check((await request('GET', opPath(op.alias_url))).text.includes('data-digitalisimo-onepage'), 'Y la página del original vuelve a mostrar el widget (el mismo shortcode)', '');
} catch (error) {
  check(false, 'El ensayo no terminó', error.stack || error);
}
writeFileSync(`${dir}/result.json`, JSON.stringify({ failures, results }, null, 2));
log(failures ? `== ${failures} falla(s)` : '== todo bien');
process.exit(failures ? 1 : 0);
