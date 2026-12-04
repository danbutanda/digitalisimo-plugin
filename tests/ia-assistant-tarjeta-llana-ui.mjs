// IA Tools · la tarjeta del Asistente en español llano, en la pantalla (queja del dueño del 2026-12-03: «la gente no
// necesita estas respuestas, no saben ni qué onda; puro idioma nivel primaria»; «Ver detalles» mostraba «Partes › #1 ›
// Tag: h1», «Css: font-family…» y «Mode: patch», y el aviso amarillo decía «Esto lo propuse después de leer textos de
// tu sitio: mira «Ver detalles» antes de decir que sí.»). Sin navegador: assistant.js corre con un wp.element mínimo
// que pinta el árbol y entrega la tarjeta por window.digitalisimoAssistantExpose.
//   U1  «Ver detalles» es una lista: «Títulos principales: letra Lato, delgada»…, la cuenta de lo demás sin etiqueta
//       («y 3 cambios más de diseño») y la muestrita de un color sólo si es #rrggbb;
//   U2  el aviso amarillo es llano («Revisa abajo qué voy a cambiar antes de decir que sí.») y la lista se abre sola;
//   U3  nada de lo visible de la tarjeta del caso dice update, patch, Tag, Css, Mode, «#1», «Partes ›», font-family ni
//       «(número)», y ya no hay lista de definiciones con claves.
//   U4  (revisión del 2026-12-03) «Revisa abajo» y la frase por defecto sólo mandan a ver lo que de verdad está; las
//       filas se pintan escapadas.
// U1–U3 fallan con el código de 798fec0f; U4, con el de 33b5899a. Uso: node tests/ia-assistant-tarjeta-llana-ui.mjs
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const root = new URL('../digitalisimo-ia-tools/', import.meta.url);
const ui = readFileSync(new URL('assets/assistant/assistant.js', root), 'utf8');
const css = readFileSync(new URL('assets/assistant/assistant.css', root), 'utf8');
let checks = 0;
const ok = (value, message) => { assert.ok(value, message); checks++; };

let parts = null;
const element = {
  createElement: (type, props, ...children) => ({ type, props: props || {}, children: children.flat() }),
  Fragment: 'Fragment',
  useState: (init) => [typeof init === 'function' ? init() : init, () => {}], useEffect: () => {}, useRef: () => ({ current: null }), useMemo: (f) => f(), useCallback: (f) => f,
  createRoot: () => ({ render: () => {} }),
  render: () => {},
};
const config = { site: { name: 'Tienda', home: 'https://tienda.test/' }, pageUrl: 'https://tienda.test/wp-admin/admin.php?page=digitalisimo-assistant', providers: [], suggestions: [] };
const window = {
  wp: { element }, digitalisimoAssistantConfig: config, digitalisimoAssistantAdapters: { create: () => ({}) },
  digitalisimoAssistantExpose: (p) => { parts = p; },
  location: { href: config.pageUrl, host: 'tienda.test' }, URL,
  localStorage: { getItem: () => null, setItem: () => {} },
  matchMedia: () => ({ matches: false, addEventListener() {}, removeEventListener() {} }),
};
vm.runInNewContext(ui, { window, document: { getElementById: () => ({}) }, console });
ok(parts && typeof parts.ConfirmCard === 'function', 'assistant.js entrega la tarjeta a la prueba');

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

// La tarjeta del caso, como la manda el servidor (tests/ia-assistant-tarjeta-llana.php, T1).
const action = {
  id: 'act1', kind: 'write', state: 'pending', after_read: true, ack: false, undo: false, final: '', warnings: [],
  text: 'Voy a cambiar los estilos generales de tu sitio: se nota en todas las páginas que los usan.',
  details: [['Títulos principales', 'letra Lato, delgada'], ['Subtítulos', 'letra Lato, delgada'], ['Títulos pequeños', 'letra Lato, normal'], ['Botones', 'color de letra blanco, fondo verde', '#ffffff'], ['Enlaces', 'color de letra azul', 'url(x)'], ['', 'y 3 cambios más de diseño']],
};
const card = paint(element.createElement(parts.ConfirmCard, { action, busy: false, onDecide: () => {} }));

// U1 · La lista.
const box = all(card, (n) => n.type === 'details' && cls(n, 'dga-details'))[0];
ok(box && text(all(box, (n) => n.type === 'summary')[0]) === 'Ver detalles', 'U1: sigue plegado en «Ver detalles»');
const items = all(box, (n) => n.type === 'li');
ok(items.length === 6 && all(box, (n) => n.type === 'ul' && cls(n, 'dga-detail-list')).length === 1, `U1: una lista con una fila por cambio (${items.length})`);
ok(text(items[0]) === 'Títulos principales: letra Lato, delgada' && text(items[2]) === 'Títulos pequeños: letra Lato, normal', `U1: cada fila se lee «Etiqueta: valor»: ${text(items[0])}`);
ok(all(items[0], (n) => n.type === 'strong').length === 1, 'U1: la etiqueta va en negritas');
ok(text(items[5]) === 'y 3 cambios más de diseño' && cls(items[5], 'dga-detail-more') && !all(items[5], (n) => n.type === 'strong').length, 'U1: lo que no se dice en llano, en una sola línea sin etiqueta');
const swatches = all(box, (n) => cls(n, 'dga-swatch'));
ok(swatches.length === 1 && swatches[0].props.style.background === '#ffffff' && swatches[0].props['aria-hidden'] === 'true', 'U1: la muestrita del color, sólo si es #rrggbb (nunca otro valor en el estilo)');
ok(!all(card, (n) => ['dl', 'dt', 'dd'].includes(n.type)).length, 'U1: ya no es una lista de claves y valores');
ok(/\.dga-detail-list \{[^}]*list-style: none/.test(css) && /\.dga-swatch \{[^}]*border-radius/.test(css) && !/\.dga-details dl/.test(css), 'U1: la hoja pinta la lista y la muestrita (y ya no la de claves)');

// U2 · El aviso amarillo.
const warn = all(card, (n) => cls(n, 'dga-after-read'))[0];
ok(warn && text(warn) === 'Revisa abajo qué voy a cambiar antes de decir que sí.', `U2: el aviso amarillo, llano: ${warn && text(warn)}`);
ok(box.props.open === true, 'U2: tras leer textos del sitio la lista se abre sola');
ok(!ui.includes('Esto lo propuse después de leer textos de tu sitio'), 'U2: ya no dice «Esto lo propuse después de leer textos de tu sitio…»');
const bare = paint(element.createElement(parts.ConfirmCard, { action: { ...action, details: [] }, busy: false, onDecide: () => {} }));
ok(text(all(bare, (n) => cls(n, 'dga-after-read'))[0]) === 'Revisa bien qué voy a cambiar antes de decir que sí.' && !all(bare, (n) => n.type === 'details').length, 'U2: sin lista, el aviso no manda «abajo»');

// U3 · Palabras prohibidas en lo visible.
const seen = text(card);
for (const word of [/\bupdate\b/i, /\bpatch\b/i, /\bTag\b/, /\bCss\b/i, /\bMode\b/i, /#1\b/, /Partes ›/, /font-family/, /\(número\)/, /\bh[1-6]\b/i]) ok(!word.test(seen), `U3: la tarjeta no dice ${word}: ${seen}`);
const buttons = all(card, (n) => n.type === 'button').map((b) => [b.props['data-decision'], text(b)]);
ok(JSON.stringify(buttons) === JSON.stringify([['approve', 'Sí, hazlo'], ['deny', 'No']]), `U3: siguen «Sí, hazlo» y «No»: ${JSON.stringify(buttons)}`);

// U4 · Nada manda a ver lo que no está (revisión del 2026-12-03): «Revisa abajo» sólo si abajo hay algo con nombre, y
// la frase por defecto sólo manda a «Ver detalles» si ahí hay algo que ver.
const counted = paint(element.createElement(parts.ConfirmCard, { action: { ...action, details: [['', '3 cambios de diseño']] }, busy: false, onDecide: () => {} }));
ok(text(all(counted, (n) => cls(n, 'dga-after-read'))[0]) === 'Revisa bien qué voy a cambiar antes de decir que sí.', 'U4: con sólo una cuenta abajo, el aviso no dice «Revisa abajo»');
const noText = paint(element.createElement(parts.ConfirmCard, { action: { ...action, text: '', details: [['', 'Un dato']] }, busy: false, onDecide: () => {} }));
ok(!text(noText).includes('Lo que lleva está en «Ver detalles»') && text(noText).includes('Voy a hacer un cambio en tu sitio.'), `U4: sin frase y sin nada con nombre, la frase por defecto no manda a «Ver detalles»: ${text(noText)}`);
const withRows = paint(element.createElement(parts.ConfirmCard, { action: { ...action, text: '', details: [['Nombre', '«Lista»']] }, busy: false, onDecide: () => {} }));
ok(text(withRows).includes('Lo que lleva está en «Ver detalles»'), 'U4: y sí manda cuando ahí hay algo que ver');
const tricky = paint(element.createElement(parts.ConfirmCard, { action: { ...action, details: [['<img src=x onerror=alert(1)>', '<b>hola</b>', 'red']] }, busy: false, onDecide: () => {} }));
ok(!all(tricky, (n) => n.type === 'img' || n.type === 'b').length && text(tricky).includes('<b>hola</b>') && !all(tricky, (n) => cls(n, 'dga-swatch')).length, 'U4: lo que llega en las filas se pinta como texto (escapado), nunca como HTML');

console.log(`Tarjeta del Asistente en la pantalla: ${checks} comprobaciones correctas.`);
