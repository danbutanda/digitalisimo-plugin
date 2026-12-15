// Conductor de elements-version-b.sh: de la versión vigente (ZIP de siempre) a la versión B (paquete transformado con
// la marca apagada) por el actualizador de WordPress, y de vuelta al ZIP de siempre, en un sitio con contenido real del
// constructor (o en una red de dos sitios). En cada fase:
//   - el front como visitante (portada, página del kit de ventas): captura de página entera y DOM calculado
//     (visual-<sitio>-<página>.png/json, comparados con la fase «antes» por ../brand-zero-trace/compare.cjs), ninguna
//     respuesta 4xx/5xx, ningún error de consola, de dónde salen los archivos del núcleo;
//   - el editor en el sitio principal: abrir el borrador, cambiar un texto, publicar, y el front lo muestra (E1–E5);
//   - «Salud del sitio»: la prueba de Elements nunca en crítico y ninguna prueba en crítico que no lo estuviera antes;
//   - el estado del plugin (versión en el disco, motor/ o elementor/, originales desplegados o para retirar).
// Fases: antes → b (actualizar; primera visita, originales por admin-ajax.php) → b-desplegado (desplegados tras esa
// visita) → b-php (originales quitados: salen por admin-ajax.php) → b-otra-vez (se vuelven a desplegar solos) → reversa
// (subir el ZIP de siempre encima). Deja <dir>/result.json y sale 1 si algo falla.
// Uso: node run.cjs <puerto> <host> <dir> <versión B> <zips>   (PUPPETEER_PATH, CHROME)
const fs = require('fs');
const http = require('http');
const path = require('path');
const { execFileSync } = require('child_process');
const [port, host, dir, versionB, zips] = process.argv.slice(2);
const puppeteer = require(path.join(process.env.PUPPETEER_PATH || '', 'puppeteer-core'));
const setup = JSON.parse(fs.readFileSync(`${dir}/setup.json`, 'utf8'));
const secret = JSON.parse(fs.readFileSync(`${dir}/secrets.json`, 'utf8')).password;
const auth = `Basic ${Buffer.from(`admin:${secret}`).toString('base64')}`;
const base = `http://${host}`;
const checks = [];
const check = (id, ok, what, detail = '') => { checks.push({ id, ok: !!ok, what, detail: ok ? '' : String(detail).slice(0, 1500) }); console.log(`${ok ? 'ok' : 'FALLA'} · ${id} · ${what}${ok ? '' : ' · ' + String(detail).slice(0, 600)}`); };
const sites = Object.entries(setup.sites).map(([blog, s]) => ({ blog, ...s, root: new URL(s.home).pathname }));
const main = sites[0];

function request(method, p, { headers = {}, body, raw = false } = {}) {
  return new Promise((resolve, reject) => {
    const data = body === undefined ? undefined : JSON.stringify(body);
    const all = { Host: host, ...headers };
    if (data !== undefined) { all['Content-Type'] = 'application/json'; all['Content-Length'] = Buffer.byteLength(data); }
    const req = http.request({ host: '127.0.0.1', port: Number(port), method, path: p, headers: all, timeout: 900000 }, (res) => {
      const chunks = [];
      res.on('data', (c) => chunks.push(c));
      res.on('end', () => { const buf = Buffer.concat(chunks); const text = buf.toString('utf8'); let json = null; try { json = JSON.parse(text); } catch {} resolve({ status: res.statusCode, headers: res.headers, text, json, buf }); });
    });
    req.on('error', reject);
    if (data !== undefined) req.write(data);
    req.end();
  });
}
const api = async (method, route, body) => {
  const r = await request(method, `/?rest_route=${encodeURIComponent(`/digi-vb/v1/${route}`)}`, { headers: { Authorization: auth }, body });
  if (r.status >= 400 || !r.json) throw new Error(`${route}: HTTP ${r.status} ${r.text.slice(0, 600)}`);
  return r.json;
};
const criticals = (st) => Object.entries(st.salud || {}).filter(([, t]) => t.status === 'critical').map(([k]) => k).sort();

(async () => {
  const profile = fs.mkdtempSync('/tmp/dvb-');
  const browser = await puppeteer.launch({ executablePath: process.env.CHROME || '/usr/bin/google-chrome', headless: 'new', userDataDir: profile, env: { ...process.env, TMPDIR: '/tmp' }, args: ['--no-sandbox', '--lang=es-MX', ...(host.includes(':') ? [] : [`--host-resolver-rules=MAP ${host} 127.0.0.1:${port}`])] });
  const visitor = await browser.createBrowserContext();
  const admin = await browser.newPage();
  await admin.goto(`${base}/wp-login.php`, { waitUntil: 'networkidle0', timeout: 180000 });
  await admin.type('#user_login', 'admin');
  await admin.type('#user_pass', 'password');
  await Promise.all([admin.waitForNavigation({ waitUntil: 'networkidle0', timeout: 180000 }), admin.click('#wp-submit')]);
  let before = null;
  const result = { setup, fases: {} };

  /** El front de todos los sitios como visitante: capturas, errores y de dónde salen los archivos. */
  async function front(phase) {
    const out = `${dir}/${phase}`;
    fs.mkdirSync(out, { recursive: true });
    const report = { errores: [], assets: [], originales_ajax: [], originales_base: [] };
    const page = await visitor.newPage();
    await page.setViewport({ width: 1280, height: 900 });
    await page.setRequestInterception(true);
    page.on('request', (req) => { const u = req.url(); if (/^https?:/i.test(u) && !u.startsWith(base)) req.abort().catch(() => {}); else req.continue().catch(() => {}); });
    page.on('pageerror', (e) => report.errores.push(`pageerror ${e.message}`));
    page.on('console', (m) => { if (m.type() === 'error' && !/Failed to load resource: net::ERR_FAILED/.test(m.text())) report.errores.push(`consola ${m.text()}`); });
    page.on('response', (res) => {
      const u = res.url();
      if (!u.startsWith(base)) return;
      if (res.status() >= 400) report.errores.push(`HTTP ${res.status()} ${u.replace(base, '')}`);
      if (/\.(css|js)(\?|$)|digitalisimo_elements_original=/.test(u)) report.assets.push(`${res.status()} ${u.replace(base, '')}`);
      if (/digitalisimo_elements_original=/.test(u)) report.originales_ajax.push(`${res.status()} ${res.headers()['content-type'] || ''} ${u.replace(base, '')}`);
      if (/\/uploads\/digitalisimo-elements\/base-/.test(u)) report.originales_base.push(`${res.status()} ${u.replace(base, '')}`);
    });
    for (const s of sites) {
      for (const [slug, id] of [['portada', 0], ['venta', s.sales]]) {
        const url = id ? `${s.home}?page_id=${id}` : s.home;
        try {
          // Dos visitas: con un solo proceso de PHP, los originales por admin-ajax.php (decenas de peticiones a PHP en
          // fila) retrasaban la fuente del tema y la foto salía con la de reserva (en el ensayo b-php); en un servidor de
          // verdad la fuente es un archivo estático. La segunda visita, ya con la caché, es la que se compara.
          await page.goto(url, { waitUntil: 'networkidle0', timeout: 240000 });
          await page.goto(url, { waitUntil: 'networkidle0', timeout: 240000 });
          await page.evaluate(async () => { for (let y = 0; y < document.body.scrollHeight; y += 600) { window.scrollTo(0, y); await new Promise((r) => setTimeout(r, 150)); } window.scrollTo(0, 0); });
          // Lo que se mueve solo no cuenta: carruseles quietos en su primera diapositiva y contenedores con su fondo ya
          // cargado (la carga diferida depende de cuándo cada uno entró en pantalla al bajar).
          await page.evaluate(() => {
            for (const el of document.querySelectorAll('.swiper, .swiper-container')) {
              const sw = el.swiper;
              if (!sw) continue;
              try { if (sw.autoplay) sw.autoplay.stop(); if (sw.params && sw.params.loop && sw.slideToLoop) sw.slideToLoop(0, 0); else sw.slideTo(0, 0); } catch (e) { /* sigue */ }
            }
            for (const el of document.querySelectorAll('.e-con.e-parent:not(.e-lazyloaded)')) el.classList.add('e-lazyloaded');
            // Animaciones de entrada y transiciones en su estado final (si no, la foto depende del momento exacto).
            const st = document.createElement('style');
            st.textContent = '*,*::before,*::after{animation-duration:0s!important;animation-delay:0s!important;transition:none!important}';
            document.head.appendChild(st);
          });
          await new Promise((r) => setTimeout(r, 2500));
          await page.evaluate(() => document.fonts.ready.then(() => true)); // la fuente del tema cargada en las dos fotos
          const digest = await page.evaluate(() => {
            const props = ['display', 'position', 'float', 'color', 'background-color', 'background-image', 'font-family', 'font-size', 'font-weight', 'font-style', 'line-height', 'letter-spacing', 'text-align', 'text-transform', 'margin-top', 'margin-right', 'margin-bottom', 'margin-left', 'padding-top', 'padding-right', 'padding-bottom', 'padding-left', 'border-top-width', 'border-top-style', 'border-top-color', 'border-bottom-width', 'border-radius', 'opacity', 'visibility', 'z-index', 'transform', 'flex-direction', 'flex-wrap', 'justify-content', 'align-items', 'gap', 'box-shadow', 'overflow'];
            const norm = (t) => String(t || '').replace(/elementor|dg(?=[-_ ]|$)|digitalisimo/gi, 'X');
            const list = [];
            for (const el of document.body.querySelectorAll('*')) {
              if (/^(SCRIPT|STYLE|LINK|NOSCRIPT|TEMPLATE|META)$/.test(el.tagName) || el.closest('#wpadminbar')) continue;
              const cs = getComputedStyle(el);
              const r = el.getBoundingClientRect();
              const st = {};
              for (const k of props) { let v = cs.getPropertyValue(k); if (k === 'background-image') v = v.replace(/url\(([^)]*)\)/g, (m, u) => `url(${norm(u.replace(/["']/g, '').split('/').pop())})`); st[k] = v; }
              const pseudo = getComputedStyle(el, '::before');
              if (pseudo.content && pseudo.content !== 'none') st['::before'] = `${pseudo.content} ${pseudo.fontFamily} ${pseudo.fontSize} ${pseudo.color}`;
              list.push({ t: el.tagName.toLowerCase(), c: norm(String(el.getAttribute('class') || '').split(/\s+/).filter(Boolean).sort().join(' ')).slice(0, 140), r: [Math.round(r.x), Math.round(r.y + window.scrollY), Math.round(r.width), Math.round(r.height)], s: st });
            }
            return list;
          });
          fs.writeFileSync(`${out}/visual-${s.blog}-${slug}.json`, JSON.stringify(digest));
          fs.writeFileSync(`${out}/visual-${s.blog}-${slug}.html`, await page.content());
          await page.screenshot({ path: `${out}/visual-${s.blog}-${slug}.png`, fullPage: true });
        } catch (e) { report.errores.push(`${url}: ${e.message}`); }
      }
    }
    // El lightbox del carrusel abre (trozo de webpack del núcleo, que arma `urls.assets`).
    await page.goto(main.home, { waitUntil: 'networkidle0', timeout: 240000 });
    await page.evaluate(() => { const a = document.querySelector('a[data-elementor-open-lightbox], a[data-dg-open-lightbox]'); if (a) a.click(); });
    await new Promise((r) => setTimeout(r, 3000));
    report.lightbox = await page.evaluate(() => !!document.querySelector('.dialog-lightbox-widget:not([style*="display: none"]), [id^="elementor-lightbox"], [id^="dg-lightbox"]'));
    await page.close();
    fs.writeFileSync(`${out}/front.json`, JSON.stringify(report, null, 1));
    return report;
  }

  /** El editor del sitio principal: abrir el borrador, cambiar el texto del botón, publicar y verlo en el front. */
  async function editor(phase) {
    const text = `Editado ${phase}`;
    const errs = [];
    const failed = [];
    const onErr = (e) => errs.push(String(e.message || e));
    const onCon = (m) => { if (m.type() === 'error' && !/favicon|status of 404/.test(m.text())) errs.push(m.text()); };
    const onResp = (r) => { if (r.status() >= 400 && r.url().startsWith(base) && !/favicon/.test(r.url())) failed.push(`${r.status()} ${r.url().replace(base, '')}`); };
    admin.on('pageerror', onErr); admin.on('console', onCon); admin.on('response', onResp);
    await admin.goto(`${main.home}wp-admin/post.php?post=${main.draft}&action=elementor`, { waitUntil: 'networkidle2', timeout: 240000 }).catch(() => null);
    const ready = await admin.waitForFunction(() => { const E = window.elementor || window.digitalisimo; try { return !!(E && window.$e && E.documents && E.documents.getCurrent() && E.getContainer && E.getPreviewView && E.getPreviewView()); } catch (e) { return false; } }, { timeout: 240000 }).then(() => true).catch(() => false);
    check(`E1-${phase}`, ready, `el editor abre (${phase})`, errs.concat(failed).join(' | '));
    let saved = 'sin abrir';
    if (ready) {
      saved = await admin.evaluate(async (t) => {
        const E = window.elementor || window.digitalisimo;
        const c = E.getContainer('b0000a2');
        if (!c) return 'no se encontró el botón';
        window.$e.run('document/elements/settings', { container: c, settings: { text: t } });
        try { await window.$e.run('document/save/publish'); } catch (e) { return 'guardar: ' + (e && e.message ? e.message : String(e)); }
        return 'ok';
      }, text).catch((e) => String(e));
      await new Promise((r) => setTimeout(r, 3000));
    }
    check(`E2-${phase}`, saved === 'ok', `cambiar un texto y publicar (${phase})`, saved + ' · ' + failed.concat(errs).join(' | '));
    const m = await api('GET', `meta/${main.draft}`);
    check(`E3-${phase}`, String(m.data || '').includes(text) && m.status === 'publish' && m.template === 'elementor_canvas', `quedó guardado y publicado con su plantilla de página (${phase})`, JSON.stringify({ status: m.status, template: m.template, data: String(m.data || '').slice(0, 200) }));
    const f = await request('GET', `${main.root}?page_id=${main.draft}`);
    check(`E4-${phase}`, f.status === 200 && f.text.includes(text), `el front muestra lo editado (${phase})`, `HTTP ${f.status}`);
    check(`E5-${phase}`, errs.length === 0, `sin errores de consola en el editor (${phase})`, errs.slice(0, 8).join(' | '));
    admin.off('pageerror', onErr); admin.off('console', onCon); admin.off('response', onResp);
  }

  function compare(phase) {
    try {
      const outp = execFileSync(process.execPath, [path.join(__dirname, '../brand-zero-trace/compare.cjs'), `${dir}/antes`, `${dir}/${phase}`], { encoding: 'utf8', env: process.env, stdio: ['ignore', 'pipe', 'pipe'] });
      return { ok: true, out: outp.trim() };
    } catch (e) { return { ok: false, out: `${e.stdout || ''}${e.stderr || ''}`.trim() }; }
  }

  async function phase(name, { expect }) {
    const st = await api('GET', 'estado');
    const fr = await front(name);
    const elements = st.salud.digitalisimo_elements_marca_paquete;
    result.fases[name] = { estado: st, front: { errores: fr.errores, originales_ajax: fr.originales_ajax.slice(0, 20), originales_base: fr.originales_base.length, assets: fr.assets.length, lightbox: fr.lightbox } };
    console.log(`== ${name}: versión ${st.version_disco} (en memoria ${st.version_memoria}), modo «${st.modo}», carpetas ${JSON.stringify(st.carpetas)}, originales ${JSON.stringify(st.bases)}, críticos de Salud ${JSON.stringify(criticals(st))}, prueba de Elements ${elements ? elements.status + ' · ' + elements.label : 'no aparece'}`);
    check(`F1-${name}`, fr.errores.length === 0, `el front no da errores ni respuestas 4xx/5xx (${name})`, fr.errores.slice(0, 10).join(' | '));
    check(`F2-${name}`, fr.lightbox, `el lightbox del carrusel abre (${name})`);
    if (before) {
      const cmp = compare(name);
      console.log(cmp.out.split('\n').map((l) => `   ${l}`).join('\n'));
      check(`F3-${name}`, cmp.ok, `el front se ve igual que antes de actualizar (${name}: DOM calculado y píxeles)`, cmp.out);
      const newCrit = criticals(st).filter((k) => !criticals(before).includes(k));
      check(`S1-${name}`, newCrit.length === 0, `«Salud del sitio» sin críticos nuevos (${name})`, newCrit.map((k) => `${k}: ${st.salud[k].label} · ${st.salud[k].description}`).join(' | '));
    }
    check(`S2-${name}`, !elements || elements.status !== 'critical', `la prueba de Elements en «Salud del sitio» no está en crítico (${name})`, elements ? `${elements.label} · ${elements.description}` : '');
    expect(st, fr, elements);
    return st;
  }

  const finish = async () => {
    await browser.close();
    fs.rmSync(profile, { recursive: true, force: true });
    result.checks = checks;
    result.failures = checks.filter((c) => !c.ok).length;
    fs.writeFileSync(`${dir}/result.json`, JSON.stringify(result, null, 1));
    console.log(`${result.failures} fallos de ${checks.length} comprobaciones`);
    process.exit(result.failures ? 1 : 0);
  };
  const folderB = `base-${versionB}`;
  const waitDeploy = async () => { for (let i = 0; i < 60; i++) { const st = await api('GET', 'estado'); if (st.bases[folderB] && st.bases[folderB].listo) return; await new Promise((r) => setTimeout(r, 3000)); } };
  const stressOk = (st, id) => {
    if (!process.env.STRESS_EXPECTED) return;
    const lines = String(st.stress || '').trim().split('\n').filter(Boolean);
    check(id, lines.some((l) => / empieza puente · ELEMENTOR_PATH existe \(puente\)/.test(l)) && lines.some((l) => / ok \d+ widgets, \d+ elementos/.test(l)), 'tras el cambio de carpeta, preparar los widgets del núcleo (include por ruta con ELEMENTOR_PATH) funciona: la carpeta anterior es un puente de enlaces duros a la nueva', st.stress);
  };
  const deployedChecks = (st, fr, el) => {
    check('B2', st.bases[folderB] && st.bases[folderB].listo && fr.originales_base.length > 0 && fr.originales_ajax.length === 0, `los originales quedan en uploads/digitalisimo-elements/${folderB}/ y el front los pide ahí`, JSON.stringify(st.bases) + ' · ' + JSON.stringify(st.despliegue));
    check('B3', el && el.status === 'good', '«Salud del sitio»: los archivos del constructor están bien y coinciden con el paquete', el ? `${el.status} · ${el.label} · ${el.description}` : 'no aparece');
  };
  const isB = (st) => st.version_disco === versionB && st.activo && st.carpetas.motor && !st.carpetas.elementor && st.carpetas.indice && st.modo === 'off';

  if (process.env.ESCENARIO === 'cli') {
    // `wp plugin update digitalisimo-elements` ya corrió en el blueprint (sin él, el sitio no habría quedado listo).
    await phase('b', { expect: (st) => {
      check('W0', isB(st) && !st.fatal, `wp plugin update pasó del ZIP de siempre ${setup.version} a la versión B ${versionB} sin errores fatales`, JSON.stringify({ v: st.version_disco, activo: st.activo, carpetas: st.carpetas, modo: st.modo, fatal: st.fatal }));
      check('W1', /digitalisimo-elements-b-/.test(st.github), 'el actualizador real eligió el ZIP de la versión B del índice (plugins.digitalisimo-elements.b)', st.github);
      stressOk(st, 'W2');
    } });
    await request('GET', main.root);
    await waitDeploy();
    await phase('b-desplegado', { expect: deployedChecks });
    await editor('b');
    await finish();
    return;
  }

  if (process.env.ESCENARIO === 'flota') {
    // Un sitio en la versión publicada antes de la B (sin guard_moved_core()) y la Release con las dos entradas.
    const st0 = await phase('antes', { expect: (st) => check('A0', st.carpetas.elementor && !st.carpetas.motor && st.modo === '' && st.version_disco === setup.version, `antes: ${setup.version}, el paquete de siempre publicado antes de la versión B`, JSON.stringify(st.carpetas)) });
    await editor('antes');
    await front('antes');
    before = st0;
    const cron = async (want, label) => {
      const p = await api('POST', 'programar');
      const r = await request('GET', `${main.root}wp-cron.php?doing_wp_cron=${encodeURIComponent(p.cerrojo || '')}`);
      let st = null;
      for (let i = 0; i < 60; i++) { st = await api('GET', 'estado'); if (want(st)) break; await new Promise((res) => setTimeout(res, 3000)); }
      const auto = await api('GET', 'auto').catch((e) => ({ error: String(e) }));
      if (!want(st)) auto.refrescado = await request('GET', `/?rest_route=${encodeURIComponent('/digi-vb/v1/auto')}&refrescar=1`, { headers: { Authorization: auth } }).then((x) => x.json || x.text.slice(0, 500)).catch((e) => String(e));
      result.fases[`cron-${label}`] = { programado: p, http: r.status, cron: r.text.slice(0, 300), auto, estado: { v: st.version_disco, carpetas: st.carpetas, modo: st.modo, github: st.github, fatal: st.fatal, stress: st.stress } };
      return { st, r };
    };
    // 1. La actualización automática con el actualizador de la versión vieja: sólo lee la entrada principal (el ZIP de siempre).
    const one = await cron((st) => st.version_disco === versionB, 'normal');
    check('C1', one.st.version_disco === versionB && one.st.carpetas.elementor && !one.st.carpetas.motor && one.st.modo === '' && one.st.activo && !one.st.fatal && one.r.status < 500, `la actualización automática de ${setup.version} instala el ZIP de siempre ${versionB} (no la B): sin cambio de carpeta ni error`, JSON.stringify(result.fases['cron-normal']));
    check('C2', /digitalisimo-elements-[0-9.]+\.zip/.test(one.st.github) && !/digitalisimo-elements-b-/.test(one.st.github), 'el actualizador anterior a la versión B descargó el ZIP de la entrada principal, nunca el de la B', one.st.github);
    await phase('normal', { expect: () => {} });
    if (process.env.ROLLBACK === '1') {
      // 2'. La comprobación de errores fatales de WordPress falla (cortafuegos, Cloudflare, contraseña del servidor): vuelve
      // a la versión anterior (restore_temp_backup() borra la carpeta del plugin con el puente puesto y repone la copia).
      fs.writeFileSync(`${dir}/scrape-falla`, '1');
      const back = await cron((st) => st.version_disco === versionB && st.carpetas.elementor && !st.carpetas.motor, 'vuelta-atras');
      const auto = result.fases['cron-vuelta-atras'].auto || {};
      check('V1', /plugin_update_fatal_error_rollback_successful/.test(String(auto.registro || '')) && !/rollback_failed/.test(String(auto.registro || '')), 'con la petición al propio sitio fallando, WordPress da la actualización a la B por fallida y repone la versión anterior sin errores', String(auto.registro || '').slice(0, 900));
      check('V2', back.st.version_disco === versionB && back.st.activo && back.st.carpetas.principal && back.st.carpetas.elementor && !back.st.carpetas.motor && !back.st.carpetas.indice && !back.st.carpetas.puente && back.st.modo === '' && !back.st.fatal, `Elements sigue instalado y activo en el ZIP de siempre ${versionB}, entero (elementor/, sin motor/ ni puente ni enlace)`, JSON.stringify({ v: back.st.version_disco, activo: back.st.activo, carpetas: back.st.carpetas, modo: back.st.modo, fatal: back.st.fatal }));
      stressOk(back.st, 'V3');
      await phase('vuelta-atras', { expect: () => {} });
      await finish();
      return;
    }
    // 2. Ya con este código: la siguiente pasa a la B de la misma versión (cambio de paquete).
    const two = await cron(isB, 'b');
    check('C3', isB(two.st) && !two.st.fatal && two.r.status < 500, `la actualización automática siguiente pasa del ZIP de siempre ${versionB} a la versión B ${versionB} sin errores (cron, wp-cron.php)`, JSON.stringify(result.fases['cron-b']));
    check('C4', /digitalisimo-elements-b-/.test(two.st.github), 'esta vez descargó el ZIP de la versión B (plugins.digitalisimo-elements.b)', two.st.github);
    stressOk(two.st, 'C5');
    await phase('b', { expect: (st, fr) => {
      const served = fr.originales_ajax.concat(fr.originales_base);
      check('B1', served.length > 0 && served.every((l) => l.startsWith('200 ')), `con la versión B los originales responden 200 (${fr.originales_ajax.length} por admin-ajax.php, ${fr.originales_base.length} de uploads)`, JSON.stringify(served.filter((l) => !l.startsWith('200 ')).slice(0, 5)));
    } });
    await waitDeploy();
    await phase('b-desplegado', { expect: deployedChecks });
    await editor('b');
    await finish();
    return;
  }

  // 1. Antes: el ZIP de siempre (versión vigente).
  before = null;
  const st0 = await phase('antes', { expect: (st) => check('A0', st.carpetas.elementor && !st.carpetas.motor && !st.carpetas.indice && st.modo === '', 'antes: el paquete de siempre (elementor/, sin marca/indice.php)', JSON.stringify(st.carpetas)) });
  await editor('antes');
  // El editor publicó el borrador, que entra en el menú de páginas del tema: la foto de referencia se vuelve a tomar.
  await front('antes');
  before = st0;

  // 2. Actualizar a la versión B por el actualizador de WordPress.
  const up = await api('POST', 'actualizar', { zip: 'b', version: versionB });
  const upOk = up.resultado && up.resultado['digitalisimo-elements/pro-elements.php'] && !(up.errores || []).length;
  check('U0', upOk, `el actualizador de WordPress instala la versión B ${versionB}`, JSON.stringify(up).slice(0, 1200));
  const folder = `base-${versionB}`;
  // Lo ejecuta el código del ZIP de siempre, que no trae el paquete transformado: los originales no se despliegan durante
  // la actualización sino después de la primera visita (Package::resolve() → deploy_later()); hasta entonces salen por
  // admin-ajax.php. Con la versión B ya instalada, la siguiente actualización los despliega en upgrader_process_complete.
  await phase('b', {
    expect: (st, fr, el) => {
      check('B0', st.version_disco === versionB && st.activo && st.carpetas.motor && !st.carpetas.elementor && st.carpetas.indice && st.modo === 'off', 'después: versión B activa, motor/ en lugar de elementor/ y la marca apagada', JSON.stringify({ v: st.version_disco, activo: st.activo, carpetas: st.carpetas, modo: st.modo }));
      // La petición que lee el estado ya puede haber desplegado al terminar (deploy_later): los originales salen por
      // admin-ajax.php o ya de uploads, pero siempre salen.
      const served = fr.originales_ajax.concat(fr.originales_base);
      check('B1', served.length > 0 && served.every((l) => l.startsWith('200 ')), `primera visita tras actualizar: los originales responden 200 (${fr.originales_ajax.length} por admin-ajax.php mientras se despliegan, ${fr.originales_base.length} ya de uploads)`, JSON.stringify(st.bases) + ' · ' + JSON.stringify(served.filter((l) => !l.startsWith('200 ')).slice(0, 5)));
    },
  });
  for (let i = 0; i < 40; i++) { const st = await api('GET', 'estado'); if (st.bases[folder] && st.bases[folder].listo) break; await new Promise((r) => setTimeout(r, 3000)); }
  await phase('b-desplegado', {
    expect: (st, fr, el) => {
      check('B2', st.bases[folder] && st.bases[folder].listo && !st.bases[folder].sin_http && st.bases[folder].archivos > 1000 && fr.originales_base.length > 0 && fr.originales_ajax.length === 0, `tras la primera visita los originales quedan en uploads/digitalisimo-elements/${folder}/ y el front los pide ahí (${fr.originales_base.length} archivos)`, JSON.stringify(st.bases) + ' · ' + JSON.stringify(st.despliegue) + ' · ' + JSON.stringify(fr.originales_ajax.slice(0, 5)));
      check('B3', el && el.status === 'good', '«Salud del sitio»: los archivos del constructor están bien y coinciden con el paquete', el ? `${el.status} · ${el.label} · ${el.description}` : 'no aparece');
    },
  });
  await editor('b');
  const kit = await api('POST', 'kit');
  check('K1', kit.hash === main.sales_hash && kit.pagina && kit.pagina.id, 'el kit de ventas lee sus plantillas igual con la versión B (mismo contenido)', JSON.stringify(kit).slice(0, 400));
  // Un original pedido por admin-ajax.php es byte a byte el del ZIP de siempre.
  const orig = await request('GET', `${main.root}wp-admin/admin-ajax.php?digitalisimo_elements_original=${versionB}/motor/assets/css/frontend.min.css`);
  const normalCss = execFileSync('unzip', ['-p', `${zips}/normal.zip`, 'digitalisimo-elements/elementor/assets/css/frontend.min.css'], { maxBuffer: 1 << 26 });
  check('B4', orig.status === 200 && /text\/css/.test(orig.headers['content-type'] || '') && orig.buf.equals(normalCss), 'admin-ajax.php sirve el original (frontend.min.css) igual al del ZIP de siempre', `HTTP ${orig.status} ${orig.headers['content-type']} ${orig.buf.length} frente a ${normalCss.length} bytes`);

  // 3. Originales sin desplegar (P-1): salen por admin-ajax.php y el sitio se ve igual.
  await api('POST', 'forzar-php');
  await phase('b-php', {
    expect: (st, fr, el) => {
      check('P1', !(st.bases[folder] && st.bases[folder].listo), 'ensayo: sin originales desplegados', JSON.stringify(st.bases));
      check('P2', fr.originales_ajax.length > 0 && fr.originales_ajax.every((l) => l.startsWith('200 ')), `sin desplegar, el front pide los originales a admin-ajax.php y responden 200 (${fr.originales_ajax.length})`, JSON.stringify(fr.originales_ajax.slice(0, 5)));
      check('P3', el && el.status === 'recommended', '«Salud del sitio»: recomendado (más lento), no crítico, mientras salen por PHP', el ? `${el.status} · ${el.label}` : 'no aparece');
    },
  });
  await api('POST', 'soltar');
  await request('GET', main.root); // la primera visita despliega al terminar (deploy_later)
  for (let i = 0; i < 40; i++) { const st = await api('GET', 'estado'); if (st.bases[folder] && st.bases[folder].listo) break; await new Promise((r) => setTimeout(r, 3000)); }
  await phase('b-otra-vez', {
    expect: (st, fr) => check('P4', st.bases[folder] && st.bases[folder].listo && fr.originales_ajax.length === 0 && fr.originales_base.length > 0, 'tras la espera, la primera visita vuelve a desplegar los originales y el front los pide a uploads', JSON.stringify({ bases: st.bases, ajax: fr.originales_ajax.length, base: fr.originales_base.length })),
  });

  // 4. Reversa: subir el ZIP de siempre encima («Reemplazar el actual por el subido»).
  const down = await api('POST', 'subir', { zip: 'normal' });
  check('R0', down.resultado === true && !(down.errores || []).length, 'subir el ZIP de siempre encima de la versión B', JSON.stringify(down).slice(0, 1200));
  await phase('reversa', {
    expect: (st, fr) => {
      check('R1', st.version_disco === setup.version && st.activo && st.carpetas.elementor && !st.carpetas.motor && !st.carpetas.indice && st.modo === '', `de vuelta en ${setup.version} con el paquete de siempre y activo`, JSON.stringify({ v: st.version_disco, activo: st.activo, carpetas: st.carpetas, modo: st.modo }));
      check('R2', !st.bases[folder] || st.bases[folder].retirar, `la carpeta ${folder} queda para retirar (se borra un día después)`, JSON.stringify(st.bases));
      check('R3', fr.originales_ajax.length === 0 && fr.originales_base.length === 0, 'el front ya no pide nada a la carpeta de originales ni a admin-ajax.php', JSON.stringify({ ajax: fr.originales_ajax.slice(0, 3), base: fr.originales_base }));
    },
  });
  await editor('reversa');

  await browser.close();
  fs.rmSync(profile, { recursive: true, force: true });
  result.checks = checks;
  result.failures = checks.filter((c) => !c.ok).length;
  fs.writeFileSync(`${dir}/result.json`, JSON.stringify(result, null, 1));
  console.log(`${result.failures} fallos de ${checks.length} comprobaciones`);
  process.exit(result.failures ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(2); });
