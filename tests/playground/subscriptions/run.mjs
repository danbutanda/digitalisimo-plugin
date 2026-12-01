// Ensayo del módulo «Suscripciones» de DIGITALÍSIMO Tienda contra el Playground que levantó subscriptions.sh (WooCommerce 11.2.1 real,
// transferencia y contra entrega de WooCommerce; nada sale del sitio):
//   S  estado: el módulo cargado en Tienda, versión de compatibilidad 9.4.2, endpoints en español, renovaciones manuales aceptadas,
//      HPOS según el modo y compatibilidad declarada con HPOS y con el pago de bloques
//   A  escritorio: Digitalisimo → Suscripciones, los ajustes con la sección de renovación manual y la lista
//   B  compra por la Store API (pago de bloques) con transferencia: el carrito trae el total recurrente; el pedido queda
//      on-hold y la suscripción pendiente; al pagarse, activa y manual
//   C  compra por el pago clásico (shortcode) con contra entrega
//   R  renovación manual: pedido anticipado (uno solo aunque se pida otra vez), aviso con el enlace, vencimiento sin
//      suspender ni duplicar, un pedido on-hold (OXXO o transferencia) no renueva, pagar adelanta desde el vencimiento una
//      vez y avisa una vez
//   G  gracia: al terminar sin pago, on-hold con la marca; pagar reactiva y la fecha sale del vencimiento
//   L  candado ocupado: no crea nada y se reprograma; libre, crea el pedido
//   P  «Registrar pago manual»: vista previa, dos periodos pagados, clave contra duplicados
//   Y  Mi cuenta → suscripciones y ver-suscripcion
//   X  convivencia con un original simulado: dormido sin errores, el aviso de Tienda hace el cambio, el original no se deja
//      activar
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
  constructor() { this.cookies = {}; }
  header() { return Object.entries(this.cookies).map(([k, v]) => `${k}=${v}`).join('; '); }
  take(res) { for (const c of [].concat(res.headers['set-cookie'] || [])) { const [pair] = c.split(';'); const i = pair.indexOf('='); const k = pair.slice(0, i).trim(); const v = pair.slice(i + 1).trim(); if (/deleted|^$/.test(v)) delete this.cookies[k]; else this.cookies[k] = v; } }
}
function request(method, path, { jar, headers = {}, body, form } = {}) {
  return new Promise((resolve, reject) => {
    let data;
    const all = { Host: host, ...headers };
    if (form) { data = new URLSearchParams(form).toString(); all['Content-Type'] = 'application/x-www-form-urlencoded'; }
    else if (body !== undefined) { data = JSON.stringify(body); all['Content-Type'] = 'application/json'; }
    if (data !== undefined) all['Content-Length'] = Buffer.byteLength(data);
    if (jar && Object.keys(jar.cookies).length) all.Cookie = jar.header();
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
  const qs = new URLSearchParams({ digi_subs: step, token, ...params }).toString();
  const r = await request('GET', `/?${qs}`);
  if (!r.json) throw new Error(`Sonda ${step}: HTTP ${r.status} ${r.text.slice(0, 300)}`);
  return r.json;
};
async function login(user, pass) {
  const jar = new Jar();
  jar.cookies.wordpress_test_cookie = 'WP%20Cookie%20check';
  const r = await request('POST', '/wp-login.php', { jar, form: { log: user, pwd: pass, 'wp-submit': 'Log In', redirect_to: '/wp-admin/', testcookie: '1' } });
  if (![302, 303].includes(r.status)) throw new Error(`No inició sesión ${user}: HTTP ${r.status}`);
  return jar;
}
const DAY = 86400;
const decode = (s) => s.replace(/&amp;/g, '&').replace(/&#038;/g, '&');

try {
  start('S · estado');
  const state = await probe('state');
  check(state.active, 'El módulo carga en Tienda con WooCommerce real', JSON.stringify(state));
  check(state.compat === '9.4.2' && state.own === '1.0.0', `Versión de compatibilidad 9.4.2 y propia 1.0.0 (${state.compat}, ${state.own})`);
  check(JSON.stringify(state.endpoints) === '["suscripciones","ver-suscripcion"]', `Endpoints de Mi cuenta en español en un sitio nuevo (${JSON.stringify(state.endpoints)})`);
  check(state.manual === 'yes', `Renovaciones manuales aceptadas en un sitio nuevo (${state.manual})`);
  check(JSON.stringify(state.types) === '["yes","yes"]' && JSON.stringify(state.product_types) === '["subscription","variable-subscription"]', `Un sitio nuevo puede crear productos de suscripción simple y variable (${JSON.stringify(state.product_types)})`);
  check(state.hpos === (hposMode !== 'off'), `HPOS ${hposMode} en el sitio (${state.hpos})`);
  // La compatibilidad la declara Tienda, que es el plugin que WooCommerce conoce.
  const me = 'digitalisimo-store/digitalisimo-store.php';
  const compatible = (list) => JSON.stringify(list?.compatible ?? list ?? []).replace(/\\\//g, '/').includes(me);
  check(compatible(state.hpos_compat) && compatible(state.blocks_compat), 'Compatible declarado con HPOS y con el carrito y el pago de bloques', JSON.stringify([state.hpos_compat, state.blocks_compat]).slice(0, 600));

  start('T · tienda');
  const store = await probe('store');
  check(store.product > 0 && store.customer > 0, 'Producto suscripción mensual, anual y clienta creados', JSON.stringify(store));
  const admin = await login('admin', 'password');
  const customer = await login('clienta', 'clave-de-prueba-123');

  start('A · escritorio');
  const page = await request('GET', '/wp-admin/admin.php?page=digitalisimo-subscriptions', { jar: admin });
  check(page.status === 200 && page.text.includes('DIGITALÍSIMO Suscripciones</h1><hr class="wp-header-end">'), 'Digitalisimo → Suscripciones, con wp-header-end', `HTTP ${page.status}`);
  const settings = await request('GET', '/wp-admin/admin.php?page=wc-settings&tab=subscriptions', { jar: admin });
  check(settings.status === 200 && settings.text.includes('digitalisimo_subscriptions_advance_year') && settings.text.includes('settings-classic.css'), 'Ajustes: la sección de renovación manual y la hoja propia', `HTTP ${settings.status}`);
  check(!/woocommerce\.com/i.test(settings.text.replace(/<link[^>]*>/g, '').match(/woocommerce-subscriptions-settings[\s\S]*?<\/form>/)?.[0] || ''), 'Los ajustes de suscripciones no enlazan a woocommerce.com');
  let list = await request('GET', hposMode === 'off' ? '/wp-admin/edit.php?post_type=shop_subscription' : '/wp-admin/admin.php?page=wc-orders--shop_subscription', { jar: admin });
  const listFrom = list.headers.location || '';
  if ([301, 302].includes(list.status) && listFrom) list = await request('GET', listFrom.replace(/^https?:\/\/[^/]+/, ''), { jar: admin });
  check(list.status === 200 && !/Fatal error|critical error/i.test(list.text), `Lista de suscripciones (HTTP ${list.status}${listFrom ? `, desde ${listFrom}` : ''})`);

  start('B · pago de bloques (Store API)');
  const cart0 = await request('GET', '/?rest_route=/wc/store/v1/cart', { jar: customer });
  const nonce = cart0.headers.nonce || cart0.headers['x-wc-store-api-nonce'];
  check(cart0.status === 200 && nonce, 'La Store API entrega el carrito y su nonce', `HTTP ${cart0.status}`);
  const added = await request('POST', '/?rest_route=/wc/store/v1/cart/add-item', { jar: customer, headers: { Nonce: nonce }, body: { id: store.product, quantity: 1 } });
  const recurring = added.json?.extensions?.subscriptions;
  check(added.status === 201 && Array.isArray(recurring) && recurring[0]?.billing_period === 'month' && recurring[0]?.next_payment_date, 'El carrito trae el total recurrente mensual con la fecha del primer cobro', added.text.slice(0, 400));
  const item = added.json?.items?.[0]?.extensions?.subscriptions;
  check(item?.billing_period === 'month' && Number(item?.billing_interval) === 1, 'Cada artículo trae su periodo para el JavaScript del pago', JSON.stringify(item));
  const billing = { first_name: 'Ana', last_name: 'Pérez', address_1: 'Calle 1', city: 'Ciudad de México', state: 'DF', postcode: '01000', country: 'MX', email: 'clienta@ejemplo.test', phone: '5555555555' };
  const placed = await request('POST', '/?rest_route=/wc/store/v1/checkout', { jar: customer, headers: { Nonce: nonce }, body: { billing_address: billing, shipping_address: billing, payment_method: 'bacs' } });
  const blockOrder = placed.json?.order_id;
  check(placed.status === 200 && blockOrder > 0, `Pedido por la Store API (#${blockOrder})`, placed.text.slice(0, 400));
  let subs = await probe('order_subs', { order: blockOrder });
  check(subs.order_status === 'on-hold' && subs.subscriptions.length === 1 && subs.subscriptions[0].status === 'pending', 'Transferencia: el pedido queda on-hold y la suscripción pendiente hasta el pago', JSON.stringify(subs));
  await probe('order', { order: blockOrder, status: 'processing' });
  subs = await probe('order_subs', { order: blockOrder });
  check(subs.subscriptions[0]?.status === 'active' && subs.subscriptions[0]?.manual === true, 'Pagado (procesando): la suscripción queda activa y manual', JSON.stringify(subs));

  start('C · pago clásico');
  await request('GET', `/?add-to-cart=${store.product}`, { jar: customer });
  const form = await request('GET', '/pago-clasico/', { jar: customer });
  const processNonce = form.text.match(/name="woocommerce-process-checkout-nonce" value="([^"]+)"/)?.[1];
  check(form.status === 200 && processNonce, 'El pago clásico se pinta con su nonce', `HTTP ${form.status}`);
  const fields = { billing_first_name: 'Ana', billing_last_name: 'Pérez', billing_country: 'MX', billing_address_1: 'Calle 1', billing_city: 'Ciudad de México', billing_state: 'DF', billing_postcode: '01000', billing_phone: '5555555555', billing_email: 'clienta@ejemplo.test', payment_method: 'cod', 'woocommerce-process-checkout-nonce': processNonce || '', _wp_http_referer: '/pago-clasico/', terms: '1', terms_field: '1' };
  const classic = await request('POST', '/?wc-ajax=checkout', { jar: customer, form: fields });
  const classicOrder = Number(classic.json?.redirect?.match(/order-received\/(\d+)/)?.[1] || classic.json?.redirect?.match(/order-received=(\d+)/)?.[1] || 0);
  check(classic.json?.result === 'success' && classicOrder > 0, `Pedido por el pago clásico (#${classicOrder})`, classic.text.slice(0, 400));
  subs = await probe('order_subs', { order: classicOrder });
  check(subs.subscriptions.length === 1, 'El pago clásico crea su suscripción', JSON.stringify(subs));

  start('R · renovación manual anticipada');
  const r = await probe('create', { product: store.product, days: 3 });
  let sub = await probe('sub', { id: r.id });
  const due = sub.next_ts;
  check(sub.status === 'active' && sub.manual && sub.actions.advance.length === 1, 'Suscripción manual activa con su pedido anticipado programado', JSON.stringify(sub.actions));
  check(sub.actions.advance[0]?.at <= Math.floor(Date.now() / 1000) + 120, 'Con el vencimiento a 3 días, el pedido anticipado va de inmediato (10 días antes ya pasó)', JSON.stringify(sub.actions.advance));
  await probe('run', { hook: 'digitalisimo_subscriptions_advance_renewal', id: r.id });
  sub = await probe('sub', { id: r.id });
  check(sub.status === 'active' && sub.orders.length === 1 && sub.orders[0].status === 'pending' && sub.orders[0].cycle === `${r.id}|${due}`, 'Un pedido de renovación pendiente con su ciclo y la suscripción sigue activa', JSON.stringify(sub.orders));
  const again = await probe('direct', { hook: 'advance', id: r.id, due });
  sub = await probe('sub', { id: r.id });
  check(again.result === 'exists' && sub.orders.length === 1, `Pedirlo otra vez no crea otro (${again.result})`);
  let counters = await probe('counters');
  check(counters[`woocommerce_generated_manual_renewal_order:${r.id}`] === 1, 'El aviso con el enlace de pago sale una vez', JSON.stringify(counters));
  const mails = await probe('mails');
  check(mails.some((m) => m.to.includes('clienta@ejemplo.test')), 'La clienta recibe el correo de la renovación', JSON.stringify(mails.slice(-3)));
  check(sub.actions.grace.length === 1 && Math.abs(sub.actions.grace[0].at - (due + 5 * DAY)) < 60, 'Fin de la gracia programado a 5 días del vencimiento (mensual)', JSON.stringify(sub.actions.grace));
  await probe('direct', { hook: 'due', id: r.id });
  sub = await probe('sub', { id: r.id });
  check(sub.status === 'active' && sub.orders.length === 1, 'El día del vencimiento no se suspende ni se crea otro pedido', JSON.stringify({ status: sub.status, orders: sub.orders }));
  const order = sub.orders[0].id;
  await probe('order', { order, status: 'on-hold' });
  sub = await probe('sub', { id: r.id });
  check(sub.status === 'active' && sub.next_ts === due, 'Un pedido on-hold (ficha de OXXO o transferencia sin confirmar) no renueva nada');
  await probe('order', { order, status: 'processing' });
  sub = await probe('sub', { id: r.id });
  const expected = await probe('expect', { id: r.id, due });
  check(sub.status === 'active' && sub.next_ts === expected.next_ts, `Pagado: el próximo pago es un mes después del vencimiento (${sub.next} = ${expected.next})`, JSON.stringify(sub));
  counters = await probe('counters');
  check(counters[`woocommerce_subscription_renewal_payment_complete:${r.id}`] === 1, 'El pago de la renovación se avisa una vez con el gancho del original', JSON.stringify(counters));
  check(sub.actions.grace.length === 0, 'El fin de la gracia de ese ciclo se quita', JSON.stringify(sub.actions.grace));
  await probe('order', { order, status: 'completed' });
  sub = await probe('sub', { id: r.id });
  counters = await probe('counters');
  check(sub.next_ts === expected.next_ts && counters[`woocommerce_subscription_renewal_payment_complete:${r.id}`] === 1, 'Completar el pedido no adelanta otra vez ni repite el aviso');
  check(sub.actions.advance.length === 1 && sub.actions.advance[0].args[1] === expected.next_ts, 'Queda programado el pedido anticipado del ciclo siguiente', JSON.stringify(sub.actions.advance));

  start('G · gracia vencida');
  const g = await probe('create', { product: store.product, days: 3 });
  let gs = await probe('sub', { id: g.id });
  const gdue = gs.next_ts;
  await probe('run', { hook: 'digitalisimo_subscriptions_advance_renewal', id: g.id });
  const graceResult = await probe('direct', { hook: 'grace', id: g.id, due: gdue });
  gs = await probe('sub', { id: g.id });
  check(graceResult.result === 'on-hold' && gs.status === 'on-hold' && Number(gs.overdue) === gdue, 'Sin pago al terminar la gracia: on-hold con la marca de vencida', JSON.stringify({ graceResult, status: gs.status, overdue: gs.overdue }));
  counters = await probe('counters');
  check(counters[`digitalisimo_subscriptions_overdue:${g.id}`] === 1, 'El vencimiento se avisa una vez a los demás módulos');
  await probe('order', { order: gs.orders[0].id, status: 'processing' });
  gs = await probe('sub', { id: g.id });
  const gexpected = await probe('expect', { id: g.id, due: gdue });
  check(gs.status === 'active' && gs.next_ts === gexpected.next_ts && !gs.overdue, `Pagar la reactiva y la fecha sale del vencimiento, no del pago (${gs.next} = ${gexpected.next})`, JSON.stringify(gs));
  counters = await probe('counters');
  check(counters[`woocommerce_subscription_renewal_payment_complete:${g.id}`] === 1, 'La reactivación avisa el pago una sola vez', JSON.stringify(counters));

  start('L · candado');
  const l = await probe('create', { product: store.product, days: 3 });
  const ldue = (await probe('sub', { id: l.id })).next_ts;
  await probe('lock', { id: l.id });
  const locked = await probe('direct', { hook: 'advance', id: l.id, due: ldue });
  let ls = await probe('sub', { id: l.id });
  check(locked.result === 'locked' && ls.orders.length === 0 && ls.actions.advance.some((a) => a.at > Math.floor(Date.now() / 1000) + 200), 'Con el candado ocupado no crea nada y se reprograma en 5 minutos', JSON.stringify({ locked, actions: ls.actions.advance }));
  await probe('unlock', { id: l.id });
  const freed = await probe('direct', { hook: 'advance', id: l.id, due: ldue });
  ls = await probe('sub', { id: l.id });
  // Con la PC cargada, Action Scheduler puede haber corrido ya la acción reprogramada: lo que importa es un solo pedido.
  check(['created', 'exists'].includes(freed.result) && ls.orders.length === 1, `Libre el candado, el pedido existe una sola vez (${freed.result})`, JSON.stringify(ls.orders));

  start('P · registrar pago manual');
  const p = await probe('create', { product: store.yearly, days: 40 });
  let ps = await probe('sub', { id: p.id });
  const pdue = ps.next_ts;
  check(ps.actions.advance.length === 1 && Math.abs(ps.actions.advance[0].at - (pdue - 30 * DAY)) < 120, 'Anual: el pedido anticipado va 30 días antes', JSON.stringify(ps.actions.advance));
  const preview = await probe('preview', { id: p.id, periods: 2 });
  const p2 = await probe('expect', { id: p.id, due: pdue, n: 2 });
  check(preview.covers.length === 2 && preview.next === p2.next, `Vista previa: dos periodos y el próximo pago en ${preview.next}`, JSON.stringify(preview));
  const recorded = await probe('record', { id: p.id, periods: 2, amount: '2000', reference: 'TR-55' });
  ps = await probe('sub', { id: p.id });
  check(Array.isArray(recorded.orders) && recorded.orders.length === 2 && ps.next_ts === p2.next_ts && ps.status === 'active', `Dos periodos pagados y el próximo pago en ${ps.next}`, JSON.stringify({ recorded, next: ps.next }));
  check(ps.orders.every((o) => ['processing', 'completed'].includes(o.status) && o.method === 'digitalisimo_manual'), 'Cada periodo con su pedido pagado con «Pago manual»', JSON.stringify(ps.orders));
  const dup = await probe('record', { id: p.id, periods: 1, amount: '2000', reference: 'TR-55' });
  ps = await probe('sub', { id: p.id });
  check(dup.error_code === 'duplicate' && ps.next_ts === p2.next_ts, 'El mismo pago otra vez (fecha, monto y referencia) no se registra', JSON.stringify(dup));
  check(ps.actions.advance.length === 1 && ps.actions.advance[0].args[1] === p2.next_ts, 'Sólo queda programado el pedido anticipado del ciclo nuevo (los pagados no se crean)', JSON.stringify(ps.actions.advance));

  start('K · la clienta paga el pedido anticipado con la suscripción activa');
  const k = await probe('create', { product: store.product, days: 5 });
  await probe('run', { hook: 'digitalisimo_subscriptions_advance_renewal', id: k.id });
  let ks = await probe('sub', { id: k.id });
  const kdue = ks.next_ts;
  const payPath = (ks.orders[0]?.pay || '').replace(/^https?:\/\/[^/]+/, '');
  const pay = await request('GET', payPath, { jar: customer });
  check([302, 303].includes(pay.status) && !/my-account/.test(pay.headers.location || ''), `El enlace de pago del correo lleva al pago con la suscripción activa (${pay.status} → ${pay.headers.location})`, pay.text.slice(0, 300));
  const kform = await request('GET', '/pago-clasico/', { jar: customer });
  const kNonce = kform.text.match(/name="woocommerce-process-checkout-nonce" value="([^"]+)"/)?.[1];
  check(kform.status === 200 && kNonce && /Plan mensual/.test(kform.text), 'El pago muestra la renovación en el carrito');
  const kpaid = await request('POST', '/?wc-ajax=checkout', { jar: customer, form: { ...fields, payment_method: 'cod', 'woocommerce-process-checkout-nonce': kNonce || '' } });
  const kOrder = Number(kpaid.json?.redirect?.match(/order-received\/(\d+)/)?.[1] || 0);
  check(kpaid.json?.result === 'success' && kOrder === ks.orders[0].id, `Paga el mismo pedido del ciclo (#${kOrder})`, kpaid.text.slice(0, 300));
  ks = await probe('sub', { id: k.id });
  const kexp = await probe('expect', { id: k.id, due: kdue });
  counters = await probe('counters');
  check(ks.status === 'active' && ks.next_ts === kexp.next_ts && ks.orders.length === 1 && counters[`woocommerce_subscription_renewal_payment_complete:${k.id}`] === 1, `Pagado por la clienta: sigue activa, el próximo pago un periodo después del vencimiento (${ks.next}) y un solo aviso`, JSON.stringify({ status: ks.status, next: ks.next, orders: ks.orders }));

  start('K2 · la clienta paga el pedido anticipado por el pago de bloques (Store API)');
  const k2 = await probe('create', { product: store.product, days: 5 });
  await probe('run', { hook: 'digitalisimo_subscriptions_advance_renewal', id: k2.id });
  let k2s = await probe('sub', { id: k2.id });
  const k2due = k2s.next_ts;
  const k2pay = await request('GET', (k2s.orders[0]?.pay || '').replace(/^https?:\/\/[^/]+/, ''), { jar: customer });
  check([302, 303].includes(k2pay.status) && !/my-account/.test(k2pay.headers.location || ''), `El enlace del correo arma el carrito de la renovación (${k2pay.status})`);
  const k2cart = await request('GET', '/?rest_route=/wc/store/v1/cart', { jar: customer });
  const k2nonce = k2cart.headers.nonce || k2cart.headers['x-wc-store-api-nonce'];
  check(k2cart.status === 200 && (k2cart.json?.items || []).length === 1, 'La Store API ve la renovación en el carrito', JSON.stringify((k2cart.json?.items || []).map((i) => i.name)));
  const k2done = await request('POST', '/?rest_route=/wc/store/v1/checkout', { jar: customer, headers: { Nonce: k2nonce }, body: { billing_address: billing, shipping_address: billing, payment_method: 'cod' } });
  k2s = await probe('sub', { id: k2.id });
  const k2exp = await probe('expect', { id: k2.id, due: k2due });
  counters = await probe('counters');
  check(k2done.status === 200 && k2s.status === 'active' && k2s.next_ts === k2exp.next_ts && counters[`woocommerce_subscription_renewal_payment_complete:${k2.id}`] === 1, `Pagado por el pago de bloques: activa, un periodo después del vencimiento y un solo aviso (pedido #${k2done.json?.order_id}, ciclo #${k2s.orders[0]?.id})`, JSON.stringify({ http: k2done.status, body: k2done.text.slice(0, 200), status: k2s.status, next: k2s.next, orders: k2s.orders }));
  check(!k2s.orders.some((o) => ['pending', 'on-hold', 'failed'].includes(o.status)), 'No queda ningún pedido del ciclo sin pagar', JSON.stringify(k2s.orders));

  start('Y · Mi cuenta');
  const mine = await request('GET', '/my-account/suscripciones/', { jar: customer });
  check(mine.status === 200 && mine.text.includes(`/my-account/ver-suscripcion/${r.id}/`), 'Mi cuenta → suscripciones lista las de la clienta con «ver-suscripcion»', `HTTP ${mine.status}`);
  const view = await request('GET', `/my-account/ver-suscripcion/${r.id}/`, { jar: customer });
  check(view.status === 200 && /subscription|suscripci/i.test(view.text), `Mi cuenta → ver-suscripcion/${r.id}`, `HTTP ${view.status}`);
  const other = await request('GET', `/my-account/ver-suscripcion/${r.id}/`, { jar: admin });
  check(other.status === 200, 'Otra cuenta no rompe la página');

  start('X · convivencia con el original (simulado)');
  await probe('fake_original', { mode: 'active' });
  const dormant = await request('GET', '/wp-admin/plugins.php', { jar: admin });
  let coex = await probe('coexistence');
  check(dormant.status === 200 && !coex.own_loaded && coex.original_loaded > 0, 'Con el original activo, el módulo duerme sin cargar nada y el original carga (sin «Cannot declare class»)', JSON.stringify(coex));
  const button = decode(dormant.text.match(/href="([^"]*action=digitalisimo_store_switch[^"]*)"/)?.[1] || '');
  check(button.includes('module=subscriptions') && button.includes('_wpnonce='), 'El aviso de Tienda trae el botón «Usar DIGITALÍSIMO Tienda para Suscripciones»', dormant.text.match(/dormido[\s\S]{0,300}/)?.[0] || 'sin aviso');
  let landing = '';
  if (button) {
    const switched = await request('GET', button.replace(/^https?:\/\/[^/]+/, ''), { jar: admin });
    landing = (switched.headers.location || '').replace(/^https?:\/\/[^/]+/, '');
    check([302, 303].includes(switched.status) && /digitalisimo_store_switched=subscriptions/.test(landing), 'El cambio desactiva el original y vuelve a Digitalisimo → Tienda', `${switched.status} ${switched.headers.location}`);
  }
  coex = await probe('coexistence');
  check(!coex.original_active && coex.own_active, 'El original queda inactivo (no se borra) y el módulo encendido', JSON.stringify(coex));
  const after = await request('GET', landing || '/wp-admin/admin.php?page=digitalisimo-store', { jar: admin });
  check(after.status === 200 && after.text.includes('is now active with the same data') && after.text.includes('ya trabaja con DIGITALÍSIMO Tienda'), 'La carga siguiente confirma el cambio y las tareas programadas', after.text.match(/notice[^>]*>[\s\S]{0,200}/)?.[0] || '');
  const plugins = await request('GET', '/wp-admin/plugins.php', { jar: admin });
  check(plugins.status === 200 && plugins.text.includes('Ya lo hace DIGITALÍSIMO Tienda'), 'En Plugins, el enlace «Activar» del original explica por qué no');
  const blocked = await request('GET', '/wp-admin/plugins.php?action=activate&plugin=woocommerce-subscriptions%2Fwoocommerce-subscriptions.php&_wpnonce=x', { jar: admin });
  coex = await probe('coexistence');
  check(blocked.status === 200 && blocked.text.includes('No se activó') && !coex.original_active, 'Activar el original desde Plugins se detiene y se explica', `${blocked.status} ${blocked.text.slice(0, 200)}`);
  const state2 = await probe('state');
  check(state2.active && (state2.outbound || []).length === 0, `Activo de nuevo y el módulo no pidió nada fuera del sitio (WordPress y WooCommerce sí: ${(state2.outbound_core || []).join(', ') || 'nada'})`, JSON.stringify(state2.outbound));
} catch (e) {
  check(false, `El ensayo se detuvo: ${e.message}`, e.stack);
}
writeFileSync(`${dir}/result.json`, JSON.stringify({ hpos: hposMode, failures, results }, null, 2));
log(failures ? `== ${failures} fallas (HPOS ${hposMode})` : `== todo bien (HPOS ${hposMode})`);
process.exit(failures ? 1 : 0);
