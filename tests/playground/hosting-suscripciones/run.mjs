// Ensayo de la renovación automática con Mercado Pago de DIGITALÍSIMO Hosting contra el Playground que levantó
// hosting-suscripciones.sh (WooCommerce real fijado, IVA 16 % de México en su tabla de impuestos; Webuzo, Namecheap y
// Mercado Pago simulados por la sonda; nada sale del sitio):
//   T  tienda: un plan anual y el .com (registro 300, renovación 509), dos clientas con cuenta; una compra pagada y
//      aprovisionada por la cola real de Action Scheduler
//   C  ajustes: la sección «Renovación automática (Mercado Pago)» en Digitalisimo → Hosting, credenciales cifradas y el
//      endpoint «Mis servicios» registrado en WooCommerce
//   A  Mi cuenta por la REST real de WordPress: otra clienta no puede, sin sesión no se puede, la dueña activa; la
//      suscripción lleva el monto con IVA (2,330.44) y el primer cobro 12 días antes del vencimiento
//   W  webhook por HTTP real: firma inválida 401 sin cola; válida 200 y una tarea; la tarea consulta la API, crea el pedido
//      de WooCommerce con su IVA calculado por WooCommerce, lo marca pagado con el número de pago y la renovación de siempre
//      extiende un año y renueva el dominio una sola vez; el mismo aviso otra vez no duplica
//   M  Mi cuenta → Mis servicios: la dueña ve su tarjeta y el botón, otra clienta no ve nada; al navegador sólo la clave
//      pública
//   O  con el plugin oficial de Mercado Pago cargado y con sus credenciales (sin claves propias ni webhook): en su modo
//      prueba una clienta no puede activar (403); en producción los ajustes sólo dicen qué cuenta usan, el alta va con su
//      token, al navegador su clave pública, y la revisión de cada hora (WP-Cron) aplica el cobro sin webhook
// Escribe <dir>/result.txt y result.json; sale 1 si algo falla. Uso: node run.mjs <puerto> <host> <dir>
import http from 'node:http';
import crypto from 'node:crypto';
import { appendFileSync, readFileSync, writeFileSync } from 'node:fs';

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
  const res = await request('GET', `/?${new URLSearchParams({ digi_hp: step, token, ...args })}`);
  if (res.status !== 200 || !res.json) throw new Error(`sonda ${step}: HTTP ${res.status} ${res.text.slice(0, 400)}`);
  return res.json;
};
// El aviso de Mercado Pago por HTTP real, firmado como lo firma Mercado Pago (o con otra clave).
async function webhook(type, id, secret) {
  const ts = String(Math.floor(Date.now() / 1000));
  const rid = crypto.randomUUID();
  const v1 = crypto.createHmac('sha256', secret).update(`id:${String(id).toLowerCase()};request-id:${rid};ts:${ts};`).digest('hex');
  return request('POST', `/?rest_route=${encodeURIComponent('/digitalisimo-hosting/v1/mercadopago')}&data.id=${encodeURIComponent(id)}&type=${type}`, { headers: { 'x-signature': `ts=${ts},v1=${v1}`, 'x-request-id': rid }, body: { action: 'created', type, data: { id: String(id) }, user_id: 999, live_mode: false } });
}
const near = (a, b, tol = 300) => Math.abs(Number(a) - Number(b)) <= tol;

try {
  start('Tienda y compra');
  const store = await probe('store');
  const { plan, com } = store.products;
  const { ana, beto } = store.users;
  log(`   WooCommerce ${store.woocommerce}`);
  const buy = await probe('buy', { plan, com, domain: 'renueva.com', customer: ana });
  await probe('run');
  let s = await probe('state', { id: buy.order });
  const svc = s.order.service;
  s = await probe('state', { id: buy.order, svc });
  check(s.order.status === 'completed' && s.service.status === 'active' && s.service.domain === 'renueva.com', 'La compra pagada se aprovisiona por la cola real (servicio activo)', JSON.stringify(s.order));
  const exp = Number(s.service.expires);

  start('Ajustes');
  const mp = await probe('mp');
  check(mp.on && !mp.raw_has_token, 'Encendida con su token, guardado cifrado (no en claro en la opción)', JSON.stringify(mp));
  check(mp.query_vars.includes('mis-servicios'), 'WooCommerce registra el endpoint «Mis servicios» de Mi cuenta', JSON.stringify(mp.query_vars));
  const set = await probe('settings');
  check(set.html.includes('Renovación automática (Mercado Pago)') && !set.html.includes(secrets().mp_token) && !set.html.includes(secrets().mp_secret) && set.html.includes('digitalisimo-hosting/v1/mercadopago'), 'Digitalisimo → Hosting muestra la sección con la URL del webhook y las credenciales enmascaradas');

  start('Mi cuenta: activar');
  const t1 = (await probe('token')).token;
  let a = await probe('action', { as: beto, svc, op: 'activate', tok: t1 });
  check(a.status === 404, 'Otra clienta no puede activar el servicio ajeno (404)', JSON.stringify(a));
  a = await probe('action', { as: 0, svc, op: 'activate', tok: t1 });
  check(a.status === 401, 'Sin sesión, la REST no deja pasar (401)', JSON.stringify(a));
  a = await probe('action', { as: ana, svc, op: 'activate', tok: t1 });
  check(a.status === 200 && a.data.ok, 'La dueña la activa desde Mi cuenta', JSON.stringify(a));
  s = await probe('state', { svc });
  const post = s.mp_calls.filter((c) => c.method === 'POST' && c.path === '/preapproval');
  const ar = post[0]?.body?.auto_recurring || {};
  check(post.length === 1 && post[0].auth_ok && !post[0].in_url && post[0].idem, 'Una suscripción en Mercado Pago, con el token en la cabecera y clave de idempotencia', JSON.stringify(post));
  check(ar.transaction_amount === 2330.44 && ar.frequency === 12 && ar.frequency_type === 'months' && near(Date.parse(ar.start_date) / 1000, exp - 12 * 86400), 'Monto con el IVA de WooCommerce (1,500 + 509 de renovación) × 1.16 = 2,330.44, cada 12 meses, primer cobro 12 días antes', JSON.stringify(ar));
  check(s.service.billing === 'auto', 'El servicio queda con renovación automática');
  const pre = Object.keys(s.subs).length ? s.subs.main.id : '';

  start('Webhook y cobro');
  let w = await webhook('subscription_authorized_payment', '123', 'otra-clave');
  s = await probe('state', { svc });
  check(w.status === 401 && !s.event_pending, 'Firma con otra clave: 401 y nada en la cola', `${w.status} ${w.text.slice(0, 200)}`);
  const ap = await probe('ap', { pre });
  w = await webhook('subscription_authorized_payment', ap.ap, secrets().mp_secret);
  s = await probe('state', { svc });
  check(w.status === 200 && s.event_pending, 'Firma válida: 200 y la tarea en Action Scheduler', `${w.status} ${w.text.slice(0, 200)}`);
  await probe('run');
  s = await probe('state', { svc });
  const rid = Number(s.service.last_renewal_order);
  const r = await probe('state', { id: rid, svc });
  check(r.order && r.order.method === 'digitalisimo_mp_auto' && r.order.txn === String(ap.payment) && r.order.paid && r.order.status === 'completed', 'El cobro crea el pedido «Mercado Pago (renovación automática)» con el número de pago, pagado y completado', JSON.stringify(r.order));
  check(r.order && near(r.order.total, 2330.44, 0.02) && near(r.order.tax, 321.44, 0.02) && r.order.items.some((i) => near(i.total, 509, 0.01)), 'WooCommerce calcula el desglose: total 2,330.44 con 321.44 de IVA; el dominio a su precio de renovación (509)', JSON.stringify(r.order));
  check(near(r.service.expires, exp + 365 * 86400, 2 * 86400) && r.nc_calls.filter((c) => c.cmd === 'namecheap.domains.renew').length === 1, 'La renovación de siempre: un año más y el dominio renovado una vez', JSON.stringify(r.nc_calls.map((c) => c.cmd)));
  await webhook('subscription_authorized_payment', ap.ap, secrets().mp_secret);
  await probe('run');
  const r2 = await probe('state', { svc });
  check(Number(r2.service.last_renewal_order) === rid && r2.nc_calls.filter((c) => c.cmd === 'namecheap.domains.renew').length === 1 && near(r2.service.expires, r.service.expires, 5), 'El mismo aviso otra vez no crea otro pedido ni renueva dos veces');

  start('Mi cuenta → Mis servicios');
  const mine = await probe('account', { as: ana });
  check(mine.html.includes('renueva.com') && mine.html.includes('Visa •••• 4242') && mine.html.includes('Cambiar tarjeta') && Object.values(mine.menu).includes('Mis servicios'), 'La dueña ve su servicio, su tarjeta, «Cambiar tarjeta» y el menú «Mis servicios»', mine.html.slice(0, 600));
  check(mine.localized.includes('APP_USR-pub-ensayo') && !mine.localized.includes(secrets().mp_token), 'Al navegador va la clave pública, nunca el access token', mine.localized.slice(0, 300));
  const other = await probe('account', { as: beto });
  check(!other.html.includes('renueva.com'), 'Otra clienta no ve servicios ajenos');
  const all = JSON.stringify(await probe('state', { svc, id: rid }));
  check(!all.includes(secrets().mp_token) && !all.includes(secrets().mp_secret), 'El token y la clave secreta no aparecen en notas, correos ni el servicio');

  start('Plugin oficial de Mercado Pago, sin webhook');
  let off = await probe('official', { mode: 'test' });
  const buy2 = await probe('buy', { plan, com, domain: 'oficial.com', customer: ana });
  await probe('run');
  const svc2 = (await probe('state', { id: buy2.order })).order.service;
  a = await probe('action', { as: ana, svc: svc2, op: 'activate', tok: (await probe('token')).token });
  const tmine = await probe('account', { as: ana });
  check(a.status === 403 && !tmine.html.includes('Activar renovación automática'), 'En modo prueba del plugin oficial una clienta no ve ni puede activar la renovación automática (403)', JSON.stringify(a));
  off = await probe('official', { mode: 'live' });
  const st = await probe('official_state');
  check(!off.raw_has_token && st.official && st.on && st.live && st.public_key_is_official && st.hourly && !st.secret, 'Con el plugin oficial cargado y con credenciales: usa su cuenta y su modo, nada se copia a la opción propia y está programada la revisión de cada hora', JSON.stringify({ off, st }));
  const set2 = await probe('settings');
  check(set2.html.includes('Usando la cuenta del plugin de Mercado Pago (producción · México)') && !set2.html.includes('hosting_mp[test_access_token]') && !set2.html.includes('hosting_mp[mode]') && !set2.html.includes(secrets().mp_token) && !set2.html.includes('TEST-pub-oficial') && !set2.html.includes('APP_USR-pub-oficial'), 'Digitalisimo → Hosting sólo dice qué cuenta usa (sin campos de claves ni las claves)', set2.html.slice(set2.html.indexOf('Renovación automática (Mercado Pago)'), set2.html.indexOf('Renovación automática (Mercado Pago)') + 900));
  const t2 = (await probe('token')).token;
  const n0 = (await probe('state', {})).mp_calls.length;
  a = await probe('action', { as: ana, svc: svc2, op: 'activate', tok: t2 });
  s = await probe('state', { svc: svc2 });
  const calls2 = s.mp_calls.slice(n0);
  check(a.status === 200 && a.data.ok && calls2.length && calls2.every((c) => c.auth_ok && !c.in_url), 'El alta va a Mercado Pago con el access token del plugin oficial (sólo en la cabecera)', JSON.stringify({ a, calls2 }));
  const mine2 = await probe('account', { as: ana });
  check(mine2.localized.includes('APP_USR-pub-oficial') && !mine2.localized.includes(secrets().mp_token), 'Al navegador va la clave pública del plugin oficial, nunca su access token', mine2.localized.slice(0, 300));
  const exp2 = Number(s.service.expires);
  const ap2 = await probe('ap', { pre: s.subs.main.id });
  await probe('hourly', { now: String(exp2 - 12 * 86400 + 3600) });
  await probe('run');
  s = await probe('state', { svc: svc2 });
  check(near(s.service.expires, exp2 + 365 * 86400, 2 * 86400) && s.event_pending === false, 'Sin webhook, la revisión de cada hora encuentra el cobro y renueva un año', JSON.stringify({ exp2, now: s.service.expires, ap2 }));
  const mails = JSON.stringify(s.mails);
  check(!mails.includes('encontrado por la conciliación'), 'Sin webhook no se le pide al dueño revisarlo', mails.slice(0, 400));
} catch (e) {
  check(false, 'El ensayo terminó sin excepciones', e.stack || String(e));
}
writeFileSync(`${dir}/result.json`, JSON.stringify({ checks: results.length, failures, results }, null, 1));
log(failures ? `${failures} FALLAS de ${results.length}` : `TODO BIEN: ${results.length} comprobaciones`);
process.exit(failures ? 1 : 0);
