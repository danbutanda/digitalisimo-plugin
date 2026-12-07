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
//   G7  sin errores de JavaScript propios;
//   G8  la huérfana que sabe qué widget era lo guarda (`originalWidgetType`) y tras guardar y recargar sigue ofreciendo
//       «Convertir»;
//   G9  editar el global en la página B cambia también el estilo (color, alineación, clases) de la página C, que no se
//       abrió: su CSS se vuelve a generar con los ajustes de la plantilla;
//   G10 plantilla en la papelera y plantilla cuyo widget no está activo: el panel dice cada cosa, no invita a quitarla,
//       ofrece «Restaurar» en la papelera, guardar la página las deja intactas y restaurar la plantilla la hace volver;
//   G11 guardar fuera del editor (`Document::save()`, como el MCP) no borra las instancias sin plantilla;
//   G12 plantilla en borrador, privada o con contraseña: un administrador ve la página primero (calienta la caché de
//       elementos) y después un visitante anónimo no ve ni la plantilla ni la copia vieja; tampoco con la caché vacía.
//   G13 en el editor, una plantilla restaurada que quedó en borrador (y otra con contraseña) no sale como «ya no existe»:
//       se edita con sus ajustes, el panel dice que no está publicada sin ofrecer «Convertir» ni «Quitar», y
//       «Publicar plantilla» la publica y vuelve a verse en el sitio.
//   G14 el panel nunca queda sin salida: si el templateID apunta a otra entrada (no una plantilla de widget) dice «ya no
//       existe» y ofrece «Convertir» y «Quitar»; con la plantilla vacía o dañada, «Convertir» si se sabe qué widget era y
//       «Quitar» si no; en el sitio no se pinta ni la otra entrada ni la copia.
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
    check('G8a', byId.e6orf06 && byId.e6orf06.originalWidgetType === 'heading' && byId.e6orf06.widgetType === 'digitalisimo-global' && byId.e3sav03 && byId.e3sav03.originalWidgetType === 'heading', 'lo guardado dice qué widget es cada instancia (también la huérfana que no se tocó)', JSON.stringify(saved.saved));
    const front = await get(`/?page_id=${seed.page}`);
    check('G6e', /Titular editado/.test(front.text) && !/Titular huérfano sin tipo/.test(front.text), 'el sitio pinta el global con el cambio y nada nuevo de la huérfana', (front.text.match(/<h[1-6][^>]*elementor-heading-title[^>]*>[^<]*/g) || []).join(' | '));
    await ed.screenshot({ path: `${dir}/editor.png` });

    const openEditor = async (pageId, waitId) => {
      const t1 = Date.now();
      await ed.evaluate((u) => { location.href = u; }, `http://${host}/wp-admin/post.php?post=${pageId}&action=elementor`);
      let ok = false;
      while (!ok && Date.now() - t1 < 600000) {
        await sleep(3000);
        ok = await ed.evaluate((w) => !!(window.elementor && elementor.getContainer && elementor.getContainer(w) && document.querySelector('#elementor-preview-iframe')), waitId).catch(() => false);
      }
      if (!ok) throw new Error(`el editor no cargó la página ${pageId} en 600 s`);
      await sleep(4000);
    };
    const visible = (sel) => ed.evaluate((s) => { const b = document.querySelector(s); return !!b && b.offsetParent !== null; }, sel);
    const publish = async () => { await ed.evaluate(() => $e.run('document/save/publish')); await sleep(9000); };
    const frontOf = async (pageId) => {
      const html = (await get(`/?page_id=${pageId}`)).text;
      const heads = html.match(/elementor-heading-title[^>]*>[^<]*/g) || [];
      const css = [];
      for (const m of html.matchAll(/href=['"]https?:\/\/[^'"]*(\/wp-content\/uploads\/elementor\/css\/post-\d+\.css)[^'"]*['"]/g)) css.push((await get(m[1])).text);
      for (const m of html.matchAll(/<style[^>]*>([\s\S]*?)<\/style>/g)) css.push(m[1]);
      return { html, heads, css: css.join('\n') };
    };

    log('== G9 el estilo del global llega a las páginas que no se abren');
    const cBefore = await frontOf(seed.c);
    check('G9a', cBefore.heads.some((h) => /Plantilla actual/.test(h)) && /#00FF00/i.test(cBefore.css) && !/#FF0000/i.test(cBefore.css) && !/clase-vieja/.test(cBefore.html), 'la página C ya pinta el global con el estilo de la plantilla, no con su copia vieja', JSON.stringify({ heads: cBefore.heads, css: (cBefore.css.match(/[^}]*elementor-global-\d+[^}]*\}/g) || []) }));
    await openEditor(seed.b, 'b2own02');
    await ed.evaluate(() => $e.run('document/elements/settings', { container: elementor.getContainer('b2own02'), settings: { title: 'Editado en B', title_color: '#0000FF' } }));
    await sleep(1200);
    await publish();
    const green = await probe('data', `&id=${seed.green}`);
    check('G9b', green.saved && green.saved[0] && green.saved[0].settings.title === 'Editado en B' && green.saved[0].settings.title_color === '#0000FF', 'la plantilla guarda el título y el color editados en B', JSON.stringify(green.saved));
    const cAfter = await frontOf(seed.c);
    const cGlobalRules = cAfter.css.match(/[^}]*elementor-global-\d+[^}]*\}/g) || [];
    check('G9c', cAfter.heads.filter((h) => /Editado en B/.test(h)).length === 2 && /#0000FF/i.test(cAfter.css) && !/#00FF00/i.test(cAfter.css) && !/#FF0000/i.test(cAfter.css) && !/clase-vieja/.test(cAfter.html), 'la página C (sin abrir) muestra el título y el color nuevos', JSON.stringify({ heads: cAfter.heads, rules: cGlobalRules }));
    const bAfter = await frontOf(seed.b);
    check('G9d', bAfter.heads.filter((h) => /Editado en B/.test(h)).length === 2 && /#0000FF/i.test(bAfter.css) && !/clase-vieja/.test(bAfter.html), 'la página B también, las dos instancias', JSON.stringify({ heads: bAfter.heads }));

    log('== G11 guardar fuera del editor (MCP)');
    const mcp = await probe('mcpsave', `&id=${seed.mcp}`);
    const mIds = ((mcp.saved && mcp.saved[0] && mcp.saved[0].elements) || []).map((e) => e.id);
    check('G11', mcp.ok !== false && mIds.includes('m1orf01') && mIds.includes('m2tra02'), 'Document::save() fuera del editor conserva las instancias sin plantilla y con la plantilla en la papelera', JSON.stringify(mcp));
    log('== G12 plantillas que no son públicas: administrador primero, visitante después');
    const HIDDEN = /Plantilla draft|Plantilla privada|Plantilla con clave|Copia vieja F/;
    check('G12a', seed.statuses && seed.statuses.draft === 'draft' && seed.statuses.private === 'private' && seed.statuses.password === 'publish', 'las tres plantillas quedaron en borrador, privada y con contraseña', JSON.stringify(seed.statuses));
    await probe('uncache', `&id=${seed.f}`);
    await ed.goto(`http://${host}/?page_id=${seed.f}`, { waitUntil: 'networkidle0', timeout: 180000 });
    const adminHeads = await ed.evaluate(() => [...document.querySelectorAll('.elementor-heading-title')].map((h) => h.textContent.trim()));
    const warmed = await probe('cached', `&id=${seed.f}`);
    check('G12b', adminHeads.includes('Normal F') && !adminHeads.some((h) => HIDDEN.test(h)), 'el administrador ve la página sin las plantillas que no son públicas (ni sus copias)', JSON.stringify({ adminHeads, warmed }));
    const anonWarm = await frontOf(seed.f);
    check('G12c', anonWarm.heads.some((h) => /Normal F/.test(h)) && !HIDDEN.test(anonWarm.html), `después, el visitante anónimo no ve ni la plantilla ni la copia (caché ${warmed.cached ? 'caliente' : 'sin guardar'})`, JSON.stringify(anonWarm.heads));
    await probe('uncache', `&id=${seed.f}`);
    const anonCold = await frontOf(seed.f);
    check('G12d', anonCold.heads.some((h) => /Normal F/.test(h)) && !HIDDEN.test(anonCold.html), 'con la caché vacía, el visitante anónimo tampoco', JSON.stringify(anonCold.heads));

    log('== G13 plantilla restaurada que quedó en borrador, en el editor');
    await openEditor(seed.q, 'q4norm4');
    const qModels = await ed.evaluate(() => ['q1mig01', 'q2sav02', 'q3pas03'].map((id) => { const c = elementor.getContainer(id); return c ? { id, widgetType: c.model.get('widgetType'), missing: !!c.model.get('digiGlobalMissing'), state: c.model.get('digiGlobalState') || '', hidden: c.model.get('digiGlobalHidden') || '', publish: !!c.model.get('digiGlobalPublish'), title: c.settings.get('title') } : { id, gone: true }; }));
    check('G13a', seed.restoredStatus === 'draft' && qModels[0].widgetType === 'heading' && !qModels[0].missing && qModels[0].hidden === 'unpublished' && qModels[0].title === 'Plantilla restaurada'
      && qModels[1].widgetType === 'heading' && !qModels[1].missing && qModels[1].hidden === 'unpublished' && qModels[1].publish && qModels[1].title === 'Plantilla restaurada'
      && qModels[2].widgetType === 'heading' && !qModels[2].missing && qModels[2].hidden === 'password' && !qModels[2].publish && qModels[2].title === 'Plantilla con clave Q', 'el editor recibe cada instancia con los ajustes de su plantilla y marcada «no publicada» o «con contraseña», no «ya no existe»', JSON.stringify({ status: seed.restoredStatus, qModels }));
    const pQ2 = await open('q2sav02');
    const q2Tools = { publish: await visible('#digi-global-widget-publish'), convert: await visible('#digi-global-widget-convert'), remove: await visible('#digi-global-widget-remove'), edit: await visible('#elementor-global-widget-locked-edit') };
    check('G13b', /no está publicada; publícala para que vuelva a verse/.test(pQ2.text) && !/ya no existe|Quitar|Convertir/.test(pQ2.text) && q2Tools.publish && q2Tools.edit && !q2Tools.convert && !q2Tools.remove && !THIRD.test(pQ2.text + pQ2.title), 'el panel dice que no está publicada, deja «Editar» y ofrece «Publicar plantilla», sin «Convertir» ni «Quitar»', JSON.stringify({ pQ2, q2Tools }));
    const pQ3 = await open('q3pas03');
    check('G13c', /tiene contraseña; quítasela para que vuelva a verse/.test(pQ3.text) && !/ya no existe|Quitar|Convertir/.test(pQ3.text) && !(await visible('#digi-global-widget-publish')), 'con contraseña: lo dice, sin «Publicar» ni «Quitar»', JSON.stringify(pQ3));
    await open('q1mig01');
    await click('#elementor-global-widget-locked-edit .elementor-button');
    const q1Edit = await panel();
    check('G13d', q1Edit.page === 'editor' && q1Edit.titleControl, '«Editar» abre los controles de la plantilla en borrador (también la migrada sin tipo)', JSON.stringify(q1Edit));
    await open('q2sav02');
    await click('#digi-global-widget-publish .elementor-button');
    // La respuesta de «Publicar» tarda en Playground: se espera hasta 30 s a que el panel diga cómo terminó.
    let afterPublish = await panel();
    for (let i = 0; i < 30 && !/ya está publicada|No se pudo publicar/.test(afterPublish.text); i++) { await sleep(1000); afterPublish = await panel(); }
    const restoredNow = await probe('data', `&id=${seed.restored}`);
    const qFront = await frontOf(seed.q);
    check('G13e', restoredNow.status === 'publish' && /ya está publicada/.test(afterPublish.text) && qFront.heads.filter((h) => /Plantilla restaurada/.test(h)).length === 2 && !/Copia vieja Q|Plantilla con clave Q/.test(qFront.html), '«Publicar plantilla» la publica y las dos instancias vuelven a verse en el sitio (la de la clave, no)', JSON.stringify({ status: restoredNow.status, text: afterPublish.text, heads: qFront.heads }));

    log('== G14 el panel siempre tiene salida (otra entrada, plantilla vacía)');
    const tools = async () => ({ convert: await visible('#digi-global-widget-convert'), remove: await visible('#digi-global-widget-remove'), publish: await visible('#digi-global-widget-publish'), restore: await visible('#digi-global-widget-restore') });
    const xModels = await ed.evaluate(() => ['x1ali01', 'x2bro02', 'x3bro03'].map((id) => { const c = elementor.getContainer(id); return c ? { id, widgetType: c.model.get('widgetType'), state: c.model.get('digiGlobalState') || '', hidden: c.model.get('digiGlobalHidden') || '', title: c.settings.get('title') } : { id, gone: true }; }));
    check('G14a', xModels[0].state === 'missing' && xModels[0].widgetType === 'heading' && !xModels[0].hidden && xModels[0].title === 'Copia ajena X1' && xModels[1].state === 'broken' && xModels[2].state === 'broken' && xModels[2].widgetType === 'heading', 'el editor recibe la que apunta a otra entrada como «ya no existe» (con su copia) y la de la plantilla vacía como «dañada»', JSON.stringify(xModels));
    const pX1 = await open('x1ali01');
    const tX1 = await tools();
    check('G14b', /ya no existe/.test(pX1.text) && tX1.convert && tX1.remove && !tX1.publish && !tX1.restore && !THIRD.test(pX1.text + pX1.title), 'otra entrada: «ya no existe», con «Convertir» y «Quitar», sin «Publicar» ni «Restaurar»', JSON.stringify({ pX1, tX1 }));
    const pX2 = await open('x2bro02');
    const tX2 = await tools();
    check('G14c', /vacía o dañada/.test(pX2.text) && /quitarlo/.test(pX2.text) && !/convertirlo/i.test(pX2.text) && tX2.remove && !tX2.convert, 'plantilla vacía sin saber qué widget era: no promete convertirlo y ofrece «Quitar»', JSON.stringify({ pX2, tX2 }));
    const pX3 = await open('x3bro03');
    const tX3 = await tools();
    check('G14d', /vacía o dañada/.test(pX3.text) && /convertirlo/i.test(pX3.text) && tX3.convert, 'plantilla vacía sabiendo qué widget era: «Convertir»', JSON.stringify({ pX3, tX3 }));
    check('G14e', !/Pagina ajena|Copia ajena|Copia rota/.test(qFront.html), 'en el sitio no se pinta ni la otra entrada ni la copia', JSON.stringify(qFront.heads));

    log('== G10 plantilla en la papelera y widget no activo');
    await openEditor(seed.states, 's3norm3');
    const st = await ed.evaluate(() => ['s1tra01', 's2unr02'].map((id) => { const c = elementor.getContainer(id); return c ? { id, state: c.model.get('digiGlobalState'), restore: c.model.get('digiGlobalRestoreUrl') || '' } : { id, gone: true }; }));
    check('G10a', st[0].state === 'trash' && /action=untrash/.test(st[0].restore) && st[1].state === 'unavailable', 'el editor recibe cada estado (papelera con enlace para restaurar, widget no activo)', JSON.stringify(st));
    const pTrash = await open('s1tra01');
    const trashTools = { restore: await visible('#digi-global-widget-restore'), convert: await visible('#digi-global-widget-convert'), remove: await visible('#digi-global-widget-remove'), href: await ed.evaluate(() => (document.querySelector('#digi-global-widget-restore a') || {}).href || '') };
    check('G10b', /está en la papelera; restáurala y vuelve a funcionar/.test(pTrash.text) && !/ya no existe|Quitar|quitarlo/i.test(pTrash.text.replace(/Restaurar/g, '')) && trashTools.restore && !trashTools.convert && !trashTools.remove && /action=untrash/.test(trashTools.href) && !THIRD.test(pTrash.text + pTrash.title), 'papelera: lo dice, ofrece «Restaurar» y no invita a quitarlo', JSON.stringify({ pTrash, trashTools }));
    const pUnreg = await open('s2unr02');
    const unregTools = { restore: await visible('#digi-global-widget-restore'), convert: await visible('#digi-global-widget-convert'), remove: await visible('#digi-global-widget-remove') };
    check('G10c', /El tipo de bloque no está activo; al activarlo vuelve solo/.test(pUnreg.text) && !/ya no existe/.test(pUnreg.text) && !unregTools.restore && !unregTools.convert && !unregTools.remove && !THIRD.test(pUnreg.text + pUnreg.title), 'widget no activo: lo dice y no ofrece quitarlo ni convertirlo', JSON.stringify({ pUnreg, unregTools }));
    await ed.evaluate(() => $e.run('document/elements/settings', { container: elementor.getContainer('s3norm3'), settings: { title: 'Normal editado' } }));
    await sleep(800);
    await publish();
    const stSaved = await probe('data', `&id=${seed.states}`);
    const sById = Object.fromEntries((stSaved.saved[0].elements || []).map((e) => [e.id, e]));
    check('G10d', sById.s1tra01 && sById.s1tra01.widgetType === 'digitalisimo-global' && String(sById.s1tra01.templateID) === String(seed.trashed) && sById.s1tra01.originalWidgetType === 'heading' && sById.s1tra01.settings.title === 'Copia en papelera' && sById.s1tra01.settings.header_size === 'h3'
      && sById.s2unr02 && sById.s2unr02.widgetType === 'digitalisimo-global' && String(sById.s2unr02.templateID) === String(seed.unreg) && sById.s2unr02.settings.title === 'Copia de widget apagado'
      && sById.s3norm3 && sById.s3norm3.settings.title === 'Normal editado', 'guardar la página deja intactas las dos instancias', JSON.stringify(stSaved.saved));
    await ed.goto(trashTools.href, { waitUntil: 'networkidle0', timeout: 180000 });
    const restored = await probe('data', `&id=${seed.trashed}&status=1`);
    const stFront = await frontOf(seed.states);
    check('G10e', restored.status === 'publish' && stFront.heads.some((h) => /Plantilla en papelera/.test(h)), '«Restaurar» devuelve la plantilla publicada y la instancia vuelve a verse en el sitio', JSON.stringify({ status: restored.status, heads: stFront.heads }));

    log('== G8 la huérfana sigue ofreciendo «Convertir» tras guardar y recargar');
    await openEditor(seed.page, 'e6orf06');
    const p6 = await open('e6orf06');
    check('G8b', /ya no existe/.test(p6.text) && await visible('#digi-global-widget-convert'), 'tras guardar y recargar, la huérfana todavía se puede convertir', JSON.stringify(p6));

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
