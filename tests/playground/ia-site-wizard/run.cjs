// Conductor de «Crear mi sitio» (lo llama ia-site-wizard.sh): recorre la pantalla en Chrome como una persona, en un
// WordPress vacío, con el modelo simulado por la sonda. Uso: node run.cjs <puerto> <host> <dir>
const http = require('node:http');
const fs = require('node:fs');

const [port, host, dir] = process.argv.slice(2);
const token = fs.readFileSync(`${dir}/probe/token.txt`, 'utf8').trim();
const ready = JSON.parse(fs.readFileSync(`${dir}/probe/ready.json`, 'utf8'));
const base = `http://${host}`;
const results = [];
let failures = 0;
const log = (line) => { fs.appendFileSync(`${dir}/result.txt`, `${line}\n`); console.log(line); };
const check = (id, ok, what, detail = '') => {
  results.push({ id, what, ok: !!ok, detail: ok ? '' : String(detail).slice(0, 900) });
  if (ok) log(`ok · ${id} · ${what}`); else { failures++; log(`FALLA · ${id} · ${what}${detail ? ` · ${String(detail).slice(0, 900)}` : ''}`); }
  return !!ok;
};
const cookies = {};
function request(method, p, { headers = {}, body } = {}) {
  return new Promise((resolve, reject) => {
    const data = body === undefined ? undefined : JSON.stringify(body);
    const all = { Host: host, Cookie: Object.entries(cookies).map(([k, v]) => `${k}=${v}`).join('; '), ...headers };
    if (data !== undefined) { all['Content-Type'] = 'application/json'; all['Content-Length'] = Buffer.byteLength(data); }
    const req = http.request({ host: '127.0.0.1', port: Number(port), method, path: p, headers: all, timeout: 15 * 60 * 1000 }, (res) => {
      for (const c of res.headers['set-cookie'] || []) { const [pair] = c.split(';'); const i = pair.indexOf('='); cookies[pair.slice(0, i)] = pair.slice(i + 1); }
      const chunks = [];
      res.on('data', (c) => chunks.push(c));
      res.on('end', () => { const text = Buffer.concat(chunks).toString('utf8'); let json = null; try { json = JSON.parse(text); } catch { /* no JSON */ } resolve({ status: res.statusCode, text, json }); });
    });
    req.on('error', reject);
    req.on('timeout', () => req.destroy(new Error(`tiempo agotado en ${p}`)));
    if (data !== undefined) req.write(data);
    req.end();
  });
}
const probe = async (what) => (await request('GET', `/?digi_sw=${what}&token=${token}`)).json;

(async () => {
  let browser;
  let page;
  let stage = 'inicio';
  const consoleErrors = [];
  try {
    const puppeteer = require('puppeteer-core');
    browser = await puppeteer.launch({ executablePath: process.env.CHROME_PATH || '/usr/bin/google-chrome', headless: 'new', protocolTimeout: 40 * 60 * 1000, args: ['--no-sandbox'] });
    await probe('login');
    page = await browser.newPage();
    page.setDefaultTimeout(120000);
    page.setDefaultNavigationTimeout(600000);
    // Sin red hacia fuera (como el servidor del ensayo): lo externo (las tipografías de Google que pide el constructor)
    // se corta en el acto; si no, con la red caída la página nunca termina de cargar.
    const offline = async (p, list) => {
      await p.setRequestInterception(true);
      p.on('request', (r) => { const u = new URL(r.url()); if (['127.0.0.1', 'localhost'].includes(u.hostname) || 'data:' === u.protocol || 'blob:' === u.protocol) { r.continue(); } else { if (list) list.push(u.hostname); r.abort(); } });
    };
    await offline(page);
    page.on('console', (m) => { if ('error' === m.type()) consoleErrors.push(m.text()); });
    page.on('pageerror', (e) => consoleErrors.push(e.message));
    await page.setCookie(...Object.entries(cookies).map(([name, value]) => ({ name, value: decodeURIComponent(value), url: base })));
    const wizard = `${base}/wp-admin/admin.php?page=digitalisimo-site-wizard`;
    const bodyText = () => page.evaluate(() => document.body.innerText);
    const waitText = (text, timeout = 120000) => page.waitForFunction((t) => document.body.innerText.includes(t), { timeout }, text);
    const clickText = async (text, sel = 'button') => {
      const done = await page.evaluate((t, s) => {
        const el = [...document.querySelectorAll(`#digitalisimo-site-wizard-root ${s}`)].find((b) => b.textContent.trim() === t && b.offsetParent !== null);
        if (!el) return false;
        el.click();
        return true;
      }, text, sel);
      if (!done) throw new Error(`no encontré «${text}»`);
      await new Promise((r) => setTimeout(r, 400));
    };
    const fill = async (id, value) => { await page.click(`#${id}`, { clickCount: 3 }); await page.keyboard.press('Backspace'); await page.type(`#${id}`, value); };
    const pickInModal = async (titles) => {
      // WordPress abre la pestaña de subir si la biblioteca aún no cargó: se pasa a la biblioteca, como una persona, y se
      // espera a que cargue (con la PC cargada, la consulta de la biblioteca tarda).
      await page.waitForFunction(() => [...document.querySelectorAll('.media-modal')].some((m) => m.getClientRects().length > 0), { timeout: 120000 });
      const until = Date.now() + 6 * 60 * 1000;
      for (;;) {
        const n = await page.evaluate(() => { const modal = [...document.querySelectorAll('.media-modal')].find((m) => m.getClientRects().length > 0); if (!modal) return -1; const items = modal.querySelectorAll('li.attachment').length; if (!items) { const tab = modal.querySelector('#menu-item-browse, .media-router button:nth-child(2)'); if (tab && 'true' !== tab.getAttribute('aria-selected')) tab.click(); } return items; });
        if (n > 0) break;
        if (Date.now() > until) throw new Error('la biblioteca del selector de medios no cargó');
        await new Promise((r) => setTimeout(r, 3000));
      }
      for (const title of titles) {
        const ok = await page.evaluate((t) => {
          const modal = [...document.querySelectorAll('.media-modal')].find((m) => m.getClientRects().length > 0);
          const li = [...modal.querySelectorAll('li.attachment')].find((a) => (a.getAttribute('aria-label') || '') === t);
          if (!li) return false;
          li.click();
          return true;
        }, title);
        if (!ok) throw new Error(`la biblioteca no tiene «${title}»`);
        await new Promise((r) => setTimeout(r, 300));
      }
      await page.evaluate(() => { const modal = [...document.querySelectorAll('.media-modal')].find((m) => m.getClientRects().length > 0); modal.querySelector('.media-button-select').click(); });
      await new Promise((r) => setTimeout(r, 600));
    };
    const shot = async (name, width) => { await page.setViewport({ width, height: width < 600 ? 844 : 900, isMobile: width < 600 }); await new Promise((r) => setTimeout(r, 500)); await page.screenshot({ path: `${dir}/${name}.png`, fullPage: true }); };
    const before = await probe('state');

    /* W1: la pantalla en un WordPress vacío */
    await page.setViewport({ width: 1280, height: 900 });
    let t0 = Date.now();
    await page.goto(wizard, { waitUntil: 'networkidle2', timeout: 600000 });
    await waitText('Nombre de tu negocio');
    check('W1.1', true, `la pantalla «Crear mi sitio» abre en ${Math.round((Date.now() - t0) / 1000)} s`);
    const menu = await page.evaluate(() => [...document.querySelectorAll('#adminmenu a')].map((a) => a.textContent.trim()));
    check('W1.2', menu.includes('Crear mi sitio') && menu.includes('Asistente IA'), 'está en el menú, bajo «Asistente IA»', menu.join(' | '));
    await shot('1-negocio-movil', 390);
    const overflow = await page.evaluate(() => document.querySelector('.dsw-root').scrollWidth <= document.querySelector('.dsw-root').clientWidth + 1);
    check('W1.3', overflow, 'a 390 px la pantalla no se sale de lado');
    await page.setViewport({ width: 1280, height: 900 });
    await waitText('Nombre de tu negocio'); // Al dejar el modo teléfono, Chrome vuelve a cargar la página.
    await clickText('Empezar');
    check('W1.4', (await bodyText()).includes('Falta el nombre de tu negocio y a qué se dedica.'), 'lo mínimo (nombre y giro) se pide en llano');
    await fill('dsw-name', 'Plomería Hidalgo');
    await clickText('Plomería y servicios del hogar');
    await clickText('Reparación de fugas');
    await clickText('Instalaciones');
    await page.type('input[aria-label="Otro servicio o producto"]', 'Calentadores');
    await clickText('Agregar');
    await fill('dsw-about', 'Arreglamos fugas y hacemos instalaciones en casas y negocios de Torreón.');
    await fill('dsw-city', 'Torreón');
    await fill('dsw-region', 'Coahuila');
    await clickText('Empezar');
    await waitText('WhatsApp');
    await fill('dsw-whatsapp', '871 765 4321');
    await fill('dsw-phone', '871 123 4567');
    await fill('dsw-email', 'hola@plomeriahidalgo.mx');
    await fill('dsw-address', 'Av. Hidalgo 450, Centro');
    await fill('dsw-postal', '27000');
    await clickText('Lunes a viernes, 9 a 6, y sábado, 9 a 2');
    await clickText('Siguiente');
    await waitText('Elegir o subir el logo');
    stage = 'logo';
    await clickText('Elegir o subir el logo');
    await pickInModal(['logo-plomeria-hidalgo']);
    stage = 'paletas';
    await waitText('Los colores de tu logo', 60000);
    check('W2.1', true, 'con el logo de la biblioteca, propone paletas con sus colores');
    await page.evaluate(() => { const b = [...document.querySelectorAll('.dsw-palette')].find((x) => x.textContent.includes('Los colores de tu logo')); b.click(); });
    await new Promise((r) => setTimeout(r, 300));
    await clickText('Siguiente');
    await waitText('Subir o elegir fotos');
    stage = 'fotos';
    await clickText('Subir o elegir fotos');
    await pickInModal(['fachada', 'taller', 'equipo', 'trabajo']);
    const thumbs = await page.evaluate(() => document.querySelectorAll('.dsw-thumbs .dsw-thumb img').length);
    check('W2.2', 4 === thumbs, 'las cuatro fotos de la biblioteca quedan elegidas', thumbs);
    await clickText('Siguiente');
    await waitText('¿Qué tipo de sitio quieres?');
    await clickText('Siguiente');
    await waitText('Crear mi sitio con IA');
    const create = await bodyText();
    check('W3.1', /Cuesta (menos de un centavo de dólar|unos [0-9.]+ US\$)/.test(create) && create.includes('Crear mi sitio sin IA') && create.includes('Gratis'), 'antes de crear dice cuánto cuesta y ofrece hacerlo gratis', create.slice(0, 600));
    const saved = (await probe('state')).profile;
    check('W3.2', saved && 'Plomería Hidalgo' === saved.name && 'hogar' === saved.giro && saved.logo === ready.logo && 4 === saved.images.length && '8717654321' === saved.whatsapp && 'open' === saved.hours.sat.state && saved.colors && saved.colors.primary, 'el perfil del negocio quedó guardado', JSON.stringify(saved));
    await shot('2-crear', 1280);
    await page.setViewport({ width: 1280, height: 900 });

    /* W4: crear (una llamada simulada) */
    t0 = Date.now();
    stage = 'crear';
    await clickText('Crear mi sitio con IA');
    await waitText('Tu sitio está listo en borrador', 30 * 60 * 1000); // Con la PC cargada, cada paso tarda más.
    log(`· el sitio se creó en ${Math.round((Date.now() - t0) / 1000)} s`);
    let s = await probe('state');
    const keys = Object.keys(s.pages);
    check('W4.1', keys[0] === 'inicio' && keys.includes('contacto') && keys.every((k) => 'draft' === s.pages[k].status), 'todas las páginas en borrador', JSON.stringify(keys.map((k) => [k, s.pages[k].status])));
    check('W4.2', 1 === s.seen.filter((x) => 'textos' === x.kind).length && 0 === s.seen.filter((x) => 'textos' === x.kind)[0].tools, 'una sola llamada al modelo para los textos, sin herramientas', JSON.stringify(s.seen));
    const allData = keys.map((k) => s.pages[k].data).join('\n');
    check('W4.3', !/15 años|lorem|ipsum/i.test(allData) && allData.includes('Plomería en Torreón sin sorpresas') && allData.includes('Quiero cotizar') && allData.includes('wa.me/528717654321'), 'textos reales, sin lo inventado y con el botón a WhatsApp');
    check('W4.4', 'draft' === s.header.status && 'draft' === s.footer.status && JSON.stringify(s.header.conditions).includes('include/general'), 'encabezado y pie en borrador, para todo el sitio', JSON.stringify([s.header, s.footer]));
    check('W4.5', s.options.blogname === before.options.blogname && s.options.show_on_front === before.options.show_on_front && !s.options.custom_logo && before.published === s.published, 'nada del sitio cambió todavía (nombre, portada, logo, páginas publicadas)', JSON.stringify([before.options, s.options]));
    await shot('3-listo', 1280);
    await shot('3-listo-movil', 390);

    /* W5: la vista previa */
    stage = 'vista previa';
    const preview = `${base}/?page_id=${s.pages.inicio.id}&preview=true`;
    await page.setViewport({ width: 1280, height: 900 });
    await page.goto(preview, { waitUntil: 'networkidle2', timeout: 600000 });
    const pv = await page.evaluate(() => {
      const head = document.querySelector('.elementor-location-header');
      const foot = document.querySelector('.elementor-location-footer');
      return {
        header: !!head,
        logo: head ? [...head.querySelectorAll('img')].map((i) => i.getAttribute('src')).join(' ') : '',
        menu: head ? [...head.querySelectorAll('nav a')].map((a) => a.textContent.trim()) : [],
        footer: foot ? foot.innerHTML : '',
        style: !!document.getElementById('digitalisimo-site-preview'),
        primary: getComputedStyle(document.body).getPropertyValue('--e-global-color-primary').trim(),
        h1: (document.querySelector('h1') || {}).textContent || '',
        built: !!document.querySelector('[data-elementor-type="wp-page"] .elementor-widget-heading') && !!document.querySelector('[data-elementor-type="wp-page"] a.elementor-button'),
      };
    });
    check('W5.0', pv.built, 'la página se pinta con el constructor (no con el contenido de respaldo)');
    check('W5.1', pv.header && /logo-plomeria-hidalgo/.test(pv.logo), 'la vista previa lleva el encabezado con el logo', JSON.stringify(pv).slice(0, 600));
    check('W5.2', pv.menu.includes('Servicios') && pv.menu.includes('Contacto'), 'y el menú con las páginas', pv.menu.join(' | '));
    check('W5.3', /tel:\+528711234567/.test(pv.footer) && /mailto:hola@plomeriahidalgo\.mx/.test(pv.footer), 'el pie con el teléfono y el correo');
    check('W5.4', pv.style && pv.primary.toUpperCase() === String(saved.colors.primary).toUpperCase(), 'los colores elegidos ya se ven en la vista previa', `${pv.primary} vs ${saved.colors.primary}`);
    check('W5.5', 'Plomería en Torreón sin sorpresas' === pv.h1.trim(), 'el título de la portada', pv.h1);
    await page.screenshot({ path: `${dir}/4-vista-previa.png`, fullPage: true });
    await page.setViewport({ width: 390, height: 844, isMobile: true });
    await page.goto(preview, { waitUntil: 'networkidle2', timeout: 600000 });
    check('W5.6', await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), 'la vista previa a 390 px no se sale de lado');
    await page.screenshot({ path: `${dir}/4-vista-previa-movil.png`, fullPage: true });

    /* W6: corregir con el Asistente, sobre lo hecho */
    stage = 'asistente';
    const n = await probe('nonces');
    const asis = async (message, conversation) => (await request('POST', '/wp-json/digitalisimo-ai/v1/assistant/message', { headers: { 'X-WP-Nonce': n.rest, 'X-Digitalisimo-Assistant': n.assistant }, body: { message, conversation } })).json;
    const r1 = await asis('agrega una página de precios: destape de drenaje desde $450 e instalación de calentador en $1,200');
    s = await probe('state');
    check('W6.1', r1 && !(r1.events || []).some((e) => 'confirm' === e.type) && s.pages.precios && 'draft' === s.pages.precios.status && s.pages.precios.data.includes('Desde $450'), '«agrega una página de precios» crea su borrador sin tarjeta, con los precios dichos', JSON.stringify(r1).slice(0, 600));
    const homeBefore = s.pages.inicio.data;
    const servicesBefore = s.pages.servicios.data;
    const conv = r1 && r1.conversation && 'object' === typeof r1.conversation ? r1.conversation.id : (r1 && r1.conversation);
    const r2 = await asis('pon otra foto en el inicio', conv);
    s = await probe('state');
    const last = ready.photos[ready.photos.length - 1];
    check('W6.2', r2 && !(r2.events || []).some((e) => 'confirm' === e.type) && s.pages.inicio.data !== homeBefore && s.pages.inicio.data.includes(`"id":${last}`), '«otra foto en el inicio» cambia la portada sin tarjeta', JSON.stringify(r2).slice(0, 400));
    check('W6.3', s.pages.servicios.data === servicesBefore, 'las demás páginas no se rehicieron');
    const asked = s.seen.filter((x) => 'asistente' === x.kind);
    check('W6.4', asked.length >= 2 && asked.every((x) => x.site_tools.includes('digitalisimo-ia-site-edit') && x.wizard_rules && x.context), 'el Asistente recibe las funciones del sitio, sus reglas y lo creado', JSON.stringify(asked));

    /* W7: publicar todo con un clic (tras confirmar) */
    await page.setViewport({ width: 1280, height: 900 });
    stage = 'publicar';
    await page.goto(wizard, { waitUntil: 'networkidle2', timeout: 600000 });
    await waitText('Publicar todo');
    await clickText('Publicar todo');
    check('W7.1', (await bodyText()).includes('Desde ese momento cualquiera lo puede ver.'), 'publicar pide confirmar');
    await clickText('Sí, publicar');
    await waitText('Tu sitio está publicado', 15 * 60 * 1000);
    s = await probe('state');
    check('W7.2', Object.values(s.pages).every((p) => 'publish' === p.status) && 'publish' === s.header.status && 'publish' === s.footer.status, 'páginas, encabezado y pie publicados', JSON.stringify(Object.values(s.pages).map((p) => p.status)));
    check('W7.3', 'Plomería Hidalgo' === s.options.blogname && 'page' === s.options.show_on_front && s.options.page_on_front === s.pages.inicio.id && s.options.custom_logo === ready.logo && s.options.menus && s.options.menus['menu-1'], 'nombre, portada, logo y menú del sitio', JSON.stringify(s.options));
    const colors = (s.kit && s.kit.system_colors) || [];
    check('W7.4', colors.length === 4 && String(colors[0].color).toUpperCase() === String(saved.colors.primary).toUpperCase(), 'los colores en el kit global', JSON.stringify(colors));
    check('W7.5', 'Plomería Hidalgo' === s.seo.seo_organization_name && 'Plumber' === s.seo.seo_local_type && 'Torreón' === s.seo.seo_local_city && /logo-plomeria-hidalgo/.test(s.seo.seo_logo || '') && s.seo.seo_social_profiles && /wa\.me/.test(s.seo.seo_social_profiles.whatsapp || ''), 'DIGITALÍSIMO SEO recibe el negocio (NAP), el logo y el WhatsApp', JSON.stringify(s.seo));
    await shot('5-publicado', 1280);

    /* W8: la portada como visitante */
    stage = 'visitante';
    const ctx = await browser.createBrowserContext();
    const visitor = await ctx.newPage();
    const external = [];
    visitor.setDefaultNavigationTimeout(600000);
    await offline(visitor, external);
    await visitor.setViewport({ width: 1280, height: 900 });
    const res = await visitor.goto(`${base}/`, { waitUntil: 'networkidle2', timeout: 600000 });
    const home = await visitor.evaluate(() => ({ built: !!document.querySelector('[data-elementor-type="wp-page"] a.elementor-button'), h1: (document.querySelector('h1') || {}).textContent || '', logo: !!document.querySelector('.elementor-location-header img[src*="logo-plomeria-hidalgo"]'), menu: [...document.querySelectorAll('.elementor-location-header nav a')].map((a) => a.textContent.trim()), footer: (document.querySelector('.elementor-location-footer') || {}).innerHTML || '', text: document.body.innerText }));
    check('W8.0', home.built, 'la portada pública se pinta con el constructor');
    check('W8.1', 200 === res.status() && 'Plomería en Torreón sin sorpresas' === home.h1.trim() && home.logo, 'la portada pública con el título y el logo en el encabezado', JSON.stringify(home).slice(0, 500));
    check('W8.2', home.menu.includes('Precios') && /tel:\+528711234567/.test(home.footer), 'el menú con la página nueva y el pie con el teléfono', home.menu.join(' | '));
    check('W8.3', !/lorem|ipsum|placeholder|starter|zipwp|astra/i.test(home.text), 'sin textos de muestra ni rastro de servicios ajenos');
    await visitor.screenshot({ path: `${dir}/6-portada.png`, fullPage: true });
    await visitor.setViewport({ width: 390, height: 844, isMobile: true });
    await visitor.goto(`${base}/`, { waitUntil: 'networkidle2', timeout: 600000 });
    check('W8.4', await visitor.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), 'la portada a 390 px no se sale de lado');
    await visitor.screenshot({ path: `${dir}/6-portada-movil.png`, fullPage: true });
    log(`· peticiones del visitante fuera del sitio (informe; las tipografías del constructor): ${[...new Set(external)].join(', ') || 'ninguna'}`);
    check('W9.1', !consoleErrors.filter((e) => !/favicon|net::ERR_|Failed to load resource/.test(e)).length, 'la pantalla sin errores de JavaScript', consoleErrors.join(' | '));
    fs.writeFileSync(`${dir}/state.json`, JSON.stringify(s, null, 1));
  } catch (e) {
    let diag = '';
    try {
      diag = JSON.stringify(await page.evaluate(() => ({ url: location.href, wpMedia: !!(window.wp && window.wp.media), modals: [...document.querySelectorAll('.media-modal')].map((m) => ({ rects: m.getClientRects().length, items: m.querySelectorAll('li.attachment').length, labels: [...m.querySelectorAll('li.attachment')].slice(0, 6).map((a) => a.getAttribute('aria-label')) })), text: document.body.innerText.slice(0, 600) })));
      await page.screenshot({ path: `${dir}/fallo.png`, fullPage: true });
    } catch { /* sin página */ }
    check('X', false, `el ensayo terminó sin errores (etapa: ${stage})`, `${e.message} · ${diag} · consola: ${consoleErrors.join(' | ')}`);
  } finally {
    if (browser) await browser.close().catch(() => {});
    fs.writeFileSync(`${dir}/result.json`, JSON.stringify({ checks: results.length, failures, results }, null, 1));
    log(failures ? `\n${failures} falla(s)` : `\nTodo bien (${results.length} comprobaciones).`);
    process.exit(failures ? 1 : 0);
  }
})();
