// Conductor de ia-classic-style.sh en Chrome: se pide el menú de la cabecera en una línea y con otra letra;
// después, dos cambios que se cortan a la mitad. Uso: node run.cjs <puerto> <carpeta>
const fs = require('node:fs');
const puppeteer = require('puppeteer-core');
const [port, dir] = process.argv.slice(2);
const base = `http://127.0.0.1:${port}`;
// Chrome no admite un socket en una ruta larga (la carpeta temporal de una corrida en la PC): el suyo, en una corta.
const profile = fs.mkdtempSync(require('node:path').join(process.env.CHROME_TMP || require('node:os').homedir(), '.dgc-'));
let checks = 0; const failed = [];
const check = (ok, what, detail = '') => { checks++; if (!ok) failed.push(what); console.log(`${ok ? 'ok' : 'FALLA'} · ${what}${ok ? '' : ` · ${String(typeof detail === 'string' ? detail : JSON.stringify(detail)).slice(0, 900)}`}`); };
const wait = (ms) => new Promise((r) => setTimeout(r, ms));
(async () => {
  const browser = await puppeteer.launch({ executablePath: process.env.CHROME || '/usr/bin/google-chrome', headless: 'new', userDataDir: profile, env: { ...process.env, TMPDIR: profile }, args: ['--no-sandbox', '--disable-gpu', '--disable-dev-shm-usage'], protocolTimeout: 600000 });
  try {
    const guest = await browser.createBrowserContext();
    // Lo que ve un visitante: cuántas filas ocupa el menú, su letra, si se sale de su lugar y qué dice la hoja.
    const seen = async (width, name) => {
      const page = await guest.newPage();
      await page.setViewport({ width, height: 800, isMobile: width < 600, hasTouch: width < 600 });
      await page.goto(`${base}/?v=${Date.now()}`, { waitUntil: 'networkidle0', timeout: 180000 });
      if (width < 600) { await page.click('.digi-nav__toggle').catch(() => {}); await wait(500); }
      const out = await page.evaluate(() => {
        const nav = document.querySelector('.digi-nav__main'); const drop = document.querySelector('nav.digi-nav__dropdown');
        const see = (n) => !!n && getComputedStyle(n).display !== 'none' && n.getBoundingClientRect().height > 0;
        const links = [...nav.querySelectorAll('.digi-nav__list > li > a')];
        const css = [...document.styleSheets].flatMap((s) => { try { return [...s.cssRules].map((r) => r.cssText); } catch { return []; } }).join('\n');
        const box = nav.closest('.elementor-widget').getBoundingClientRect(); const last = links.at(-1).getBoundingClientRect();
        const text = drop && drop.querySelector('a');
        return { main: see(nav), rows: new Set(links.map((a) => Math.round(a.getBoundingClientRect().top))).size, font: getComputedStyle(links[0]).fontSize, family: getComputedStyle(links[0]).fontFamily, weight: getComputedStyle(links[0]).fontWeight, wrap: getComputedStyle(nav.querySelector('.digi-nav__list')).flexWrap, over: Math.round(last.right - box.right), drop: see(drop), dropFont: text ? getComputedStyle(text).fontSize : '', wide: document.documentElement.scrollWidth - innerWidth, css: (css.match(/[^\n]*menu001[^\n]*(?:flex-wrap|font-size: 1\d+px)[^\n]*/g) || []).join('\n').slice(0, 600) };
      });
      await page.screenshot({ path: `${dir}/${name}.png` });
      await page.close();
      return out;
    };
    const before = { pc: await seen(1280, 'antes-escritorio'), cel: await seen(390, 'antes-celular') };
    console.log(JSON.stringify(before));
    check(before.pc.main && before.pc.rows > 1 && before.pc.font === '20px', 'Antes: en escritorio el menú sale en varias filas, con letra de 20 px', before.pc);
    const raw = await (await fetch(`${base}/?rest_route=/digi-prueba/v1/controles`)).text();
    let controls = { widgets: 0, mal: [raw.replace(/<style[\s\S]*?<\/style>|<[^>]+>/g, ' ').replace(/\s+/g, ' ').slice(0, 800) || raw.slice(0, 300)] }; try { controls = JSON.parse(raw); } catch { /* un error de PHP: queda en mal */ }
    check(controls.widgets > 100 && !controls.mal.length, `Controles reales: ${controls.widgets} piezas clásicas con ${controls.ajustes} ajustes de diseño, ninguno prohibido`, controls.mal || controls);

    const page = await browser.newPage();
    const errors = []; page.on('pageerror', (e) => errors.push(e.message));
    await page.setViewport({ width: 1200, height: 900 });
    await page.goto(`${base}/wp-login.php`, { waitUntil: 'networkidle0', timeout: 180000 });
    await page.type('#user_login', 'admin'); await page.type('#user_pass', 'password');
    await Promise.all([page.waitForNavigation({ timeout: 180000 }), page.click('#wp-submit')]);
    await page.goto(`${base}/wp-admin/admin.php?page=digitalisimo-assistant&new=1`, { waitUntil: 'networkidle0', timeout: 180000 });
    const idle = () => page.waitForFunction(() => { const t = document.querySelector('.dga-composer textarea'); return t && !t.disabled; }, { timeout: 180000 });
    const say = async (text) => { await idle(); await page.type('.dga-composer textarea', text); await page.keyboard.press('Enter'); };
    const card = async () => { await page.waitForSelector('.dga-confirm [data-decision="approve"]', { timeout: 180000 }); await wait(500); return page.$$eval('.dga-confirm .dga-card-text', (l) => l.map((n) => n.textContent)); };
    const yes = () => page.click('.dga-confirm [data-decision="approve"]');
    const thread = () => page.$eval('.dga-thread', (n) => n.textContent);
    const until = (text, ms = 180000) => page.waitForFunction((t) => document.querySelector('.dga-thread').textContent.includes(t), { timeout: ms }, text).then(() => true, () => false);

    // 1. Varios ajustes de una pieza clásica en un solo pedido.
    await say('menú en una línea, letra 13');
    const cards = await card();
    check(cards.length === 1 && /^Voy a poner el menú en una sola línea en computadora, con letra de 13 px en computadora \(antes 20 px\), letra de 15 px en celular.* en la cabecera «Cabecera principal»\. Es parte de todo tu sitio/.test(cards[0]), 'Una sola tarjeta, la que sí puede hacerse, en llano', cards);
    const model = fs.readFileSync(`${dir}/probe/modelo.jsonl`, 'utf8').trim().split('\n').map((l) => JSON.parse(l));
    check(/pieza clásica/.test(model[1].ultimo.error) && /read_style/.test(model[1].ultimo.error), 'Lo que el constructor habría rechazado se dijo al modelo antes de la tarjeta', model[1]);
    check(/los 9 enlaces de este menú ocupan más o menos \d+ px/.test(JSON.stringify(model[2].ultimo)), 'read_style dice cuánto ocupa el menú real', model[2].ultimo);
    await yes(); check(await until('Menú cambiado.'), 'Se hizo', await thread());
    const after = { pc: await seen(1280, 'despues-escritorio'), cel: await seen(390, 'despues-celular') };
    console.log(JSON.stringify(after));
    check(after.pc.rows === 1 && after.pc.wrap === 'nowrap' && after.pc.font === '13px' && after.pc.over <= 1, 'Escritorio, público: una línea, letra de 13 px y sin salirse', after.pc);
    check(/flex-wrap: nowrap/.test(after.pc.css) && /font-size: 13px/.test(after.pc.css), 'Y así lo dice la hoja pública', after.pc.css);
    check(/Verdana/.test(after.pc.family) && after.pc.weight === '600', 'La familia y el grosor siguen siendo los del sitio', after.pc);
    check(!after.cel.main && after.cel.drop && after.cel.dropFont === '15px' && after.cel.wide <= Math.max(0, before.cel.wide), 'Celular, público: el menú de botón, con letra de 15 px', after.cel);

    // Sin botón de menú en celular: en una línea ensancharía la página; ahí pasa a otra fila.
    // El servidor de Playground a veces contesta 500 a una hoja recién regenerada: se espera a que se sirva antes de medir.
    const head = JSON.parse(fs.readFileSync(`${dir}/probe/ready.json`, 'utf8')).cabecera;
    const menu = async (boton, linea) => {
      for (let i = 0; i < 8; i++) {
        await fetch(`${base}/?rest_route=/digi-prueba/v1/menu&boton=${boton}&linea=${linea}`);
        const url = ((await (await fetch(`${base}/?v=${Date.now()}`)).text()).match(new RegExp(`https?:[^"' ]*/css/post-${head}\\.css[^"' ]*`)) || [''])[0];
        if (url && (await fetch(url)).ok) return true;
        await wait(1500);
      }
      return false;
    };
    await menu('none', ''); const loose = { cel: await seen(390, 'sin-boton-suelto-celular'), tab: await seen(800, 'sin-boton-suelto-tableta') };
    await menu('none', 'nowrap'); const tight = { cel: await seen(390, 'sin-boton-celular'), tab: await seen(800, 'sin-boton-tableta'), pc: await seen(1280, 'sin-boton-escritorio') };
    console.log(JSON.stringify({ loose, tight }, (k, v) => (k === 'css' ? undefined : v)));
    check(loose.cel.font === '15px' && loose.tab.font === '13px' && tight.cel.main && tight.cel.wrap === 'wrap' && tight.cel.wide === loose.cel.wide && tight.tab.wrap === 'wrap' && tight.tab.wide === loose.tab.wide, 'Sin botón de menú, «Una sola línea» no ensancha la página en celular ni en tableta', { loose, tight });
    check(tight.pc.wrap === 'nowrap' && tight.pc.rows === 1, 'Y en computadora sigue en una línea', tight.pc);
    await menu('tablet', 'nowrap');

    // 2. Cortado DESPUÉS de guardar: se dice en el momento y el servidor comprueba que sí quedó.
    const cutAt = (when) => fetch(`${base}/?rest_route=/digi-prueba/v1/corte&cuando=${when}`);
    await say('ponle letra de 12'); await card(); await cutAt('despues'); const at = Date.now(); await yes();
    check(await until('Se cortó la conexión con tu sitio', 60000), 'Corte: la pantalla lo dice sin que la persona escriba', await thread()); const told = Date.now() - at;
    check(await until('el cambio sí quedó guardado', 60000), `Corte después de guardar: el servidor comprueba que sí quedó (aviso a los ${told} ms, respuesta a los ${Date.now() - at} ms)`, await thread());
    check(await until('Terminé.', 60000) && !(await page.$('.dga-confirm')), 'El turno sigue solo y no queda ninguna tarjeta', await thread());
    let now = await seen(1280, 'corte-despues'); check(now.font === '12px' && now.rows === 1, 'Y en el sitio se ve', now);
    // 3. Cortado ANTES de guardar.
    await say('ponle letra de 11'); await card(); await cutAt('antes'); await yes();
    check(await until('el cambio no quedó. Tu sitio sigue como estaba.', 60000), 'Corte antes de guardar: no quedó, y se dice', await thread());
    now = await seen(1280, 'corte-antes'); check(now.font === '12px', 'Y en el sitio no cambió', now);
    await idle(); await page.screenshot({ path: `${dir}/asistente.png`, fullPage: true });
    check(!errors.length, 'Sin errores en la consola', errors);
  } catch (e) { failed.push(e.message); console.log(`FALLA · ${e.stack}`); } finally { await browser.close(); fs.rmSync(profile, { recursive: true, force: true }); }
  fs.writeFileSync(`${dir}/result.json`, JSON.stringify({ checks, failures: failed.length, failed }, null, 1));
  console.log(failed.length ? `${failed.length} fallas de ${checks}` : `Estilo de lo clásico y cortes: ${checks} comprobaciones correctas.`);
  process.exit(failed.length ? 1 : 0);
})();
