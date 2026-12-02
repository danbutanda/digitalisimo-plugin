// Conductor del ensayo de diseño de «Crear mi sitio» (lo llama ia-site-design.sh). Por cada negocio: construye gratis
// (sin IA), mira cada página en vista previa como la persona (1 280 y 390 px), publica, mira la portada como visitante y
// deja el sitio como estaba. Las mismas comprobaciones sirven antes y después del rediseño: con el código viejo deben
// fallar (páginas pobres, fotos repetidas, el kit, el encabezado y el pie que ya tenía el sitio).
// Uso: node run.cjs <puerto> <host> <dir>   (BIZ="salud restaurante abogado salud2", SCENARIO=vacio|con-kit)
const http = require('node:http');
const fs = require('node:fs');

const [port, host, dir] = process.argv.slice(2);
const token = fs.readFileSync(`${dir}/probe/token.txt`, 'utf8').trim();
const scenario = process.env.SCENARIO || 'vacio';
const list = (process.env.BIZ || 'salud restaurante abogado salud2').split(/\s+/).filter(Boolean);
const base = `http://${host}`;
const results = [];
const report = { scenario, biz: {} };
let failures = 0;
const log = (line) => { fs.appendFileSync(`${dir}/result.txt`, `${line}\n`); console.log(line); };
const check = (id, ok, what, detail = '') => {
  results.push({ id, what, ok: !!ok, detail: ok ? '' : String(detail).slice(0, 600) });
  if (ok) log(`ok · ${id} · ${what}`); else { failures++; log(`FALLA · ${id} · ${what}${detail ? ` · ${String(detail).slice(0, 600)}` : ''}`); }
  return !!ok;
};
const cookies = {};
function request(method, p) {
  return new Promise((resolve, reject) => {
    const req = http.request({ host: '127.0.0.1', port: Number(port), method, path: p, headers: { Host: host, Cookie: Object.entries(cookies).map(([k, v]) => `${k}=${v}`).join('; ') }, timeout: 20 * 60 * 1000 }, (res) => {
      for (const c of res.headers['set-cookie'] || []) { const [pair] = c.split(';'); const i = pair.indexOf('='); cookies[pair.slice(0, i)] = pair.slice(i + 1); }
      const chunks = [];
      res.on('data', (c) => chunks.push(c));
      res.on('end', () => { const text = Buffer.concat(chunks).toString('utf8'); let json = null; try { json = JSON.parse(text); } catch { /* no JSON */ } resolve({ status: res.statusCode, text, json }); });
    });
    req.on('error', reject);
    req.on('timeout', () => req.destroy(new Error(`tiempo agotado en ${p}`)));
    req.end();
  });
}
const probe = async (what, extra = '') => {
  const r = await request('GET', `/?digi_sd=${what}&token=${token}${extra}`);
  if (!r.json || r.json.error) throw new Error(`sonda ${what}: ${r.status} ${(r.json && r.json.error) || r.text.slice(0, 400)}`);
  return r.json;
};
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

(async () => {
  let browser;
  try {
    const puppeteer = require('puppeteer-core');
    browser = await puppeteer.launch({ executablePath: process.env.CHROME_PATH || '/usr/bin/google-chrome', headless: 'new', protocolTimeout: 40 * 60 * 1000, args: ['--no-sandbox'] });
    await probe('login');
    const prep = await probe('prepare');
    log(`== escenario ${scenario} · kit del sitio ${prep.base.kit} · diseño anterior ${JSON.stringify(prep.base.old)}`);
    const offline = async (p) => {
      await p.setRequestInterception(true);
      p.on('request', (r) => { const u = new URL(r.url()); if (['127.0.0.1', 'localhost'].includes(u.hostname) || 'data:' === u.protocol || 'blob:' === u.protocol) r.continue(); else r.abort(); });
    };
    const open = async (ctx, admin) => {
      const page = await ctx.newPage();
      page.setDefaultTimeout(180000);
      page.setDefaultNavigationTimeout(600000);
      await offline(page);
      if (admin) await page.setCookie(...Object.entries(cookies).map(([name, value]) => ({ name, value: decodeURIComponent(value), url: base })));
      return page;
    };
    const look = (page) => page.evaluate(() => {
      const h = document.querySelector('[data-elementor-type="header"]');
      const f = document.querySelector('[data-elementor-type="footer"]');
      const kit = (document.body.className.match(/elementor-kit-(\d+)/) || [])[1] || '';
      const logo = h ? [...h.querySelectorAll('img')].find((i) => { const r = i.getBoundingClientRect(); return r.width > 20 && r.height > 10 && getComputedStyle(i).visibility !== 'hidden'; }) : null;
      return { header: h ? Number(h.getAttribute('data-elementor-id')) : 0, footer: f ? Number(f.getAttribute('data-elementor-id')) : 0, kit: Number(kit), logo: !!logo, overflow: document.documentElement.scrollWidth > window.innerWidth + 2, text: document.body.innerText.slice(0, 300) };
    });
    // Contraste real en Chrome (WCAG AA): cada texto contra el fondo que de verdad tiene detrás (color o degradado;
    // sobre una foto se omite: lleva velo). 4,5:1 texto normal; 3:1 texto grande (24 px o 18,7 px en negrita).
    const contrast = (page) => page.evaluate(() => {
      const parse = (c) => { const m = String(c).match(/rgba?\(([^)]+)\)/); if (!m) return null; const p = m[1].split(/[ ,\/]+/).filter(Boolean).map(parseFloat); return { r: p[0], g: p[1], b: p[2], a: p.length > 3 ? p[3] : 1 }; };
      const lum = ({ r, g, b }) => { const f = (v) => { v /= 255; return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4); }; return 0.2126 * f(r) + 0.7152 * f(g) + 0.0722 * f(b); };
      const ratio = (a, b) => { const l1 = lum(a), l2 = lum(b); return (Math.max(l1, l2) + 0.05) / (Math.min(l1, l2) + 0.05); };
      const bgOf = (el) => {
        for (let e = el; e; e = e.parentElement) {
          const cs = getComputedStyle(e);
          if (cs.backgroundImage && 'none' !== cs.backgroundImage) {
            if (/url\(/.test(cs.backgroundImage)) return { image: true };
            const cols = [...cs.backgroundImage.matchAll(/rgba?\([^)]+\)/g)].map((m) => parse(m[0])).filter(Boolean);
            if (cols.length) return { colors: cols, how: 'degradado' };
          }
          const c = parse(cs.backgroundColor);
          if (c && c.a > 0.5) return { colors: [c], how: 'color' };
        }
        return { colors: [{ r: 255, g: 255, b: 255 }], how: 'blanco' };
      };
      const sel = '[data-elementor-type] .elementor-heading-title, [data-elementor-type] .elementor-widget-text-editor p, [data-elementor-type] .elementor-icon-box-title, [data-elementor-type] .elementor-icon-box-description, [data-elementor-type] .elementor-icon-list-text, [data-elementor-type] .elementor-button-text, [data-elementor-type] .elementor-counter-number-wrapper, [data-elementor-type] .elementor-counter-title, [data-elementor-type] .elementor-testimonial-content, [data-elementor-type] .elementor-price-list-title';
      const bad = [];
      let n = 0;
      for (const el of document.querySelectorAll(sel)) {
        const r = el.getBoundingClientRect();
        if (r.width < 2 || r.height < 2 || !el.innerText.trim()) continue;
        const cs = getComputedStyle(el);
        const fg = parse(cs.color);
        const bg = bgOf(el);
        if (!fg || bg.image) continue;
        n++;
        const min = Math.min(...bg.colors.map((c) => ratio(fg, c)));
        const big = parseFloat(cs.fontSize) >= 24 || (parseFloat(cs.fontSize) >= 18.66 && parseInt(cs.fontWeight, 10) >= 700);
        if (min < (big ? 3 : 4.5)) {
          const sec = el.closest('[class*="dsw-"]');
          bad.push(`${sec ? (sec.className.match(/dsw-[a-z_-]+( dsw-v-[a-z_]+)?/) || [''])[0] : '?'} «${el.innerText.trim().slice(0, 30)}» ${cs.color} sobre ${bg.how} ${bg.colors.map((c) => `rgb(${c.r},${c.g},${c.b})`).join('→')} = ${min.toFixed(2)}:1`);
        }
      }
      const backs = [...document.querySelectorAll('[class*="dsw-"]')].filter((e) => /\bdsw-[a-z_]+\b/.test(e.className) && e.classList.contains('e-con')).map((e) => { const cs = getComputedStyle(e); return `${(e.className.match(/dsw-[a-z_-]+( dsw-v-[a-z_]+)?/) || [''])[0]}: ${cs.backgroundImage !== 'none' ? cs.backgroundImage.slice(0, 90) : cs.backgroundColor}`; });
      return { n, bad, backs };
    });
    const visit = async (page, url, name, width) => {
      await page.setViewport({ width, height: width < 600 ? 844 : 900, isMobile: width < 600 });
      await page.goto(url, { waitUntil: 'load' });
      await sleep(700);
      const seen = await look(page);
      await page.screenshot({ path: `${dir}/${name}.png`, fullPage: true });
      return seen;
    };
    const admin = await browser.createBrowserContext();
    const pa = await open(admin, true);
    const designs = {};
    for (const biz of list) {
      log(`\n== ${biz}`);
      const built = await probe('build', `&biz=${biz}`);
      const st = built.stats;
      report.biz[biz] = { build: st, seconds: built.seconds };
      log(`construido en ${built.seconds} s · páginas ${Object.entries(st.pages).map(([k, p]) => `${k}:${p.sections} secciones/${p.images.length} fotos`).join(', ')} · repetidas ${JSON.stringify(st.repeated)} · sin usar ${JSON.stringify(st.unused)} · kit ${st.kit || '(el del sitio)'} · encabezado ${st.header} · pie ${st.footer}`);
      for (const [key, p] of Object.entries(st.pages)) {
        const min = 'esencial' === st.level ? ('inicio' === key ? 4 : 3) : ('inicio' === key ? 6 : 3);
        check(`D1-${biz}-${key}`, p.sections >= min, `«${key}» de ${biz} es una página completa (${p.sections} secciones; mínimo ${min} en «${st.level || 'completo'}»)`, JSON.stringify(p.signature));
        if ('galeria' !== key) check(`D1b-${biz}-${key}`, new Set(p.signature).size >= Math.min(3, p.sections), `«${key}» de ${biz} no repite la misma sección`, JSON.stringify(p.signature));
      }
      check(`D2-${biz}`, 0 === st.repeated.length, `${biz}: ninguna foto se repite en el sitio`, `repetidas ${JSON.stringify(st.repeated)}`);
      if (st.logos_as_photos) {
        const inSections = Object.values(st.pages).reduce((n, p) => n + p.images.length, 0);
        check(`D12-${biz}`, 0 === inSections, `${biz}: con sólo logos subidos como fotos (caso danielbutanda.com), ninguna sección lleva un logo`, JSON.stringify(Object.fromEntries(Object.entries(st.pages).map(([k, p]) => [k, p.images]))));
      } else check(`D2b-${biz}`, 0 === st.unused.length, `${biz}: todas las fotos que subió la persona se usan`, `sin usar ${JSON.stringify(st.unused)}`);
      check(`D3-${biz}`, st.kit > 0 && st.kit !== st.base.kit && st.active_kit !== st.kit, `${biz}: un kit global NUEVO para este sitio, sin activar hasta publicar (kit ${st.kit}, el del sitio ${st.base.kit}, activo ${st.active_kit})`);
      check(`D3b-${biz}`, st.old_kit_same && st.active_kit === st.base.kit, `${biz}: el kit que ya tenía el sitio sigue igual y activo mientras es borrador`);
      // Vista previa de cada página (como la persona).
      const prev = {};
      for (const [key, p] of Object.entries(st.pages)) {
        prev[key] = await visit(pa, p.preview, `${biz}-1-vista-${key}`, 1280);
        const cx = await contrast(pa);
        if ('inicio' === key) log(`fondos de la portada: ${cx.backs.join(' | ')}`);
        check(`C1-${biz}-${key}`, cx.n > 5 && 0 === cx.bad.length, `«${key}» de ${biz}: todo texto se lee sobre su fondo real (WCAG AA, ${cx.n} textos)`, cx.bad.slice(0, 6).join(' || '));
      }
      const mob = await visit(pa, st.pages.inicio.preview, `${biz}-1-vista-inicio-movil`, 390);
      log(`vista previa: encabezado ${prev.inicio.header} · pie ${prev.inicio.footer} · kit ${prev.inicio.kit}`);
      check(`D4-${biz}`, prev.inicio.header === st.header && prev.inicio.footer === st.footer, `${biz}: la vista previa lleva el encabezado y el pie NUEVOS`, JSON.stringify(prev.inicio));
      check(`D4b-${biz}`, st.kit > 0 && prev.inicio.kit === st.kit, `${biz}: la vista previa usa el kit nuevo (kit en la página ${prev.inicio.kit})`);
      check(`D5-${biz}`, mob.logo && !mob.overflow, `${biz}: en el teléfono el logo se ve en el encabezado y nada se desborda`, JSON.stringify(mob));
      designs[biz] = { kit: JSON.stringify(st.design.kit_settings && { c: st.design.kit_settings.system_colors, t: st.design.kit_settings.system_typography }), home: JSON.stringify(st.pages.inicio.signature), style: JSON.stringify(st.design.style) };
      // Publicar todo y la portada como visitante.
      const pub = await probe('publish');
      const ps = pub.stats;
      report.biz[biz].publish = ps;
      const vctx = await browser.createBrowserContext();
      const pv = await open(vctx, false);
      const pubd = await visit(pv, ps.home, `${biz}-2-publicado`, 1280);
      const pubm = await visit(pv, ps.home, `${biz}-2-publicado-movil`, 390);
      log(`publicado: encabezado ${pubd.header} · pie ${pubd.footer} · kit ${pubd.kit} (activo ${ps.active_kit})`);
      // Checklist de la lección 11 (lo que se puede comprobar solo) en la portada publicada, como visitante.
      const meta = await pv.evaluate(() => ({ title: document.title, desc: (document.querySelector('meta[name="description"]') || {}).content || '', og: (document.querySelector('meta[property="og:title"]') || {}).content || '', icon: !!document.querySelector('link[rel~="icon"]'), links: [...document.querySelectorAll('a[href]')].map((a) => ({ href: a.href, target: a.target, text: a.innerText.trim().slice(0, 40) })) }));
      check(`L11a-${biz}`, meta.title && meta.desc && meta.og, `${biz}: título, descripción y vista previa para redes en la portada`, JSON.stringify({ t: meta.title, d: meta.desc, o: meta.og }));
      check(`L11b-${biz}`, meta.icon, `${biz}: icono del sitio (favicon)`);
      const bad = [];
      for (const l of meta.links) {
        const u = new URL(l.href);
        if (u.host === host) { if (u.pathname.startsWith('/wp-admin') || u.hash) continue; const res = await request('GET', u.pathname + u.search); if (res.status >= 400) bad.push(`${l.href} → ${res.status}`); }
        else if (/^https?:$/.test(u.protocol) && '_blank' !== l.target) bad.push(`${l.href} sin abrir aparte`);
      }
      check(`L11c-${biz}`, 0 === bad.length, `${biz}: cada enlace de la portada lleva a una página que existe y los de fuera abren aparte`, bad.slice(0, 8).join(' | '));
      check(`D6-${biz}`, pubd.header === ps.header && pubd.footer === ps.footer, `${biz}: publicado, el visitante ve el encabezado y el pie NUEVOS`, JSON.stringify(pubd));
      check(`D6b-${biz}`, ps.kit > 0 && ps.active_kit === ps.kit && pubd.kit === ps.kit, `${biz}: publicado, el kit nuevo queda activo (activo ${ps.active_kit}, en la página ${pubd.kit})`);
      check(`D6c-${biz}`, ps.old_kit_same, `${biz}: el kit anterior se guarda sin cambios para poder volver`);
      check(`D5b-${biz}`, pubm.logo && !pubm.overflow, `${biz}: publicado, en el teléfono el logo se ve y nada se desborda`, JSON.stringify(pubm));
      if (process.env.EXPAND && ('1' === process.env.EXPAND || process.env.EXPAND.split(/\s+/).includes(biz))) {
        // «Ampliar sitio web» sobre el sitio publicado: lo nuevo en borrador, nada roto para quien visita.
        const homeBefore = await pv.evaluate(() => document.body.innerHTML.length);
        const ex = await probe('expand');
        const es = ex.stats;
        const after = await visit(pv, ps.home, `${biz}-4-ampliado-sin-publicar`, 1280);
        const links = await pv.evaluate(() => [...document.querySelectorAll('a[href]')].map((a) => a.href));
        const broken = [];
        for (const href of links) { const u = new URL(href); if (u.host === host && !u.hash && !u.pathname.startsWith('/wp-admin')) { const res = await request('GET', u.pathname + u.search); if (res.status >= 400) broken.push(`${href} → ${res.status}`); } }
        const newDrafts = Object.entries(es.pages).filter(([, p]) => 'draft' === p.status).map(([k]) => k);
        check(`E1-${biz}`, ex.ok && newDrafts.length > 0, `${biz}: «Ampliar sitio web» agrega páginas en borrador (${newDrafts.join(', ')})`, JSON.stringify(ex.summary).slice(0, 300));
        check(`E2-${biz}`, 0 === broken.length && after.header === ps.header, `${biz}: mientras tanto, la portada publicada no enlaza a borradores (ningún enlace roto)`, broken.join(' | '));
        const pub2 = await probe('publish');
        const fin = await visit(pv, ps.home, `${biz}-5-ampliado-publicado`, 1280);
        const st2 = pub2.stats;
        const shown = await pv.evaluate(() => document.body.innerText);
        check(`E3-${biz}`, Object.values(st2.pages).every((p) => 'publish' === p.status) && 0 === st2.repeated.length, `${biz}: al publicar, todo queda publicado y ninguna foto se repite`, JSON.stringify(st2.repeated));
        check(`E4-${biz}`, Object.entries(st2.pages).filter(([k]) => newDrafts.includes(k)).every(([, p]) => p.sections >= 3), `${biz}: las páginas nuevas son completas`);
        log(`ampliado: ${JSON.stringify(Object.fromEntries(Object.entries(st2.pages).map(([k, p]) => [k, p.sections])))} · portada ${homeBefore} → ${shown.length}`);
      }
      if ('con-kit' === scenario) {
        const old = ps.old_parts;
        check(`D7-${biz}`, old.header && 'publish' === old.header.status && old.footer && 'publish' === old.footer.status, `${biz}: el encabezado y el pie DIGITALÍSIMO anteriores siguen guardados (no se borran ni se pisan)`, JSON.stringify(old));
        const rev = await probe('revert');
        let back = {};
        if (rev.ok) back = await visit(pv, ps.home, `${biz}-3-vuelto-al-anterior`, 1280);
        check(`D7b-${biz}`, rev.ok && back.header === old.header.id && back.kit === ps.base.kit, `${biz}: «volver al diseño anterior» deja el encabezado, el pie y el kit de antes`, JSON.stringify({ rev: rev.summary, back }));
      }
      await vctx.close();
      await probe('reset');
    }
    if (designs.salud && designs.salud2) {
      check('D8', designs.salud.kit !== designs.salud2.kit && (designs.salud.home !== designs.salud2.home || designs.salud.style !== designs.salud2.style), 'dos negocios del mismo giro (salud) no salen iguales: kit (colores, letra) y portada distintos', JSON.stringify(designs));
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
