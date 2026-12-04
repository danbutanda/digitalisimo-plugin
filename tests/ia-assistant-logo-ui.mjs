// IA Tools · el Asistente con el logo de DIGITALÍSIMO y la bienvenida según el sitio (pedidos del dueño del 2026-12-03:
// «metele el logo de DIGITALÍSIMO al asistente IA» y «en sitios web ya creados no hay que poner al inicio la opción
// Crear sitio de cero; las opciones deben ser dinámicas»). Sin navegador: assistant.js corre con un wp.element mínimo
// que pinta el árbol y entrega sus piezas por window.digitalisimoAssistantExpose.
//   L1  el isotipo (la «D» con circuitos) va en IA Tools (cada plugin es autónomo): WebP pequeños de 64 y 160 px (el 2×
//       de la bienvenida y de los avatares), con transparencia; la configuración trae sus direcciones;
//   L2  la bienvenida lleva el isotipo grande (alt «DIGITALÍSIMO») sobre fondo limpio: sin la estrella ni el cuadro con
//       degradado;
//   L3  cada respuesta y el «Pensando…» llevan el isotipo como avatar, ya no el texto «IA»; decorativo (alt vacío: el
//       rótulo «Asistente» ya dice quién habla y un lector de pantalla no repite «DIGITALÍSIMO» en cada mensaje);
//   L4  la cabecera lleva el isotipo (decorativo, alt vacío: el título dice «Asistente IA») en lugar de la insignia «D»
//       de texto; los demás íconos siguen igual;
//   L5  las sugerencias de la bienvenida son las que manda el servidor (config.suggestions): botón que llena el cuadro
//       con su pedido o enlace del propio sitio; como mucho 4; sin las fijas de antes ni «Crear mi sitio desde cero»
//       si el servidor no la manda.
// Falla con el código de main d8ada7a9. Uso: node tests/ia-assistant-logo-ui.mjs
import assert from 'node:assert/strict';
import { existsSync, readFileSync, statSync } from 'node:fs';
import vm from 'node:vm';

const root = new URL('../digitalisimo-ia-tools/', import.meta.url);
const ui = readFileSync(new URL('assets/assistant/assistant.js', root), 'utf8');
const css = readFileSync(new URL('assets/assistant/assistant.css', root), 'utf8');
const php = readFileSync(new URL('includes/class-digitalisimo-ai-assistant.php', root), 'utf8');
let checks = 0;
const ok = (value, message) => { assert.ok(value, message); checks++; };

// L1 · Los archivos del isotipo.
const webp = (name) => {
  const url = new URL(`assets/assistant/${name}`, root);
  if (!existsSync(url)) return null;
  const b = readFileSync(url);
  if (b.toString('latin1', 0, 4) !== 'RIFF' || b.toString('latin1', 8, 12) !== 'WEBP') return { bytes: b.length, webp: false };
  const kind = b.toString('latin1', 12, 16);
  let w = 0; let hgt = 0; let alpha = false;
  if (kind === 'VP8X') { alpha = !!(b[20] & 0x10); w = 1 + b.readUIntLE(24, 3); hgt = 1 + b.readUIntLE(27, 3); }
  else if (kind === 'VP8L') { const bits = b.readUInt32LE(21); w = 1 + (bits & 0x3fff); hgt = 1 + ((bits >> 14) & 0x3fff); alpha = !!((bits >> 28) & 1); }
  else if (kind === 'VP8 ') { w = b.readUInt16LE(26) & 0x3fff; hgt = b.readUInt16LE(28) & 0x3fff; }
  return { bytes: statSync(url).size, webp: true, w, h: hgt, alpha };
};
for (const [name, size] of [['isotipo-64.webp', 64], ['isotipo-160.webp', 160]]) {
  const info = webp(name);
  ok(info && info.webp, `L1: ${name} existe y es WebP`);
  ok(info.w === size && info.h === size, `L1: ${name} mide ${size}×${size} (${info.w}×${info.h})`);
  ok(info.alpha, `L1: ${name} conserva la transparencia`);
  ok(info.bytes < 12000, `L1: ${name} pesa poco (${info.bytes} bytes)`);
}
ok(/'brand'\s*=>\s*array\(\s*'name'\s*=>\s*'DIGITALÍSIMO',\s*'icon'\s*=>\s*DIGITALISIMO_CHATBOT_URL \. 'assets\/assistant\/isotipo-64\.webp',\s*'iconLarge'\s*=>\s*DIGITALISIMO_CHATBOT_URL \. 'assets\/assistant\/isotipo-160\.webp'/.test(php), 'L1: la configuración trae el isotipo de IA Tools (64 y 160 px)');
ok(!/digitalisimo-elements/.test(php.slice(php.indexOf("'brand'"), php.indexOf("'brand'") + 300)), 'L1: no depende de los archivos de Elements');

// Un wp.element que pinta el árbol: los componentes se llaman con sus props.
let parts = null;
const element = {
  createElement: (type, props, ...children) => ({ type, props: props || {}, children: children.flat() }),
  Fragment: 'Fragment',
  useState: (init) => [typeof init === 'function' ? init() : init, () => {}], useEffect: () => {}, useRef: () => ({ current: null }), useMemo: (f) => f(), useCallback: (f) => f,
  createRoot: () => ({ render: () => {} }),
  render: () => {},
};
const config = {
  site: { name: 'Tienda', home: 'https://tienda.test/' },
  pageUrl: 'https://tienda.test/wp-admin/admin.php?page=digitalisimo-assistant',
  providers: [],
  brand: { name: 'DIGITALÍSIMO', icon: 'https://tienda.test/wp-content/plugins/ia/assets/assistant/isotipo-64.webp', iconLarge: 'https://tienda.test/wp-content/plugins/ia/assets/assistant/isotipo-160.webp' },
  suggestions: [
    { id: 'sales', label: 'Ver mis ventas y pedidos', prompt: '¿Cómo van mis ventas y pedidos de esta semana?' },
    { id: 'expand', label: 'Ampliar mi sitio web', url: 'https://tienda.test/wp-admin/admin.php?page=digitalisimo-site-wizard' },
    { id: 'evil', label: 'Otro sitio', url: 'https://malo.test/' },
    { id: 'empty', label: '' },
    { id: 'a', label: 'Uno', prompt: 'uno' }, { id: 'b', label: 'Dos', prompt: 'dos' }, { id: 'c', label: 'Tres', prompt: 'tres' },
  ],
};
const window = {
  wp: { element },
  digitalisimoAssistantConfig: config,
  digitalisimoAssistantAdapters: { create: () => ({}) },
  digitalisimoAssistantExpose: (p) => { parts = p; },
  location: { href: config.pageUrl, host: 'tienda.test' },
  URL,
  localStorage: { getItem: () => null, setItem: () => {} },
  matchMedia: () => ({ matches: false, addEventListener() {}, removeEventListener() {} }),
};
vm.runInNewContext(ui, { window, document: { getElementById: () => ({}) }, console });
ok(parts && typeof parts.Welcome === 'function' && typeof parts.Thread === 'function' && typeof parts.welcomeSuggestions === 'function', 'assistant.js entrega la bienvenida, el hilo y las sugerencias a la prueba');

const paint = (node) => {
  if (Array.isArray(node)) return node.map(paint);
  if (!node || typeof node !== 'object') return node;
  if (typeof node.type === 'function') return paint(node.type({ ...node.props, children: node.children }));
  return { type: node.type, props: node.props, children: paint(node.children || []) };
};
const all = (tree, test, out = []) => {
  if (Array.isArray(tree)) { tree.forEach((t) => all(t, test, out)); return out; }
  if (!tree || typeof tree !== 'object') return out;
  if (test(tree)) out.push(tree);
  all(tree.children, test, out);
  return out;
};
const text = (tree) => (Array.isArray(tree) ? tree.map(text).join('') : (tree && typeof tree === 'object' ? text(tree.children) : (tree == null || tree === false ? '' : String(tree))));
const cls = (n, c) => typeof n.props.className === 'string' && n.props.className.split(' ').includes(c);

// L2 · La bienvenida.
let filled = null;
const welcome = paint(element.createElement(parts.Welcome, { onSuggestion: (t) => { filled = t; } }));
const icon = all(welcome, (n) => cls(n, 'dga-welcome-icon'))[0];
ok(icon, 'L2: la bienvenida tiene su ícono grande');
const big = all(icon, (n) => n.type === 'img')[0];
ok(big && big.props.alt === 'DIGITALÍSIMO' && big.props.src === config.brand.iconLarge, 'L2: el ícono grande es el isotipo con alt «DIGITALÍSIMO»');
ok(!all(icon, (n) => n.type === 'svg').length, 'L2: sin la estrella');
ok(/¿En qué te ayudo hoy\?/.test(text(welcome)), 'L2: sigue «¿En qué te ayudo hoy?»');
const rules = css.replace(/\/\*[\s\S]*?\*\//g, '');
ok(!/\.dga-welcome-icon\s*\{[^}]*background:\s*var\(--ds-(assistant-mark|color-accent-subtle)\)/.test(rules) && !/\.dga-welcome-icon[^{]*\{[^}]*--ds-assistant-mark/.test(rules) && !/,\s*\.dga-root \.dga-welcome-icon \{/.test(rules), 'L2: el ícono de la bienvenida ya no lleva el cuadro con degradado');
ok(/\.dga-welcome-icon \{[^}]*background: var\(--ds-surface-raised\)/.test(rules), 'L2: el isotipo va sobre fondo limpio (blanco en el modo claro)');

// L3 · Avatares del hilo.
const thread = paint(element.createElement(parts.Thread, { messages: [{ id: 'm1', role: 'me', text: 'hola' }, { id: 'm2', role: 'assistant', text: 'Claro.' }], pending: [], busy: true, status: 'Pensando…' }));
const avatars = all(thread, (n) => cls(n, 'dga-avatar'));
ok(avatars.length === 2, `L3: un avatar en la respuesta y otro en «Pensando…» (${avatars.length})`);
ok(avatars.every((a) => { const img = all(a, (n) => n.type === 'img')[0]; return img && img.props.alt === '' && img.props.src === config.brand.icon; }), 'L3: cada avatar es el isotipo, decorativo (alt vacío)');
ok(avatars.every((a) => text(a) === ''), 'L3: ya no dice «IA»');
ok(!/'dga-avatar', 'aria-hidden': 'true' \}, 'IA'/.test(ui), 'L3: no queda ningún avatar de texto «IA»');

// L4 · La cabecera.
ok(/h\( 'h1', \{ className: 'dga-title' \}, h\( Isotipo, \{ className: 'dga-title-mark', alt: '' \} \)/.test(ui), 'L4: la cabecera lleva el isotipo junto al título, decorativo (alt vacío)');
ok(!/\.dga-title::before \{[^}]*content: "D"/.test(rules), 'L4: sin la insignia «D» de texto');
for (const name of ['sidebar', 'pen', 'search', 'palette', 'tools', 'send', 'trash', 'check', 'close', 'alert', 'sparkle', 'clip', 'file', 'upload']) ok(new RegExp(`\\b${name}: '`).test(ui), `L4: el ícono «${name}» sigue igual`);

// L5 · Las sugerencias del servidor.
const sugg = all(welcome, (n) => cls(n, 'dga-suggestion'));
ok(sugg.length === 4, `L5: como mucho 4, sólo las válidas (${sugg.length})`);
ok(sugg[0].type === 'button' && text(sugg[0]) === 'Ver mis ventas y pedidos', 'L5: un pedido es un botón con su texto');
sugg[0].props.onClick();
ok(filled === '¿Cómo van mis ventas y pedidos de esta semana?', 'L5: el botón llena el cuadro con su pedido (no lo envía)');
ok(sugg[1].type === 'a' && sugg[1].props.href === config.suggestions[1].url && text(sugg[1]) === 'Ampliar mi sitio web', 'L5: un enlace del propio sitio es un enlace');
ok(!sugg.some((s) => /Otro sitio/.test(text(s))), 'L5: un enlace a otro sitio no se muestra');
ok(!/const SUGGESTIONS = \[/.test(ui) && !/'Crear mi sitio desde cero'/.test(ui) && !/config\.siteWizard \?/.test(ui), 'L5: sin las sugerencias fijas de antes ni «Crear mi sitio desde cero» fijo');
ok(parts.welcomeSuggestions(undefined).length === 0 && parts.welcomeSuggestions([{ id: 'x', label: 'X', prompt: 'x' }, { id: 'x', label: 'X', prompt: 'x' }]).length === 1, 'L5: sin lista no inventa ninguna y no repite');

console.log(`Asistente IA con el logo de DIGITALÍSIMO: ${checks} comprobaciones correctas.`);
