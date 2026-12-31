// Consulta WHOIS de DIGITALÍSIMO Hosting en Chrome real (sin interfaz), a 375 px, sobre tests/fixtures/hosting-whois.html
// (el marcado de [digitalisimo_whois], sus hojas y sus scripts, con el servidor simulado): resultado sin recargar, las
// cuatro respuestas distintas, un fallo jamás se ve como libre, «Intentar de nuevo», el buscador que se abre ahí mismo,
// ?dominio= en la dirección, lo recibido se pinta como texto, contraste de 4.5:1 en claro (con el gris de fábrica del kit,
// #7A7A7A) y en oscuro, sin tocar el texto sobre una foto, un degradado o un vídeo, sin desbordar; el foco del teclado pasa al resultado y el buscador abierto aquí carga el carrito.
// Sin Chrome o sin puppeteer-core (CI), se salta con un aviso. CHROME_PATH y PUPPETEER_PATH cambian las rutas.
// Uso: timeout 180 node tests/hosting-whois-chrome.mjs
import assert from 'node:assert/strict';
import { existsSync, readdirSync } from 'node:fs';
import { pathToFileURL } from 'node:url';
import { homedir } from 'node:os';

const chrome = process.env.CHROME_PATH || '/usr/bin/google-chrome';
const npx = `${homedir()}/.npm/_npx`;
const found = existsSync(npx) ? readdirSync(npx).map((d) => `${npx}/${d}/node_modules/puppeteer-core`).find((d) => existsSync(d + '/package.json')) : '';
const pptrDir = process.env.PUPPETEER_PATH ? process.env.PUPPETEER_PATH.replace(/\/$/, '') + '/puppeteer-core' : found;
if (!existsSync(chrome) || !pptrDir || !existsSync(pptrDir + '/package.json')) {
  console.log(`AVISO: se salta la prueba en Chrome de la consulta WHOIS (sin ${existsSync(chrome) ? 'puppeteer-core' : 'Chrome'}).`);
  process.exit(0);
}
const entry = ['/lib/puppeteer/puppeteer-core.js', '/lib/esm/puppeteer/puppeteer-core.js'].map((f) => pptrDir + f).find(existsSync);
const { default: puppeteer } = await import(pathToFileURL(entry).href);
const fixture = new URL('./fixtures/hosting-whois.html', import.meta.url).href;
let checks = 0;
const ok = (value, message) => { assert.ok(value, message); checks++; console.log(`ok · ${message}`); };

// Contraste WCAG entre dos colores calculados por Chrome (rgb/rgba).
const contrast = (a, b) => {
  const p = (s) => s.match(/[\d.]+/g).slice(0, 3).map(Number);
  const l = (c) => { const f = (v) => { const s = v / 255; return s <= 0.03928 ? s / 12.92 : ((s + 0.055) / 1.055) ** 2.4; }; const [r, g, bb] = p(c); return 0.2126 * f(r) + 0.7152 * f(g) + 0.0722 * f(bb); };
  const x = l(a); const y = l(b); return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05);
};

const browser = await puppeteer.launch({ executablePath: chrome, headless: true, args: ['--no-sandbox', '--allow-file-access-from-files', '--disable-gpu'] });
const errors = [];
const C = '.digitalisimo-whois__';
const open = async (query = '', width = 375) => {
  const page = await browser.newPage();
  await page.setViewport({ width, height: 740, deviceScaleFactor: 1, isMobile: width < 600, hasTouch: width < 600 });
  page.on('pageerror', (e) => errors.push(e.message));
  await page.goto(fixture + query, { waitUntil: 'load' });
  return page;
};
const text = (page, sel) => page.$eval(sel, (e) => e.textContent);
const waitText = (page, sel, t) => page.waitForFunction((s, x) => (document.querySelector(s)?.textContent || '').includes(x), { timeout: 5000 }, sel, t);
const ask = async (page, q, expect) => { await page.$eval('#dhw-1', (i, v) => { i.value = v; }, q); await page.click(`${C}submit`); await waitText(page, `${C}status`, expect); };
const labels = (page) => page.$$eval(`${C}actions > *`, (b) => b.map((x) => x.textContent));
const low = (page) => page.evaluate(() => {
  const p = (s) => s.match(/[\d.]+/g).map(Number);
  const l = (c) => { const f = (v) => { const s = v / 255; return s <= 0.03928 ? s / 12.92 : ((s + 0.055) / 1.055) ** 2.4; }; return 0.2126 * f(c[0]) + 0.7152 * f(c[1]) + 0.0722 * f(c[2]); };
  const out = [];
  document.querySelectorAll('.digitalisimo-whois *').forEach((e) => {
    if (!e.checkVisibility() || ![...e.childNodes].some((n) => n.nodeType === 3 && n.textContent.trim())) return;
    let bg = [255, 255, 255];
    for (let n = e; n; n = n.parentElement) { const b = p(getComputedStyle(n).backgroundColor); if (b.length < 4 || b[3] > 0.5) { bg = b; break; } }
    const x = l(p(getComputedStyle(e).color)); const y = l(bg); const r = (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05);
    if (r < 4.5) out.push(`${e.className || e.tagName} ${r.toFixed(2)}`);
  });
  return out;
});
try {
  const page = await open();
  await page.evaluate(() => { window.sameDocument = true; });
  const wide = () => page.evaluate(() => document.documentElement.scrollWidth);
  ok((await wide()) <= 375 && (await page.evaluate(() => window.log.length)) === 0, '375 px: cabe a lo ancho y no consulta nada al cargar');

  await page.type('#dhw-1', 'ejemplo.com');
  await page.tap(`${C}submit`);
  await waitText(page, `${C}status`, 'ejemplo.com: Este dominio ya está registrado');
  const sent = await page.evaluate(() => window.log[0]);
  ok(sent.method === 'POST' && sent.body.q === 'ejemplo.com' && sent.body.nonce === 'n-whois' && sent.headers['X-Digitalisimo-Whois'] === '1' && !sent.url.includes('ejemplo'), 'El dominio va en el cuerpo de un POST, con el nonce y la cabecera propia, nunca en la dirección');
  ok(await page.evaluate(() => window.sameDocument === true), 'El resultado sale sin recargar la página');
  const facts = await text(page, `${C}facts`);
  ok(['10 de enero de 2027', 'Faltan 12 días', 'Registrador de Ejemplo, Inc.', '14 de agosto de 1995', '14 de agosto de 2026', 'ns2.ejemplo.net', 'DNSSECActivoLas respuestas'].every((t) => facts.includes(t)), 'Vencimiento con días, registrador, alta, última modificación, DNS y DNSSEC');
  ok(await page.$eval(`${C}status`, (e) => e.getBoundingClientRect().width <= 1 && e.getAttribute('role') === 'status'), 'El aviso no repite a la vista lo que ya dice el resultado; el lector de pantalla sí lo anuncia');
  ok((await text(page, `${C}states`)).includes('No se puede cambiar de empresa'), 'Los estados van explicados en palabras');
  ok((await page.$eval(`${C}tech`, (d) => d.open)) === false && (await text(page, `${C}tech`)).includes('Registro DS'), 'El detalle técnico está plegado');
  ok((await wide()) <= 375, `Con un resultado de nombres largos tampoco desborda (${await wide()} px)`);
  await page.$eval(`${C}tech`, (d) => { d.open = true; });
  ok((await wide()) <= 375, 'Ni con el detalle técnico abierto');
  ok((await page.$$eval('.digitalisimo-whois button,.digitalisimo-whois a,.digitalisimo-whois summary', (b) => b.filter((x) => x.getBoundingClientRect().height < 44).length)) === 0, 'Botones, enlaces y el plegado miden al menos 44 px de alto');
  let bad = await low(page); ok(!bad.length, `Todo el texto con contraste de 4.5:1 en claro ${bad}`);
  ok(JSON.stringify(await labels(page)) === '["Transferir mi dominio","Ver otras extensiones"]' && (await text(page, `${C}offer`)).includes('$250') && (await page.$eval('a.digitalisimo-whois__action', (a) => a.href)) === 'https://tienda.test/transferir/', 'Registrado: transferirlo (con su precio) u otras extensiones');

  await ask(page, 'libre.com', 'no está registrado');
  ok((await page.$(`${C}card.is-available`)) && JSON.stringify(await labels(page)) === '["Registrar este dominio"]' && !(await page.$(`${C}facts`)), 'Libre: lo dice, y sólo ofrece registrarlo');
  await page.click(`${C}action`);
  await waitText(page, '.digitalisimo-finder__status', 'libre.com está disponible');
  const f = await page.evaluate(() => window.log.filter((x) => x.url.endsWith('/finder')).map((x) => x.body.q));
  ok(JSON.stringify(f) === '["libre.com"]' && (await text(page, '.digitalisimo-finder__main-domain')) === 'libre.com' && (await wide()) <= 375, 'Registrar abre ahí mismo el buscador de siempre, ya con el dominio buscado');
  await page.click(`${C}action`);
  ok((await page.$$('.digitalisimo-finder')).length === 1, 'Otro toque no abre un segundo buscador');

  // Lo que no es «libre» nunca lo parece.
  await ask(page, 'caido.mx', 'No pudimos consultar');
  ok((await page.$(`${C}card.is-error`)) && !(await page.$(`${C}card.is-available`)) && (await text(page, `${C}message`)).includes('no quiere decir que esté libre') && JSON.stringify(await labels(page)) === '["Intentar de nuevo","Consultarlo en el sitio del registro"]', 'Sin respuesta del registro: lo dice, permite reintentar y enlaza al registro');
  await page.click(`${C}action`); await waitText(page, `${C}status`, 'ya está registrado');
  ok((await text(page, `${C}facts`)).includes('El registro no lo informa'), '«Intentar de nuevo» repite la consulta; un dato que falta se dice');
  await ask(page, 'libre.es', 'Todavía no podemos consultar');
  ok((await page.$(`${C}card.is-unsupported`)) && (await page.$eval('a.digitalisimo-whois__action', (a) => a.href + a.rel)) === 'https://www.dominios.es/noopener nofollow', 'Extensión que no se puede consultar: respuesta propia');
  await ask(page, 'parcial.mx', 'ya está registrado');
  ok((await text(page, `${C}message`)).includes('no nos dio sus datos') && !(await text(page, `${C}facts`)).includes('Vence'), 'Confirmado sólo por DNS: no inventa fechas ni registrador');
  for (const [q, t] of [['malo', 'Escribe el dominio completo'], ['muchas.com', 'Espera un minuto'], ['roto.com', 'No pudimos consultar'], ['sinred.com', 'Revisa tu conexión']]) {
    await ask(page, 'libre.com', 'no está registrado'); await ask(page, q, t);
    ok((await text(page, `${C}results`)) === '' && !(await page.$eval(`${C}submit`, (b) => b.disabled)), `${q}: sólo el aviso, sin dejar el resultado anterior`);
  }
  await page.$eval('#dhw-1', (i) => { i.value = 'lento.com'; });
  await page.$eval(`${C}form`, (x) => x.requestSubmit());
  await page.$eval('#dhw-1', (i) => { i.value = 'libre.com'; });
  await page.$eval(`${C}form`, (x) => x.requestSubmit());
  await new Promise((r) => setTimeout(r, 800));
  ok((await text(page, `${C}domain`)) === 'libre.com', 'Si dos consultas se pisan, queda la última');
  await ask(page, 'peñanevada.mx', 'peñanevada.mx');
  ok((await text(page, `${C}domain`)) === 'peñanevada.mx' && (await text(page, `${C}ascii`)) === 'xn--peanevada-m6a.mx', 'Con ñ: el nombre como se escribe y su forma técnica');
  await ask(page, 'evil.com', 'ya está registrado');
  ok(!(await page.$('.digitalisimo-whois img, .digitalisimo-whois script, .digitalisimo-whois a')) && !(await page.evaluate(() => window.pwned)) && (await wide()) <= 375, 'HTML del registro se pinta como texto y una dirección javascript: no se enlaza');

  // Con el teclado: el foco va al resultado, y no se le quita a quien ya está escribiendo otra cosa.
  const keys = await open();
  const active = () => keys.evaluate(() => { const a = document.activeElement; return `${a.tagName} ${a.className}`; });
  const settle = () => new Promise((r) => setTimeout(r, 150));
  await keys.type('#dhw-1', 'caido.mx'); await keys.keyboard.press('Tab'); await keys.keyboard.press('Enter'); await waitText(keys, `${C}status`, 'No pudimos'); await settle();
  ok((await active()).includes('digitalisimo-whois__card'), `Tras consultar con el teclado, el foco está en el resultado (${await active()})`);
  ok((await keys.$eval(`${C}card`, (e) => e.getAttribute('tabindex') === '-1' && document.getElementById(e.getAttribute('aria-labelledby'))?.textContent === 'caido.mx')), 'El resultado se anuncia con el nombre del dominio y no agrega una parada al Tab');
  await keys.keyboard.press('Tab');
  ok((await keys.evaluate(() => document.activeElement.textContent)) === 'Intentar de nuevo', 'El siguiente Tab llega a su primer botón');
  await keys.keyboard.press('Enter'); await waitText(keys, `${C}status`, 'ya está registrado'); await settle();
  ok((await active()).includes('digitalisimo-whois__card'), `Tras «Intentar de nuevo», también (${await active()})`);
  await keys.$eval('#dhw-1', (i) => { i.value = 'malo'; i.focus(); }); await keys.keyboard.press('Enter'); await waitText(keys, `${C}status`, 'Escribe el dominio completo'); await settle();
  ok((await active()).includes('digitalisimo-whois__input'), 'Si no se pudo consultar lo escrito, el foco vuelve al cuadro');
  await keys.$eval('#dhw-1', (i) => { i.value = 'lento.com'; i.focus(); }); await keys.keyboard.press('Enter'); await keys.keyboard.type('x'); await waitText(keys, `${C}status`, 'ya está registrado'); await settle();
  ok((await active()).includes('digitalisimo-whois__input'), 'Quien siguió escribiendo no pierde el cuadro');

  // El buscador que se abre aquí conoce el carrito que ya había.
  const cart = await open('?carrito=1');
  await ask(cart, 'libre.com', 'no está registrado');
  ok(!(await cart.evaluate(() => window.log.some((x) => x.url.endsWith('/cart')))), 'Mientras el buscador no se abre, no se pide el carrito');
  await cart.click(`${C}action`); await cart.waitForSelector('.digitalisimo-finder-cartbar:not([hidden])', { timeout: 5000 });
  ok((await text(cart, '.digitalisimo-finder-cartbar')).includes('1 artículo'), 'Al abrirlo aparece la barra con lo que ya estaba en el carrito');
  bad = await low(cart); ok(!bad.length, `El buscador abierto aquí también tiene contraste de 4.5:1 ${bad}`);

  const linked = await open('?dominio=ejemplo.com');
  await waitText(linked, `${C}status`, 'ejemplo.com');
  ok((await linked.$eval('#dhw-1', (i) => i.value)) === 'ejemplo.com' && (await linked.evaluate(() => window.log.length)) === 1, '?dominio= llena el cuadro y consulta una sola vez');
  ok((await linked.evaluate(() => document.activeElement.tagName)) === 'BODY', 'Al cargar con ?dominio= no se mueve el foco ni la página');

  const dark = await open('?oscuro=1', 1200);
  await ask(dark, 'ejemplo.com', 'ya está registrado'); bad = await low(dark);
  ok(!bad.length, `Contraste de 4.5:1 en una página oscura ${bad}`);
  ok((await dark.$eval(`${C}bar`, (b) => getComputedStyle(b).flexDirection)) === 'row' && (await dark.evaluate(() => document.documentElement.scrollWidth)) <= 1200, 'En computadora el campo y el botón van en una fila');
  for (const q of ['libre.com', 'caido.mx']) { await ask(dark, q, q); bad = await low(dark); ok(!bad.length, `Contraste en oscuro con ${q} ${bad}`); }
  // Con una foto, un degradado o un vídeo detrás no se sabe el color del fondo: el texto del sitio no se toca.
  const color = (p, sel) => p.$eval(sel, (e) => getComputedStyle(e).color);
  for (const fondo of ['foto', 'degradado', 'liso', 'video']) {
    const p = await open(`?fondo=${fondo}`);
    ok((await color(p, `${C}label`)) === 'rgb(255, 255, 255)', `Fondo oscuro (${fondo}): el texto blanco de la consulta sigue blanco ${await color(p, `${C}label`)}`);
    await ask(p, 'libre.com', 'no está registrado');
    const dim = []; for (const x of ['headline', 'hint']) { const v = await color(p, `${C}${x}`); if (contrast(v, 'rgb(17, 24, 39)') < 4.5) dim.push(`${x} ${v}`); }
    ok(!dim.length, `Fondo oscuro (${fondo}): el aviso y los textos secundarios se leen ${dim}`);
    await p.click(`${C}action`); await waitText(p, '.digitalisimo-finder__status', 'libre.com está disponible');
    ok((await color(p, '.digitalisimo-finder__main-domain')) === 'rgb(255, 255, 255)', `Fondo oscuro (${fondo}): el buscador tampoco lo oscurece ${await color(p, '.digitalisimo-finder__main-domain')}`);
    await p.close();
  }
  const grey = await open('?fondo=degradado gris');
  ok((await color(grey, `${C}label`)) === 'rgb(122, 122, 122)', `Con degradado, el gris del sitio también se queda como está ${await color(grey, `${C}label`)}`);
  // La letra del kit, si no carga, cae en una sin serifas; y sin kit se hereda la de la página.
  const type = await open();
  await ask(type, 'libre.com', 'no está registrado'); await type.click(`${C}action`); await waitText(type, '.digitalisimo-finder__status', 'libre.com está disponible');
  const face = (sel) => type.$eval(sel, (e) => getComputedStyle(e).fontFamily);
  const parts = ['.digitalisimo-whois', `${C}label`, `${C}domain`, '.digitalisimo-finder', '.digitalisimo-finder__label', '.digitalisimo-finder__main-domain'];
  await type.evaluate(() => { document.body.style.fontFamily = 'Georgia, serif'; for (const k of ['text', 'primary']) document.documentElement.style.removeProperty(`--e-global-typography-${k}-font-family`); });
  let faces = await Promise.all(parts.map(face));
  ok(faces.every((x) => x === 'Georgia, serif'), `Sin letra en el kit se queda la de la página ${faces}`);
  await type.evaluate(() => { for (const k of ['text', 'primary']) document.documentElement.style.setProperty(`--e-global-typography-${k}-font-family`, '"Letra Que No Carga"'); });
  faces = await Promise.all(parts.map(face));
  ok(faces.every((x) => x === '"Letra Que No Carga", sans-serif'), `Con la del kit, el último recurso es sin serifas ${faces}`);
  ok(!errors.length, `Sin errores de JavaScript${errors.length ? ': ' + errors.join(' | ') : ''}`);
} finally {
  await browser.close();
}
console.log(`Hosting, consulta WHOIS en Chrome: ${checks} comprobaciones correctas.`);
