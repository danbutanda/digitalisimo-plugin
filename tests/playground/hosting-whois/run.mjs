// Ensayo de la consulta WHOIS contra el Playground que levantó hosting-whois.sh:
//   P  las páginas del shortcode y del elemento atómico: el mismo cuadro, sus archivos y el buscador en su plantilla
//   N  ?dominio= lleva noindex (etiqueta y cabecera) y la página normal no; el dominio no aparece como enlace
//   R  la ruta: sin nonce ni cabecera 403; registrado, libre, .com.mx, «no se pudo» y «sin consulta»; límite 429; lo
//      guardado no dice qué se buscó
//   C  con Chrome: consulta, registrar y transferir en escritorio (1280) y celular (390), con capturas
//   V  (REAL=1) consultas de verdad, una cada 4 s
// Uso: node run.mjs <puerto> <dir>
import { appendFileSync, existsSync, readFileSync, readdirSync } from 'node:fs';
import { homedir } from 'node:os';
import { pathToFileURL } from 'node:url';

const [port, dir] = process.argv.slice(2);
const base = `http://127.0.0.1:${port}`;
const token = readFileSync(`${dir}/probe/token.txt`, 'utf8').trim();
const shots = process.env.SHOTS;
let failures = 0; let checks = 0;
const log = (s) => { appendFileSync(`${dir}/result.txt`, `${s}\n`); console.log(s); };
const check = (ok, what, detail = '') => { checks++; if (!ok) failures++; log(`${ok ? 'ok' : 'FALLA'} · ${what}${ok || !detail ? '' : ` · ${String(detail).slice(0, 900)}`}`); return !!ok; };
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
const probe = async (step, args = {}) => { const r = await fetch(`${base}/?${new URLSearchParams({ digi_hw: step, token, ...args })}`); const t = await r.text(); try { return JSON.parse(t); } catch { throw new Error(`sonda ${step}: ${r.status} ${t.slice(0, 300)}`); } };
const page = async (id, extra = '') => { const r = await fetch(`${base}/?page_id=${id}${extra}`); return { html: await r.text(), robots: r.headers.get('x-robots-tag') || '' }; };
const ask = async (q, headers = { 'X-Digitalisimo-Whois': '1' }, nonce) => { const r = await fetch(`${base}/?rest_route=/digitalisimo-hosting/v1/whois`, { method: 'POST', headers: { 'Content-Type': 'application/json', Origin: base, ...headers }, body: JSON.stringify({ q, ...(nonce ? { nonce } : {}) }) }); return { code: r.status, d: await r.json().catch(() => ({})) }; };

const store = await probe('store');
log(`== P · ${JSON.stringify(store)}`);
check(store.widget === true, 'El elemento e-digitalisimo-whois está registrado en el editor atómico');
await probe('mode', { real: '0' });
const bare = await page(store.pages.shortcode); const atomic = await page(store.pages.atomic);
for (const [name, p, button] of [['shortcode', bare, 'Consultar</button>'], ['elemento atómico', atomic, 'Consultar dominio</button>']]) {
  check(p.html.includes('data-digitalisimo-whois') && p.html.includes(button) && p.html.includes('assets/whois.js') && p.html.includes('assets/whois.css') && p.html.includes('window.digitalisimoWhois='), `Página del ${name}: cuadro, hoja, script y configuración`);
  check((p.html.match(/<template id="digitalisimo-whois-finder">/g) || []).length === 1 && p.html.includes('assets/finder.js'), `Página del ${name}: el buscador va una vez, dentro de su plantilla`);
}
log('== N');
check(!/noindex/.test(bare.html.match(/<meta name='robots'[^>]*>/)?.[0] || '') && !bare.robots, 'La página normal se puede indexar');
const linked = await page(store.pages.shortcode, '&dominio=ejemplo.com');
check(/<meta name='robots'[^>]*noindex/.test(linked.html) && linked.robots.includes('noindex') && linked.html.includes('value="ejemplo.com"'), 'Con ?dominio=: noindex en la etiqueta y en la cabecera, y el dominio puesto', `${linked.robots} ${linked.html.match(/<meta name='robots'[^>]*>/)?.[0]}`);
const evil = await page(store.pages.shortcode, `&dominio=${encodeURIComponent('"><script>window.pwned=1</script>')}`);
check(!evil.html.includes('<script>window.pwned'), 'Un ?dominio= con HTML sale escapado');
log('== R');
check((await ask('ejemplo.com', {})).code === 403 && (await ask('ejemplo.com', { 'X-Digitalisimo-Whois': '1', Origin: 'https://otro.test' })).code === 403, 'Sin nonce ni cabecera, o desde otro sitio: 403');
const nonce = JSON.parse(bare.html.match(/window\.digitalisimoWhois=(\{.*?\});/)[1]).nonce;
let r = await ask('ejemplo.com', {}, nonce);
check(r.code === 200 && r.d.status === 'registered' && r.d.registrar && r.d.expires?.days_text && r.d.nameservers.length && r.d.offers.transfer?.price_text === '$250' && r.d.offers.others, 'Registrado, con el nonce de la página', JSON.stringify(r.d));
r = await ask('un-nombre-libre.com'); check(r.d.status === 'available' && r.d.offers.register === true, 'Libre y a la venta', JSON.stringify(r.d));
r = await ask('negocio.com.mx'); check(r.d.status === 'registered' && r.d.expires && r.d.created, '.com.mx por el puerto 43', JSON.stringify(r.d));
r = await ask('caido.mx'); check(r.d.status === 'error' && r.d.retry && !Object.keys(r.d.offers).length, 'Registro caído: «no pudimos consultar», sin botones de compra', JSON.stringify(r.d));
r = await ask('algo.noexiste'); check(r.d.status === 'unsupported' && /^Todavía no podemos consultar/.test(r.d.headline), 'Extensión que no se puede consultar', JSON.stringify(r.d));
r = await ask('tienda.ejemplo.com'); check(r.code === 400 && /dominio principal/.test(r.d.message), 'Un subdominio se explica', JSON.stringify(r.d));
const kept = JSON.stringify((await probe('stored')).rows);
check(kept.length > 100 && !/ejemplo\.com|un-nombre-libre|negocio\.com|caido\.mx|127\.0\.0\.1/.test(kept), 'Lo guardado en la base no dice qué dominios se buscaron ni quién', kept);
await probe('mode', { real: '0', rate: '1' }); // ritmo de 1 por minuto y cupo de 4 por registro: Playground tarda segundos por petición
let last; for (let i = 0; i < 4; i++) last = await ask(`insiste-${i}.com`);
check(last.code === 429 && /Espera un minuto/.test(last.d.message) && (await ask('negocio.com.mx')).code === 200, 'El visitante que insiste con .com recibe 429; .mx sigue', JSON.stringify(last));

log('== C');
const chrome = process.env.CHROME_PATH || '/usr/bin/google-chrome';
const npx = `${homedir()}/.npm/_npx`;
const found = existsSync(npx) ? readdirSync(npx).map((d) => `${npx}/${d}/node_modules/puppeteer-core`).find((d) => existsSync(`${d}/package.json`)) : '';
const pptr = process.env.PUPPETEER_PATH ? `${process.env.PUPPETEER_PATH.replace(/\/$/, '')}/puppeteer-core` : found;
let browser = null;
if (existsSync(chrome) && pptr) {
  const entry = ['/lib/puppeteer/puppeteer-core.js', '/lib/esm/puppeteer/puppeteer-core.js'].map((f) => pptr + f).find(existsSync);
  browser = await (await import(pathToFileURL(entry).href)).default.launch({ executablePath: chrome, headless: true, args: ['--no-sandbox', '--disable-gpu'] });
} else log('AVISO: sin Chrome o puppeteer-core, no hay capturas.');
const errors = [];
const open = async (url, width) => { const p = await browser.newPage(); await p.setViewport({ width, height: width < 600 ? 844 : 900, deviceScaleFactor: width < 600 ? 2 : 1, isMobile: width < 600, hasTouch: width < 600 }); p.on('pageerror', (e) => errors.push(e.message)); await p.goto(base + url, { waitUntil: 'load', timeout: 400000 }); return p; };
const wait = (p, sel, t) => p.waitForFunction((s, x) => (document.querySelector(s)?.textContent || '').includes(x), { timeout: 180000 }, sel, t);
const lookup = async (p, q) => { await p.$eval('.digitalisimo-whois__input', (i, v) => { i.value = v; }, q); await p.click('.digitalisimo-whois__submit'); await wait(p, '.digitalisimo-whois__status', q); };
const shot = (p, name) => p.screenshot({ path: `${shots}/${name}.png`, fullPage: true });
const fits = (p) => p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth);
if (browser) {
  for (const [device, width] of [['escritorio', 1280], ['celular', 390]]) {
    await probe('mode', { real: '0' });
    let p = await open(`/?page_id=${store.pages.shortcode}&dominio=ejemplo.com`, width);
    await wait(p, '.digitalisimo-whois__status', 'ya está registrado');
    check(await fits(p), `${device}: ?dominio= consulta al cargar y no desborda`); await shot(p, `${device}-1-registrado`);
    await p.click('.digitalisimo-whois__tech summary'); await shot(p, `${device}-2-detalle-tecnico`);
    await lookup(p, 'caido.mx'); check(!!(await p.$('.digitalisimo-whois__card.is-error')), `${device}: sin respuesta`); await shot(p, `${device}-3-sin-respuesta`);
    await lookup(p, 'algo.noexiste'); await shot(p, `${device}-4-sin-consulta-publica`);
    await p.close();
    p = await open(`/?page_id=${store.pages.atomic}`, width);
    await shot(p, `${device}-5-atomico-vacio`);
    await lookup(p, 'un-nombre-libre.com'); check(!!(await p.$('.digitalisimo-whois__card.is-available')) && await fits(p), `${device}: elemento atómico, dominio libre`); await shot(p, `${device}-6-atomico-libre`);
    await p.click('.digitalisimo-whois__action'); await wait(p, '.digitalisimo-finder__main-domain', 'un-nombre-libre.com');
    check(await fits(p), `${device}: registrar abre el buscador con el dominio y su precio`); await shot(p, `${device}-7-registrar`);
    await p.close();
  }
  await probe('mode', { real: '0' });
  const admin = await browser.newPage(); await admin.goto(`${base}/?${new URLSearchParams({ digi_hw: 'login', token })}`, { waitUntil: 'load', timeout: 400000 });
  await admin.goto(`${base}/?page_id=${store.pages.shortcode}&dominio=ejemplo.com`, { waitUntil: 'load', timeout: 400000 }); await wait(admin, '.digitalisimo-whois__status', 'ya está registrado');
  check((await admin.$('#wpadminbar')) && (await admin.evaluate(() => window.digitalisimoWhois.nonce)) === nonce, 'Con la sesión iniciada consulta igual, y la ficha de la página es la misma que vale sin sesión');
  check(!errors.length, 'Sin errores de JavaScript', errors.join(' | '));
}

if (process.env.REAL === '1') {
  log('== V · consultas reales');
  await probe('mode', { real: '1' });
  const list = (process.env.REAL_DOMAINS || 'example.com un-dominio-que-nadie-tiene-7f3k.com nic.lat google.com.mx').split(/\s+/).filter(Boolean);
  for (const q of list) {
    const t = Date.now(); const x = await ask(q); const d = x.d;
    log(`   ${q}: ${d.status || x.code} · ${d.registrar || '—'} · alta ${d.created?.date || '—'} · vence ${d.expires ? `${d.expires.date} (${d.expires.days_text})` : '—'} · cambio ${d.updated?.date || '—'} · DNS ${(d.nameservers || []).length} · DNSSEC ${d.dnssec?.state || '—'} · estados ${(d.states || []).map((s) => s.title).join('; ') || '—'} · ${(d.technical || []).find((y) => y.label === 'Fuente')?.value || d.message} · ${Date.now() - t} ms`);
    await sleep(4000);
  }
  log(`   directorio de IANA guardado: ${(await probe('stored')).directory} extensiones`);
  if (browser) for (const [device, width] of [['escritorio', 1280], ['celular', 390]]) {
    const q = process.env.REAL_SHOT || 'google.com.mx';
    const p = await open(`/?page_id=${store.pages.shortcode}&dominio=${q}`, width); await wait(p, '.digitalisimo-whois__status', q); await shot(p, `${device}-8-real`); await p.close();
  }
}
if (browser) await browser.close();
log(`Consulta WHOIS en Playground: ${checks} comprobaciones, ${failures} fallas.`);
process.exit(failures ? 1 : 0);
