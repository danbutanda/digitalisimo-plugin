// Revisión del HTML de los sitios que crea «Crear mi sitio», como lo recibe quien visita (lo llama ia-site-design.sh con
// CONDUCTOR=revision.cjs). Por cada negocio: construye gratis, publica y revisa CADA página a 1 280 y 390 px:
//   R1 un solo H1 visible y ningún título repetido en la página;      R2 `lang` del país del negocio;
//   R3 los títulos no saltan de nivel;                                R4 toda imagen de contenido con texto alternativo;
//   R5 celular: nada se desborda, letra de 16 px o más en lo que se lee y botones de 44 px;
//   R6 ninguna imagen pesa mucho más de lo que se ve;                 R7 el color de acento llega a botones y secciones;
//   R8 una página que no hizo el asistente conserva su título y su idioma.
// Uso: node revision.cjs <puerto> <host> <dir>   (BIZ="naranja dorado", SCENARIO=vacio|sin-elements)
const http = require('node:http');
const fs = require('node:fs');

const [port, host, dir] = process.argv.slice(2);
const token = fs.readFileSync(`${dir}/probe/token.txt`, 'utf8').trim();
const scenario = process.env.SCENARIO || 'vacio';
const list = (process.env.BIZ || 'naranja dorado').split(/\s+/).filter(Boolean);
const results = [];
const report = { scenario, biz: {} };
let failures = 0;
const log = (line) => { fs.appendFileSync(`${dir}/result.txt`, `${line}\n`); console.log(line); };
const check = (id, ok, what, detail = '') => {
  results.push({ id, what, ok: !!ok, detail: ok ? '' : detail });
  if (!ok) failures++;
  log(ok ? `ok · ${id} · ${what}` : `FALLA · ${id} · ${what} · ${(typeof detail === 'string' ? detail : JSON.stringify(detail)).slice(0, 700)}`);
};
const cookies = {};
function request(p) {
  return new Promise((resolve, reject) => {
    const req = http.request({ host: '127.0.0.1', port: Number(port), path: p, headers: { Host: host, Cookie: Object.entries(cookies).map(([k, v]) => `${k}=${v}`).join('; ') }, timeout: 20 * 60 * 1000 }, (res) => {
      for (const c of res.headers['set-cookie'] || []) { const [pair] = c.split(';'); const i = pair.indexOf('='); cookies[pair.slice(0, i)] = pair.slice(i + 1); }
      const chunks = [];
      res.on('data', (c) => chunks.push(c));
      res.on('end', () => resolve({ status: res.statusCode, text: Buffer.concat(chunks).toString('utf8') }));
    });
    req.on('error', reject);
    req.end();
  });
}
const probe = async (what, extra = '') => {
  const r = await request(`/?digi_sd=${what}&token=${token}${extra}`);
  let json = null;
  try { json = JSON.parse(r.text); } catch { /* no JSON */ }
  if (!json || json.error) throw new Error(`sonda ${what}: ${r.status} ${(json && json.error) || r.text.slice(0, 400)}`);
  return json;
};

/** Lo que se mide dentro de la página. */
function audit(accent) {
  const seen = (el) => { const r = el.getBoundingClientRect(); const cs = getComputedStyle(el); return r.width > 1 && r.height > 1 && 'hidden' !== cs.visibility && 'none' !== cs.display && Number(cs.opacity) > 0; };
  const heads = [...document.querySelectorAll('h1,h2,h3,h4,h5,h6')].filter((h) => seen(h) && h.innerText.trim());
  const main = heads.filter((h) => !h.closest('[data-elementor-type="header"],[data-elementor-type="footer"],header,footer,nav'));
  const jumps = [];
  let last = 0;
  for (const h of heads) { const n = Number(h.tagName[1]); if (last && n > last + 1) jumps.push(`h${last}→h${n} «${h.innerText.trim().slice(0, 40)}»`); last = n; }
  const texts = main.map((h) => h.innerText.trim().toLowerCase());
  const imgs = [...document.images].filter(seen);
  const small = [];
  const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
  while (walker.nextNode()) {
    const el = walker.currentNode.parentElement;
    const t = walker.currentNode.textContent.trim();
    if (!t || !el || !seen(el) || el.closest('script,style,noscript,.screen-reader-text,.skip-link,#wpadminbar,.eicon')) continue;
    const size = parseFloat(getComputedStyle(el).fontSize);
    if (size < 16) small.push(`${size}px ${el.className && el.className.split ? el.className.split(' ')[0] : el.tagName} «${t.slice(0, 30)}»`);
  }
  const taps = [...document.querySelectorAll('a[href],button,[role="button"],.elementor-tab-title,summary')].filter((a) => seen(a) && !a.closest('p,.elementor-heading-title,#wpadminbar') && !a.classList.contains('skip-link')).map((a) => { const r = a.getBoundingClientRect(); return { u: a.href || '', w: Math.round(r.width), h: Math.round(r.height), t: (a.innerText.trim() || a.getAttribute('aria-label') || a.className).slice(0, 30), c: String(a.className).split(' ')[0] || (a.closest('[class*="elementor-widget-"]') || {}).className || a.tagName }; }).filter((x) => x.h < 44);
  // Un enlace chico vale si el mismo destino tiene al lado un blanco cómodo (el ícono de una tarjeta y su título).
  const roomy = new Set([...document.querySelectorAll('a[href]')].filter((a) => seen(a) && a.getBoundingClientRect().height >= 44).map((a) => a.href));
  const wide = [...document.querySelectorAll('body *')].filter((e) => seen(e) && e.getBoundingClientRect().right > window.innerWidth + 1 && !e.closest('.swiper,.skip-link,.elementor-screen-only')).map((e) => `${e.tagName}.${String(e.className).slice(0, 50)}`).slice(0, 5);
  const heavy = imgs.filter((i) => i.naturalWidth > 2.2 * i.getBoundingClientRect().width * window.devicePixelRatio && i.naturalWidth > 500).map((i) => `${i.currentSrc.split('/').pop()} ${i.naturalWidth}px para ${Math.round(i.getBoundingClientRect().width)}px`);
  const rgb = (c) => { const m = String(c).match(/\d+(\.\d+)?/g); return m ? '#' + m.slice(0, 3).map((n) => Math.round(Number(n)).toString(16).padStart(2, '0')).join('').toUpperCase() : ''; };
  const solid = (e) => { const c = getComputedStyle(e).backgroundColor; return /rgba\([^)]*, 0\)|transparent/.test(c) ? '' : rgb(c); };
  const buttons = [...document.querySelectorAll('.elementor-button,.wp-block-button__link')].filter(seen).map((b) => ({ t: b.innerText.trim(), bg: solid(b), fg: rgb(getComputedStyle(b).color) }));
  let area = 0;
  for (const e of document.querySelectorAll('body *')) { if (seen(e) && solid(e) === accent) { const r = e.getBoundingClientRect(); area += r.width * r.height; } }
  const res = performance.getEntriesByType('resource');
  const kind = (re) => res.filter((r) => re.test(r.name));
  return {
    lang: document.documentElement.lang,
    h1: heads.filter((h) => 'H1' === h.tagName).map((h) => h.innerText.trim()),
    outline: heads.map((h) => `${h.tagName} ${h.innerText.trim().slice(0, 50)}`),
    repeated: [...new Set(texts.filter((t, i) => texts.indexOf(t) !== i))],
    jumps,
    noalt: imgs.filter((i) => !(i.getAttribute('alt') || '').trim()).map((i) => i.currentSrc.split('/').pop()),
    alts: imgs.map((i) => i.getAttribute('alt')),
    small: [...new Set(small)], taps: taps.filter((x) => !roomy.has(x.u)), wide, overflow: document.documentElement.scrollWidth - window.innerWidth, heavy,
    buttons, accentArea: Math.round(area),
    weight: { html: document.documentElement.outerHTML.length, css: kind(/\.css/).length, js: kind(/\.js/).length, img: kind(/\.(png|jpe?g|webp)/).reduce((n, r) => n + r.decodedBodySize, 0), cssKB: Math.round(kind(/\.css/).reduce((n, r) => n + r.decodedBodySize, 0) / 1024), jsKB: Math.round(kind(/\.js/).reduce((n, r) => n + r.decodedBodySize, 0) / 1024), names: kind(/\.(css|js)/).map((r) => r.name.replace(/^.*\/wp-(content|includes)\//, '').replace(/\?.*/, '')) },
    lazy: imgs.map((i) => `${i.currentSrc.split('/').pop()}:${i.loading || 'auto'}`),
sizes: kind(/\.css/).map((r) => `${r.name.split('/').pop()} ${r.decodedBodySize} ${r.responseStatus}`),
  };
}

(async () => {
  let browser;
  try {
    const puppeteer = require('puppeteer-core');
    browser = await puppeteer.launch({ executablePath: process.env.CHROME_PATH || '/usr/bin/google-chrome', headless: 'new', protocolTimeout: 40 * 60 * 1000, args: ['--no-sandbox'] });
    await probe('login');
    await probe('prepare');
    const ctx = await browser.createBrowserContext();
    const page = await ctx.newPage();
    page.setDefaultNavigationTimeout(600000);
    await page.setRequestInterception(true);
    page.on('request', (r) => { const u = new URL(r.url()); if (['127.0.0.1', 'localhost'].includes(u.hostname) || /^(data|blob):$/.test(u.protocol)) r.continue(); else r.abort(); });
    const see = async (url, name, width, accent) => {
      await page.setViewport({ width, height: width < 600 ? 844 : 900, isMobile: width < 600, hasTouch: width < 600 });
      await page.goto(url, { waitUntil: 'load' });
      // Hasta el final para que carguen las imágenes diferidas, y de vuelta arriba.
      await page.evaluate(async () => { for (let y = 0; y < document.body.scrollHeight; y += 700) { window.scrollTo(0, y); await new Promise((r) => setTimeout(r, 60)); } window.scrollTo(0, 0); await new Promise((r) => setTimeout(r, 500)); });
      await page.screenshot({ path: `${dir}/${name}.png`, fullPage: true });
      return page.evaluate(audit, accent);
    };
    for (const biz of list) {
      log(`\n== ${biz} (${scenario})`);
      const built = await probe('build', `&biz=${biz}`);
      if (typeof built.summary === 'string') throw new Error(built.summary);
      const pub = await probe('publish');
      const accent = String(pub.stats.accent || '').toUpperCase();
      report.biz[biz] = { stats: pub.stats, pages: {} };
      log(`paleta ${JSON.stringify(pub.stats.palette)} · páginas ${Object.keys(pub.stats.pages).join(', ')}`);
      for (const [key, p] of Object.entries(pub.stats.pages)) {
        const url = 'inicio' === key ? pub.stats.home : p.url;
        const d = await see(url, `${biz}-${key}-escritorio`, 1280, accent);
        const m = await see(url, `${biz}-${key}-celular`, 390, accent);
        report.biz[biz].pages[key] = { d, m };
        const id = `${biz}-${key}`;
        check(`R1-${id}`, 1 === d.h1.length && 1 === m.h1.length, `«${key}»: un solo H1 visible (${d.h1.join(' | ')})`, d.outline);
        check(`R1b-${id}`, 0 === d.repeated.length, `«${key}»: ningún título se repite en la página`, d.repeated);
        check(`R2-${id}`, 'es-MX' === d.lang, `«${key}»: el idioma es es-MX (${d.lang})`);
        check(`R3-${id}`, 0 === d.jumps.length, `«${key}»: los títulos no saltan de nivel`, d.jumps);
        const files = d.alts.filter((a) => /foto$|foto –|\bIMG\b/i.test(a) || /naranja|dorado/i.test(a));
        check(`R4-${id}`, 0 === d.noalt.length && 0 === files.length, `«${key}»: toda imagen con texto alternativo, nunca el nombre del archivo`, [d.noalt, files]);
        check(`R5-${id}`, m.overflow <= 0 && 0 === m.wide.length, `«${key}»: en el celular nada se desborda`, [m.overflow, m.wide]);
        check(`R5b-${id}`, 0 === m.small.length, `«${key}»: en el celular todo se lee a 16 px o más`, m.small);
        // Sin el constructor, el menú y el pie son del tema.
        if ('sin-elements' !== scenario) check(`R5c-${id}`, 0 === m.taps.length, `«${key}»: en el celular botones y enlaces de 44 px o más`, m.taps.slice(0, 8));
        check(`R6-${id}`, 0 === d.heavy.length && 0 === m.heavy.length, `«${key}»: ninguna imagen mucho más grande de lo que se ve`, [d.heavy, m.heavy]);
        if ('sin-elements' !== scenario) {
          const cta = d.buttons.filter((b) => b.bg);
          check(`R7-${id}`, cta.some((b) => b.bg === accent), `«${key}»: algún botón lleva el acento de la marca (${accent})`, cta);
        }
      }
      const home = report.biz[biz].pages.inicio;
      if ('sin-elements' !== scenario) check(`R7b-${biz}`, home.d.accentArea > 1280 * 200, `${biz}: el acento también pinta una sección de la portada (${home.d.accentArea} px²)`);
      // Una página que no hizo el asistente.
      const other = await probe('other');
      const o = await see(other.url, `${biz}-otra-pagina`, 1280, accent);
      check(`R8-${biz}`, 1 === o.h1.length && 'Página de la persona' === o.h1[0], `${biz}: la página que no hizo el asistente conserva su título`, o.h1);
      check(`R8b-${biz}`, other.lang === o.lang, `${biz}: y su idioma (${o.lang})`, [other.lang, o.lang]);
      await probe('reset');
    }
  } catch (e) {
    failures++;
    log(`FALLA · conductor · ${e.stack || e.message}`);
  } finally {
    fs.writeFileSync(`${dir}/result.json`, JSON.stringify({ failures, results, report }, null, 1));
    if (browser) await browser.close();
  }
  log(`\n== ${results.filter((r) => r.ok).length} de ${results.length} bien · ${failures} fallas`);
  process.exit(failures ? 1 : 0);
})();
