// IA Tools · «Crear mi sitio» en el navegador, sin navegador (docs/ASSISTANT.md, «Sitio desde cero»):
//   U1  wizard.js compila sin transpilar, sólo usa wp.element y wp.media, nunca construye HTML con cadenas ni pide
//       nada fuera del sitio, y no deja rastro de servicios ajenos;
//   U2  wizard.css sólo toca su pantalla y se acomoda al teléfono;
//   U3  el recorrido con un React mínimo y un fetch simulado: lo mínimo (nombre y giro) se pide antes de seguir, cada
//       «Siguiente» guarda el perfil con los dos nonces, las sugerencias del giro, el horario, el costo antes de crear
//       y las dos opciones (con IA y gratis), el avance paso a paso hasta terminar, la lista con «Ver» y «Editar» y
//       «Publicar todo» sólo tras confirmar.
// Uso: node tests/ia-site-wizard-ui.mjs
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const dir = new URL('../digitalisimo-ia-tools/assets/site-wizard/', import.meta.url);
const js = readFileSync(new URL('wizard.js', dir), 'utf8');
const css = readFileSync(new URL('wizard.css', dir), 'utf8');
let checks = 0;
const ok = (value, message) => { assert.ok(value, message); checks++; };

/* U1: forma */
ok(!!new vm.Script(js, { filename: 'wizard.js' }), 'U1: wizard.js compila sin transpilar');
const code = js.replace(/\/\*[\s\S]*?\*\//g, '').replace(/^\s*\/\/.*$/gm, '');
ok(!/\bimport\s|require\(|@digitalisimo\//.test(code), 'U1: sin dependencias que compilar');
ok(!/innerHTML|outerHTML|insertAdjacentHTML|dangerouslySetInnerHTML|document\.write|\beval\(|new Function/.test(code), 'U1: nunca HTML con cadenas');
ok(!/https?:\/\//.test(code), 'U1: no pide nada fuera del sitio');
ok(!/astra|starter templates|zipwp|pexels|unsplash|brainstorm/i.test(js + css), 'U1: sin rastro de servicios ajenos');
ok(/window\.wp\.media\(/.test(code) && /library: \{ type: 'image' \}/.test(code), 'U1: las imágenes salen del selector de medios del sitio, sólo imágenes');
ok((code.match(/fetch\(/g) || []).length === 1, 'U1: una sola puerta al servidor');

/* U2: hoja */
const sel = [];
const walk = (text) => {
  let depth = 0; let start = 0; let prelude = '';
  for (let i = 0; i < text.length; i++) {
    if (text[i] === '{') { if (depth === 0) prelude = text.slice(start, i).trim(); depth++; if (depth === 1) start = i + 1; }
    else if (text[i] === '}') { depth--; if (depth === 0) { const body = text.slice(start, i); if (prelude.startsWith('@media')) walk(body); else sel.push(...prelude.split(',').map((s) => s.trim())); start = i + 1; } }
  }
};
walk(css.replace(/\/\*[\s\S]*?\*\//g, ''));
const loose = sel.filter((s) => !/^(\.dsw-root|\.digitalisimo-site-wizard)/.test(s));
ok(sel.length > 40 && !loose.length, `U2: todo selector acotado a la pantalla (${loose.join(' | ')})`);
ok(/@media \(max-width: 600px\)/.test(css) && /min-height: 44px/.test(css) && /font-size: 16px/.test(css), 'U2: en el teléfono, controles de 44 px y letra de 16 px (sin zoom)');
ok(/var\(--digi-gradient, /.test(css) && /var\(--digi-blue, #245eff\)/.test(css), 'U2: los tokens de digitalisimo-ui con respaldo');

/* U3: el recorrido con un React mínimo */
const store = new Map();
let current = null; let dirty = false; const effects = [];
const element = (type, props, ...children) => ({ type, props: props || {}, children: children.flat(Infinity).filter((c) => c !== null && c !== undefined && c !== false) });
const slot = () => { const s = store.get(current.path) || []; store.set(current.path, s); return [s, current.i++]; };
const wpElement = {
  createElement: element,
  useState(init) { const [s, i] = slot(); if (!(i in s)) s[i] = typeof init === 'function' ? init() : init; return [s[i], (v) => { s[i] = typeof v === 'function' ? v(s[i]) : v; dirty = true; }]; },
  useEffect(fn, deps) { const [s, i] = slot(); const prev = s[i]; if (!prev || !deps || deps.some((d, k) => d !== prev[k])) { s[i] = deps || []; effects.push(fn); } },
  useRef(v) { const [s, i] = slot(); if (!(i in s)) s[i] = { current: v }; return s[i]; },
  createRoot() { return { render(tree) { app = tree; } }; },
};
let app = null; let tree = null;
const resolve = (node, path) => {
  if (Array.isArray(node)) return node.map((n, i) => resolve(n, path + '/' + i));
  if (!node || typeof node !== 'object') return node;
  if (typeof node.type === 'function') {
    const prev = current; const p = path + ':' + node.type.name;
    current = { path: p, i: 0 };
    const out = node.type(Object.assign({}, node.props, { children: node.children }));
    current = prev;
    return resolve(out, p);
  }
  return { type: node.type, props: node.props, children: node.children.map((c, i) => resolve(c, path + '/' + (c && c.props && c.props.key !== undefined ? c.props.key : i))) };
};
const flush = async () => {
  for (let round = 0; round < 50; round++) {
    dirty = false;
    tree = resolve(app, 'root');
    while (effects.length) effects.shift()();
    await new Promise((r) => setTimeout(r, 0));
    if (!dirty && !effects.length) { await new Promise((r) => setTimeout(r, 0)); if (!dirty) return; }
  }
};
const all = (node, out = []) => { if (Array.isArray(node)) node.forEach((n) => all(n, out)); else if (node && typeof node === 'object') { out.push(node); node.children.forEach((c) => all(c, out)); } return out; };
const text = (node) => (Array.isArray(node) ? node.map(text).join('') : node && typeof node === 'object' ? node.children.map(text).join('') : node === null || node === undefined ? '' : String(node));
const find = (type, label) => all(tree).find((n) => n.type === type && (label instanceof RegExp ? label.test(text(n)) : text(n) === label));
const click = async (label, type = 'button') => { const b = find(type, label); ok(!!b, `U3: hay «${label}»`); b.props.onClick({ preventDefault() {} }); await flush(); };
const type = async (id, value) => { const input = all(tree).find((n) => n.props.id === id); ok(!!input, `U3: hay el campo ${id}`); input.props.onChange({ target: { value } }); await flush(); };

// El servidor simulado.
const calls = [];
// Lo que contesta el servidor web en vez de WordPress, por ruta y en orden: 'red', [estado] (una página HTML) o [estado, JSON].
const troubles = {};
const busyNow = [409, { code: 'digitalisimo_site_busy', message: 'Tu sitio ya se está creando: espera un momento, sigue solo.' }];
let profile = { name: '', giro: '', giro_text: '', about: '', offers: [], city: '', region: '', country: 'MX', address: '', postal: '', phone: '', whatsapp: '', email: '', hours: [], social: [], logo: 0, colors: [], fonts: [], images: [], site_type: '', pages: [], tone: 'cercano' };
let cursor = 0;
const steps = ['Escribiendo los textos de tu sitio', 'Armando el encabezado con tu logo y tu menú', 'Creando la página «Inicio»', 'Creando la página «Contacto»'];
let published = 0;
let extra = {};
const build = () => Object.assign({ status: cursor >= steps.length ? (published ? 'published' : 'ready') : 'building', done: cursor >= steps.length, progress: Math.round(100 * cursor / steps.length), next: steps[cursor] || '', notes: [], published, pages: [{ key: 'inicio', title: 'Inicio', id: 10, status: published ? 'publicada' : 'borrador', preview: '/?page_id=10&preview=true', edit: '/wp-admin/post.php?post=10&action=elementor' }, { key: 'contacto', title: 'Contacto', id: 11, status: published ? 'publicada' : 'borrador', preview: '/?page_id=11&preview=true', edit: '/wp-admin/post.php?post=11&action=elementor' }] }, extra);
const state = () => ({
  profile,
  giros: { hogar: { label: 'Plomería y servicios del hogar', type: 'services', pages: ['servicios', 'contacto'], offers: ['Reparación de fugas', 'Instalaciones'], cta: 'Quiero cotizar' }, otro: { label: 'Otro', type: 'info', pages: ['contacto'], offers: [], cta: 'Quiero más información' } },
  pages: { inicio: 'Inicio', tienda: 'Tienda', servicios: 'Servicios', nosotros: 'Conócenos', precios: 'Precios', contacto: 'Contacto' },
  siteTypes: { info: 'Sitio informativo', store: 'Tienda en línea', services: 'Citas y servicios', landing: 'Página de venta' },
  tones: { cercano: 'Cercano y amable', profesional: 'Profesional y serio' },
  fonts: { cercano: ['Poppins', 'Open Sans'], profesional: ['Montserrat', 'Roboto'] },
  palettes: { cercano: ['#1E6FD9', '#0F2D52', '#F2A20C', '#1F2933'], profesional: ['#0F3D5C', '#16222E', '#2A9D8F', '#1F2933'] },
  suggested: { primary: '#4F772D', secondary: '#233318', accent: '#E9C46A', text: '#1F2933' },
  countries: { MX: 'México', CO: 'Colombia' },
  social: { facebook: 'Facebook', instagram: 'Instagram' },
  days: { mon: 'Lunes', tue: 'Martes', wed: 'Miércoles', thu: 'Jueves', fri: 'Viernes', sat: 'Sábado', sun: 'Domingo' },
  images: {}, plan: ['inicio', 'servicios', 'contacto'], estimate: { available: true, calls: 1, usd: 0.0021, text: 'menos de un centavo de dólar' }, build: cursor ? build() : { status: 'none', done: false, pages: [] }, store: false, builder: true, missing: [],
});
const fetch = async (url, init) => {
  const path = url.replace('https://sitio.test/wp-json/digitalisimo-ai/v1/site-wizard/', '');
  const body = init.body ? JSON.parse(init.body) : null;
  calls.push({ path, method: init.method, body, headers: init.headers });
  const trouble = (troubles[path] || []).shift();
  if (trouble === 'red') throw new TypeError('Failed to fetch');
  if (trouble) return { ok: false, status: trouble[0], json: async () => { if (!trouble[1]) throw new SyntaxError('<html>'); return trouble[1]; } };
  let data;
  if ('profile' === path) { profile = Object.assign({}, profile, body.profile); data = state(); }
  else if ('state' === path) data = state();
  else if ('palettes' === path) data = { colors: [], palettes: [] };
  else if ('build' === path) { cursor = 0; data = build(); }
  else if ('step' === path) { cursor++; data = build(); }
  else if ('publish' === path) { published = 1; data = build(); }
  return { ok: true, status: 200, json: async () => data };
};
const media = () => ({ on() {}, open() {}, state() { return { get() { return { toJSON: () => [] }; } }; } });
const document = { getElementById: () => ({}) };
const sandbox = { window: { wp: { element: wpElement, media }, fetch, digitalisimoSiteWizard: { rest: 'https://sitio.test/wp-json/digitalisimo-ai/v1/site-wizard/', restNonce: 'rn', nonce: 'wn', assistant: '/wp-admin/admin.php?page=digitalisimo-assistant', home: '/' } }, document, setTimeout, Promise, JSON, Object, Array, Math, String, Set, encodeURIComponent, Error };
vm.runInNewContext(js, sandbox);
ok(!!app, 'U3: la pantalla se monta con wp.element');
await flush();
ok(/Tu negocio/.test(text(tree)) && /Nombre de tu negocio/.test(text(tree)), 'U3: empieza en «Tu negocio»');
ok('state' === calls[0].path && 'rn' === calls[0].headers['X-WP-Nonce'] && 'wn' === calls[0].headers['X-Digitalisimo-Wizard'], 'U3: lee el estado con los dos nonces');
await click('Empezar');
ok(/Falta el nombre de tu negocio y a qué se dedica\./.test(text(tree)) && 1 === calls.length, 'U3: lo mínimo se pide en llano antes de seguir, sin llamar al servidor');
await type('dsw-name', 'Plomería Hidalgo');
await click('Plomería y servicios del hogar');
ok(!!find('button', 'Reparación de fugas'), 'U3: las sugerencias de lo que ofrece salen del giro');
await click('Reparación de fugas');
await click('Empezar');
const saved = calls.find((c) => 'profile' === c.path);
ok(saved && 'POST' === saved.method && 'Plomería Hidalgo' === saved.body.profile.name && 'hogar' === saved.body.profile.giro && saved.body.profile.offers.includes('Reparación de fugas') && 'wn' === saved.headers['X-Digitalisimo-Wizard'], 'U3: «Siguiente» guarda el perfil');
ok(/Contacto/.test(text(find('h1', /./))) && /WhatsApp/.test(text(tree)), 'U3: sigue en «Contacto»');
await type('dsw-whatsapp', '871 765 4321');
await click('Lunes a viernes, 9 a 6, y sábado, 9 a 2');
await click('Siguiente');
const hours = calls.filter((c) => 'profile' === c.path).pop().body.profile.hours;
ok('open' === hours.mon.state && '18:00' === hours.fri.to && '14:00' === hours.sat.to && 'closed' === hours.sun.state, 'U3: el horario elegido con un clic va en el formato de SEO');
ok(/Elegir o subir el logo/.test(text(tree)) && /Va siempre en el encabezado/.test(text(tree)), 'U3: el logo, que siempre va en el encabezado');
ok(!/Sugerida \(/.test(text(tree)) && /Sugerida para tu giro/.test(text(tree)), 'U3: la sugerida es la del giro (la que usa el servidor), no las viejas por tono');
await click(/Sugerida para tu giro/);
await click('Siguiente');
ok('#4F772D' === calls.filter((c) => 'profile' === c.path).pop().body.profile.colors.primary, 'U3: la paleta elegida se guarda');
ok(/Subir o elegir fotos/.test(text(tree)), 'U3: las fotos');
await click('Siguiente');
ok(/Citas y servicios/.test(text(tree)) && /Marcamos las que más sirven para tu giro/.test(text(tree)), 'U3: el tipo de sitio y las páginas sugeridas');
await click('Siguiente');
ok(/Cuesta menos de un centavo de dólar \(una consulta a la IA de DIGITALÍSIMO\)\. Si la respuesta llega cortada se hace otra, sólo por lo que falte\./.test(text(tree)), 'U3: el costo se dice antes de crear');
ok(!!find('button', 'Crear mi sitio con IA') && !!find('button', 'Crear mi sitio sin IA') && /Gratis/.test(text(tree)), 'U3: con IA o gratis, a elegir');
ok(!calls.some((c) => 'build' === c.path), 'U3: nada se construye sin el clic');
await click('Crear mi sitio con IA');
const b = calls.find((c) => 'build' === c.path);
ok(b && true === b.body.ai, 'U3: crear con IA');
ok(calls.filter((c) => 'step' === c.path).length === steps.length, 'U3: sigue paso a paso hasta terminar');
ok(/Tu sitio está listo en borrador/.test(text(tree)) && !!find('a', 'Ver') && !!find('a', 'Editar'), 'U3: la lista para ver y editar cada página');
ok('_blank' === find('a', 'Ver').props.target, 'U3: «Ver» abre la vista previa aparte');
await click('Publicar todo');
ok(!calls.some((c) => 'publish' === c.path) && /Desde ese momento cualquiera lo puede ver/.test(text(tree)), 'U3: publicar pide confirmar');
await click('Sí, publicar');
ok(calls.some((c) => 'publish' === c.path) && /Tu sitio está publicado\./.test(text(tree)) && !!find('a', 'Ver mi sitio'), 'U3: publicado con un clic');
ok(/page=digitalisimo-assistant&new=1&prompt=/.test(find('a', 'Corregir con el Asistente').props.href), 'U3: «Corregir con el Asistente» abre una conversación nueva con el pedido escrito');

/* U4: el costo de ampliar y la espera cortada por el servidor web (revisión del 2026-12-26) */
const waits = [];
const mount = async (build) => {
  store.clear(); effects.length = 0; calls.length = 0; waits.length = 0; published = 0; app = null; cursor = steps.length;
  extra = build || {};
  sandbox.window.setTimeout = (fn, ms) => { waits.push(ms); setTimeout(fn, 0); };
  vm.runInNewContext(js, sandbox);
  await flush();
};
const settle = async () => { for (let i = 0; i < 40; i++) { await flush(); await new Promise((r) => setTimeout(r, 1)); } };
await mount({ expand: { level: 'detallado', label: 'Detallado', available: true, known: true, text: 'menos de un centavo de dólar', max_text: 'unos 0.01 US$' } });
ok(!!find('button', 'Ampliar con textos de IA (menos de un centavo de dólar; como mucho unos 0.01 US$)'), 'U4: ampliar con IA dice lo más que puede costar, como «Crear»');
await mount({ expand: { level: 'detallado', label: 'Detallado', available: true, known: false, text: 'x', max_text: '' } });
ok(!!find('button', 'Ampliar con textos de IA (costo por confirmar)'), 'U4: y si no se sabe, lo dice');

const resumeWith = async (list) => { await mount(); store.clear(); effects.length = 0; calls.length = 0; waits.length = 0; cursor = 1; troubles.step = list; vm.runInNewContext(js, sandbox); await settle(); };
await resumeWith([[504], busyNow, 'red', busyNow]);
ok(/Tu sitio está listo en borrador/.test(text(tree)) && !calls.some((c) => 'build' === c.path), 'U4: si el servidor web corta la espera (504, sin red, ocupado), la pantalla sigue preguntando y termina sola, sin crear otra vez');
ok(waits.length === 4 && waits.every((ms) => ms >= 5000), 'U4: sin insistir más de una vez cada cinco segundos');

await resumeWith([[403, { code: 'digitalisimo_wizard_nonce', message: 'Tu sesión caducó.' }]]);
ok(/Tu sesión caducó\. Sigue donde se quedó/.test(text(tree)) && 1 === calls.filter((c) => 'step' === c.path).length, 'U4: un error de verdad sí se dice');
await click('Seguir donde se quedó'); await settle();
ok(/Tu sitio está listo en borrador/.test(text(tree)) && !calls.some((c) => 'build' === c.path), 'U4: y «Seguir» continúa la misma creación');

await mount();
await click('Cambiar mis datos y volver a crear');
for (let i = 0; i < 5; i++) await click(i ? 'Siguiente' : 'Empezar');
cursor = 1; troubles.build = [busyNow]; calls.length = 0;
await click('Crear mi sitio con IA'); await settle();
ok(/Tu sitio está listo en borrador/.test(text(tree)) && 1 === calls.filter((c) => 'build' === c.path).length, 'U4: «Crear» con otra creación en curso: se sigue esa, no se pide otra');

/* S2: otra pestaña cambia los datos con la creación en curso */
const locked = [409, { code: 'digitalisimo_site_busy', message: 'Estos cambios no se guardaron. Podrás hacerlos cuando termine.' }];
await mount();
await click('Cambiar mis datos y volver a crear');
troubles.profile = [locked];
await click('Empezar'); await settle();
ok(/Estos cambios no se guardaron/.test(text(tree)) && !!find('button', 'Empezar'), 'S2: «Siguiente» con una creación en curso dice que no se guardó y no avanza');
for (let i = 0; i < 5; i++) await click(i ? 'Siguiente' : 'Empezar');
cursor = 1; troubles.profile = [locked]; calls.length = 0;
await click('Crear mi sitio con IA'); await settle();
ok(!calls.some((c) => 'build' === c.path) && /Tu sitio está listo en borrador/.test(text(tree)) && /Estos cambios no se guardaron/.test(text(tree)), 'S2: «Crear» sigue la creación en curso y dice que esos cambios no entraron');

console.log(`«Crear mi sitio» en el navegador: ${checks} comprobaciones correctas.`);
