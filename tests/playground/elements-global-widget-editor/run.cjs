// Ensayo del widget global en el editor de DIGITALÍSIMO Elements contra el Playground que levantó
// elements-global-widget-editor.sh (portada sembrada por la sonda: plantilla de encabezado y cinco instancias).
//   G1  el editor recibe cada instancia vinculada (PRO `global`, propia `digitalisimo-global`, propia ya guardada) con el
//       tipo y los ajustes de su plantilla y su `templateID`;
//   G2  el panel «bloqueado» sale en español y sin nombres de terceros;
//   G3  «Editar» abre los controles del widget (pestaña Contenido con el campo del título), no sólo «Avanzado»;
//   G4  «Desvincular» (diálogo en español) deja un widget normal en el mismo lugar con el mismo contenido;
//   G5  la instancia cuya plantilla no existe sigue en el editor, el panel lo explica en español y ofrece convertirla en
//       widget normal (si se sabe qué widget era: conserva sus ajustes) o quitarla;
//   G6  editar el global y guardar: la plantilla cambia, las instancias siguen globales (cada una con su tipo), la
//       desvinculada y la convertida quedan como widgets normales y la huérfana no convertida no se pierde;
//   G7  sin errores de JavaScript propios.
// Escribe <dir>/result.txt y <dir>/result.json. Uso: node run.cjs <puerto> <host> <dir>
const http = require('node:http');
const fs = require('node:fs');
const puppeteer = require('puppeteer-core');

const [port, host, dir] = process.argv.slice(2);
const token = fs.readFileSync(`${dir}/probe/token.txt`, 'utf8').trim();
const results = [];
let failures = 0;
const log = (line) => { fs.appendFileSync(`${dir}/result.txt`, `${line}\n`); console.log(line); };
const check = (id, ok, what, detail = '') => {
  results.push({ id, what, ok: !!ok, detail: ok ? '' : String(detail).slice(0, 1500) });
  if (ok) log(`ok · ${id} · ${what}`);
  else { failures++; log(`FALLA · ${id} · ${what}${detail ? ` · ${String(detail).slice(0, 1500)}` : ''}`); }
  return !!ok;
};
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
function get(path) {
  return new Promise((resolve, reject) => {
    const req = http.request({ host: '127.0.0.1', port: Number(port), method: 'GET', path, headers: { Host: host }, timeout: 600000 }, (res) => {
      const chunks = [];
      res.on('data', (c) => chunks.push(c));
      res.on('end', () => { const text = Buffer.concat(chunks).toString('utf8'); let json = null; try { json = JSON.parse(text); } catch { /* */ } resolve({ status: res.statusCode, text, json }); });
    });
    req.on('error', reject);
    req.end();
  });
}
const probe = async (step, extra = '') => {
  const res = await get(`/?digi_gw=${step}&token=${token}${extra}`);
  if (res.status !== 200 || !res.json) throw new Error(`sonda ${step}: HTTP ${res.status} ${res.text.slice(0, 400)}`);
  return res.json;
};
const THIRD = /Elementor|Global Editing|Your Global Widget|Unlink|locked/;

(async () => {
  fs.writeFileSync(`${dir}/result.txt`, '');
  const seed = await probe('seed');
  log(`== portada ${seed.page}, plantilla ${seed.template}, plantilla inexistente ${seed.missing}`);
  const profile = fs.mkdtempSync('/tmp/digi-gw-');
  const browser = await puppeteer.launch({ executablePath: process.env.CHROME_PATH || '/usr/bin/google-chrome', headless: 'new', userDataDir: profile, env: { ...process.env, TMPDIR: '/tmp' }, args: ['--no-sandbox', '--disable-gpu', '--disable-dev-shm-usage'] });
  const errors = [];
  try {
    const ed = await browser.newPage();
    await ed.setViewport({ width: 1440, height: 900 });
    ed.on('pageerror', (e) => errors.push(`${e.name || ''}: ${e.message || ''} ${String(e.stack || '').split('\n').slice(0, 3).join(' / ')}`));
    await ed.goto(`http://${host}/wp-login.php`, { waitUntil: 'networkidle0', timeout: 180000 });
    await ed.type('#user_login', 'admin');
    await ed.type('#user_pass', 'password');
    await Promise.all([ed.waitForNavigation({ waitUntil: 'networkidle0', timeout: 180000 }), ed.click('#wp-submit')]);
    const t0 = Date.now();
    await ed.evaluate((u) => { location.href = u; }, `http://${host}/wp-admin/post.php?post=${seed.page}&action=elementor`);
    let ready = false;
    while (!ready && Date.now() - t0 < 600000) {
      await sleep(3000);
      ready = await ed.evaluate(() => !!(window.elementor && elementor.getContainer && elementor.getContainer('e2own02') && document.querySelector('#elementor-preview-iframe'))).catch(() => false);
    }
    if (!ready) throw new Error('el editor no cargó la portada en 600 s');
    await sleep(4000);
    log(`   editor listo en ${Math.round((Date.now() - t0) / 1000)} s`);

    const panel = () => ed.evaluate(() => ({
      route: $e.routes.getCurrent('panel'),
      page: elementor.getPanelView().getCurrentPageName(),
      title: (document.querySelector('#elementor-panel-header-title') || {}).textContent || '',
      text: ((document.querySelector('#elementor-panel-content-wrapper') || {}).innerText || '').slice(0, 600),
      titleControl: !!document.querySelector('#elementor-panel-content-wrapper .elementor-control-title'),
      dialog: ((document.querySelector('#elementor-global-widget-unlink-dialog') || {}).innerText || ''),
    }));
    const model = (id) => ed.evaluate((id) => { const c = elementor.getContainer(id); return c ? { widgetType: c.model.get('widgetType'), templateID: c.model.get('templateID'), missing: !!c.model.get('digiGlobalMissing'), title: c.settings.get('title') } : null; }, id);
    const open = async (id) => {
      await ed.evaluate(() => { $e.run('document/elements/deselect-all'); $e.route('panel/elements/categories'); }).catch(() => {});
      await sleep(500);
      await ed.evaluate((id) => elementor.getContainer(id).model.trigger('request:edit'), id);
      await sleep(1500);
      return panel();
    };
    const click = async (selector) => { await ed.evaluate((s) => { const b = document.querySelector(s); if (!b) throw new Error('sin botón ' + s); b.click(); }, selector); await sleep(2500); };
    const children = () => ed.evaluate(() => elementor.getPreviewContainer().children[0].children.map((c) => ({ id: c.id, widgetType: c.model.get('widgetType'), templateID: c.model.get('templateID') || null, title: c.settings.get('title') })));

    log('== G1–G3 instancias vinculadas');
    for (const id of ['e1pro01', 'e2own02', 'e3sav03']) {
      const m = await model(id);
      check(`G1-${id}`, m && m.widgetType === 'heading' && String(m.templateID) === String(seed.template) && m.title === 'Titular desde la plantilla', `${id}: el editor la recibe con el tipo y los ajustes de su plantilla`, JSON.stringify(m));
      const locked = await open(id);
      check(`G2-${id}`, locked.page === 'globalWidget' && locked.title === 'Edición global' && /bloqueado/.test(locked.text) && /Editar/.test(locked.text) && /Desvincular/.test(locked.text) && !THIRD.test(locked.text + locked.title), `${id}: panel «bloqueado» en español y sin nombres de terceros`, JSON.stringify(locked));
      await click('#elementor-global-widget-locked-edit .elementor-button');
      const edit = await panel();
      check(`G3-${id}`, edit.page === 'editor' && edit.route === 'panel/editor/content' && edit.titleControl, `${id}: «Editar» abre los controles del widget (Contenido, título)`, JSON.stringify(edit));
    }

    log('== G4 Desvincular');
    const before = await children();
    await open('e2own02');
    await click('#elementor-global-widget-locked-unlink .elementor-button');
    const dlg = await panel();
    check('G4a', /Desvincular widget/.test(dlg.dialog) && /Cancelar/.test(dlg.dialog) && !THIRD.test(dlg.dialog), 'el diálogo de «Desvincular» sale en español', JSON.stringify(dlg.dialog));
    await click('#elementor-global-widget-unlink-dialog .dialog-ok');
    // «Desvincular» pide la plantilla al servidor antes de cambiar el elemento: Playground tarda, se espera hasta 30 s.
    let after = await children();
    for (let i = 0; i < 30 && after.some((c) => c.id === 'e2own02'); i++) { await sleep(1000); after = await children(); }
    const idx = before.findIndex((c) => c.id === 'e2own02');
    const unlinked = after[idx];
    check('G4b', !after.some((c) => c.id === 'e2own02') && unlinked && unlinked.widgetType === 'heading' && !unlinked.templateID && unlinked.title === 'Titular desde la plantilla', '«Desvincular» deja un widget normal en el mismo lugar con el mismo contenido', JSON.stringify(after));

    log('== G5 plantilla inexistente');
    const orphanA = await model('e4orf04');
    const orphanB = await model('e5orf05');
    check('G5a', orphanA && orphanA.missing && orphanB && orphanB.missing && orphanB.widgetType === 'heading', 'las instancias sin plantilla siguen en el editor, marcadas', JSON.stringify({ orphanA, orphanB }));
    if (orphanA) {
      const pa = await open('e4orf04');
      const convertVisible = await ed.evaluate(() => { const b = document.querySelector('#digi-global-widget-convert'); return !!b && b.offsetParent !== null; });
      check('G5b', /ya no existe/.test(pa.text) && /Quitar/.test(pa.text) && !convertVisible && !THIRD.test(pa.text + pa.title), 'sin saber qué widget era: lo explica en español y ofrece quitarlo', JSON.stringify(pa));
    }
    if (orphanB) {
      const pb = await open('e5orf05');
      check('G5c', /ya no existe/.test(pb.text) && /Convertir/.test(pb.text) && !THIRD.test(pb.text + pb.title), 'sabiendo qué widget era: ofrece convertirlo en widget normal, en español', JSON.stringify(pb));
      const idxB = (await children()).findIndex((c) => c.id === 'e5orf05');
      await click('#digi-global-widget-convert .elementor-button');
      const now = await children();
      const conv = now[idxB];
      check('G5d', !now.some((c) => c.id === 'e5orf05') && conv && conv.widgetType === 'heading' && !conv.templateID && conv.title === 'Titular huérfano', 'la convierte en widget normal con su contenido, en el mismo lugar', JSON.stringify(now));
      const pc = await panel();
      check('G5e', pc.page === 'editor' && pc.titleControl, 'y queda abierta para editarla', JSON.stringify(pc));
    }

    log('== G6 editar el global y guardar');
    await ed.evaluate(() => $e.run('document/elements/settings', { container: elementor.getContainer('e3sav03'), settings: { title: 'Titular editado' } }));
    await sleep(1000);
    await ed.evaluate(() => $e.run('document/save/publish'));
    await sleep(8000);
    const saved = await probe('data', `&id=${seed.page}`);
    const tpl = await probe('data', `&id=${seed.template}`);
    const byId = Object.fromEntries((saved.saved[0].elements || []).map((e) => [e.id, e]));
    const normal = (saved.saved[0].elements || []).filter((e) => e.widgetType === 'heading' && !e.templateID).map((e) => e.settings && e.settings.title);
    check('G6a', tpl.saved && tpl.saved[0] && tpl.saved[0].settings.title === 'Titular editado', 'la plantilla guarda el cambio hecho en el global', JSON.stringify(tpl.saved));
    check('G6b', byId.e1pro01 && byId.e1pro01.widgetType === 'global' && byId.e3sav03 && byId.e3sav03.widgetType === 'digitalisimo-global' && String(byId.e3sav03.templateID) === String(seed.template), 'las instancias siguen globales, cada una con su tipo y su plantilla', JSON.stringify(saved.saved));
    check('G6c', normal.includes('Titular desde la plantilla') && normal.includes('Titular huérfano'), 'la desvinculada y la convertida quedan como widgets normales', JSON.stringify(normal));
    check('G6d', byId.e4orf04 && byId.e4orf04.widgetType === 'digitalisimo-global' && String(byId.e4orf04.templateID) === String(seed.missing), 'la huérfana que no se tocó no se pierde al guardar', JSON.stringify(saved.saved));
    const front = await get(`/?page_id=${seed.page}`);
    check('G6e', /Titular editado/.test(front.text) && !/Titular huérfano sin tipo/.test(front.text), 'el sitio pinta el global con el cambio y nada nuevo de la huérfana', (front.text.match(/<h[1-6][^>]*elementor-heading-title[^>]*>[^<]*/g) || []).join(' | '));
    await ed.screenshot({ path: `${dir}/editor.png` });
  } catch (e) {
    check('X', false, 'el ensayo terminó', e.stack || e.message);
  } finally {
    const own = errors.filter((m) => !/ViewTransition|Transition was aborted/.test(m));
    check('G7', own.length === 0, 'sin errores de JavaScript en el editor', own.join(' | '));
    fs.writeFileSync(`${dir}/result.json`, JSON.stringify({ failures, results }, null, 2));
    await browser.close();
    fs.rmSync(profile, { recursive: true, force: true });
  }
  log(failures ? `${failures} fallas` : 'todo cuadra');
  process.exit(failures ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
