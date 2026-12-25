// IA Tools · la pantalla del Asistente cuando la petición se corta y NO hay ninguna acción a medias (docs/ASSISTANT.md,
// «Una acción que se corta»). Corre el assistant.js que se sirve, entero, con un React mínimo y los adaptadores simulados:
//   1. el servidor cayó antes de guardar el mensaje (503 antes de PHP): el aviso se queda, el hilo también, y el texto y los
//      archivos vuelven al cuadro;
//   2. el proceso murió mientras pensaba la IA: se ve lo guardado (con el mensaje de la persona) y el aviso; el cuadro, vacío;
//   3. lo mismo con el primer mensaje de una conversación nueva, haya quedado creada o no;
//   4. el mismo texto dos veces seguidas («sí») no se confunde con el anterior;
//   5. al confirmar una tarjeta: se relee, con el aviso, sin tocar el cuadro;
//   6. si releer falla, se vuelve a intentar; y la espera cubre lo que puede durar una petición (más de 660 s).
// Uso: node tests/ia-assistant-corte-ui.mjs
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const source = readFileSync(new URL('../digitalisimo-ia-tools/assets/assistant/assistant.js', import.meta.url), 'utf8');
let checks = 0;
const ok = (value, message) => { assert.ok(value, message); checks++; };
const cut = () => Object.assign(new Error('Se cortó la conexión con tu sitio.'), { cut: true, status: 503 });

/** Un React mínimo: estados, efectos y referencias por componente (por su lugar en el árbol), y el árbol ya resuelto. */
function react() {
  const Fragment = Symbol('fragment');
  const cells = new Map();
  let app = null; let tree = null; let dirty = false; let effects = []; let at = null;
  const hook = (init) => { const list = cells.get(at.path); const i = at.i++; if (!(i in list)) list[i] = init(); return [list, i]; };
  const same = (a, b) => a && b && a.length === b.length && a.every((v, i) => Object.is(v, b[i]));
  const paint = () => { dirty = false; effects = []; tree = resolve(app, '0'); effects.splice(0).forEach((run) => run()); };
  const later = () => { if (!dirty) { dirty = true; queueMicrotask(() => { if (dirty) paint(); }); } };
  const el = {
    Fragment,
    createElement: (type, props, ...children) => ({ type, props: { ...(props || {}), children: children.length ? children : (props || {}).children } }),
    useState(first) { const [list, i] = hook(() => ({ v: typeof first === 'function' ? first() : first })); const cell = list[i]; cell.set ||= (next) => { const v = typeof next === 'function' ? next(cell.v) : next; if (!Object.is(v, cell.v)) { cell.v = v; later(); } }; return [cell.v, cell.set]; },
    useRef(first) { const [list, i] = hook(() => ({ current: first })); return list[i]; },
    useMemo(make, deps) { const [list, i] = hook(() => ({})); if (!same(list[i].deps, deps)) list[i] = { v: make(), deps }; return list[i].v; },
    useCallback(fn, deps) { return el.useMemo(() => fn, deps); },
    useEffect(run, deps) { const [list, i] = hook(() => ({})); if (!deps || !same(list[i].deps, deps)) { const old = list[i].off; list[i] = { deps }; const cell = list[i]; effects.push(() => { if (typeof old === 'function') old(); cell.off = run(); }); } },
    createRoot: () => ({ render: (node) => { app = node; paint(); } }),
  };
  function resolve(node, path) {
    if (Array.isArray(node)) return node.flat(Infinity).map((n, i) => resolve(n, `${path}.${n?.props?.key ?? i}`));
    if (node === null || node === undefined || typeof node !== 'object') return node === null || node === undefined || typeof node === 'boolean' ? '' : String(node);
    if (typeof node.type === 'function') {
      const here = `${path}/${node.type.name}`; if (!cells.has(here)) cells.set(here, []);
      const back = at; at = { path: here, i: 0 }; const out = node.type(node.props); at = back; return resolve(out, here);
    }
    const { children, ...props } = node.props;
    return { type: node.type, props, children: [].concat(resolve([].concat(children ?? []), path)) };
  }
  return { el, tree: () => tree };
}
const find = (node, test, out = []) => { if (Array.isArray(node)) node.forEach((n) => find(n, test, out)); else if (node && typeof node === 'object') { if (test(node)) out.push(node); find(node.children, test, out); } return out; };
const text = (node) => (Array.isArray(node) ? node.map(text).join(' ') : node && typeof node === 'object' ? text(node.children) : String(node ?? ''));

/** Abre la pantalla. Los temporizadores corren solos, sin esperar, y se apunta cuánto habrían esperado. */
async function open({ server, conversation = 7, config = {} }) {
  const R = react(); const waits = []; const url = 'https://sitio.test/wp-admin/admin.php';
  const window = {
    digitalisimoAssistantConfig: { providers: [{ id: 'x', aiName: 'IA' }], limits: { message: 4000 }, initial: conversation ? { conversation } : { newConversation: true }, ...config },
    digitalisimoAssistantAdapters: { create: () => server }, location: { href: url }, history: { replaceState() {} }, URL,
    localStorage: { getItem: () => null, setItem() {} }, matchMedia: () => ({ matches: true, addEventListener() {}, removeEventListener() {} }),
    setTimeout: (fn, ms) => { waits.push(ms || 0); return setImmediate(fn); }, clearTimeout() {}, addEventListener() {}, removeEventListener() {},
  };
  window.wp = { element: R.el };
  vm.runInNewContext(source, { window, document: { getElementById: () => ({}), addEventListener() {}, removeEventListener() {} }, Date, Promise, console, setTimeout, queueMicrotask, URL });
  const settle = async (n = 400) => { for (let i = 0; i < n; i++) await new Promise((r) => setImmediate(r)); };
  await settle(20);
  const box = () => find(R.tree(), (n) => n.type === 'textarea')[0];
  return {
    waits, settle, box,
    seen: () => text(find(R.tree(), (n) => String(n.props.className || '').includes('dga-column'))[0]).replace(/\s+/g, ' '),
    async write(value) { box().props.onChange({ target: { value } }); await settle(5); find(R.tree(), (n) => n.type === 'form')[0].props.onSubmit({ preventDefault() {} }); await settle(); },
    async press(label) { find(R.tree(), (n) => n.type === 'button' && text(n).includes(label))[0].props.onClick({ preventDefault() {} }); await settle(); },
  };
}
/** Un servidor simulado: `send` y `check` los pone cada caso. */
function server(over = {}) {
  const s = {
    saved: { 7: [{ id: 'm1', role: 'me', text: 'hola', time: 1 }, { id: 'm2', role: 'assistant', text: '¿Qué hago?', time: 2 }] }, pending: [], checks: 0,
    history: { list: async () => Object.keys(s.saved).map((id) => ({ id: Number(id), title: 'T', time: 1 })), get: async (id) => ({ id, title: 'T', messages: s.saved[id].slice(), pending: s.pending.slice() }), remove: async () => ({}), clear: async () => ({}) },
    model: { send: async () => { throw cut(); }, confirm: async () => { throw cut(); }, check: async (p, on) => { s.checks++; on({ type: 'check', state: 'none', text: '' }); } },
    tools: { list: async () => ({}) }, media: null,
  };
  over(s);
  return s;
}
const LONG = 'Un texto largo, escrito con cuidado';

{ // 1
  const s = server(() => {});
  const p = await open({ server: s });
  await p.write(LONG);
  ok(p.box().props.value === LONG, `1: el servidor no guardó el mensaje: el texto vuelve al cuadro: «${p.box().props.value}»`);
  ok(/Se cortó la conexión/.test(p.seen()) && /no alcanzó a llegar/.test(p.seen()) && /¿Qué hago\?/.test(p.seen()), `1: el aviso y el hilo se quedan: ${p.seen()}`);
  ok(!p.box().props.disabled, '1: y se puede volver a enviar');
}
{ // 2
  const s = server((x) => { x.model.send = async (m, on) => { on({ type: 'conversation', id: 7, title: 'T' }); x.saved[7].push({ id: 'm3', role: 'me', text: m.message, time: 3 }); throw cut(); }; });
  const p = await open({ server: s });
  await p.write(LONG);
  ok(p.seen().split(LONG).length === 2 && /Se cortó la conexión/.test(p.seen()) && /sí llegó/.test(p.seen()), `2: murió mientras pensaba la IA: el mensaje se ve una vez, con el aviso: ${p.seen()}`);
  ok(p.box().props.value === '', '2: y no se repite en el cuadro');
}
{ // 3
  const s = server((x) => { x.saved = { 3: [{ id: 'z', role: 'me', text: 'otra cosa', time: 1 }] }; });
  const p = await open({ server: s, conversation: 0 });
  await p.write(LONG);
  ok(p.box().props.value === LONG && /no alcanzó a llegar/.test(p.seen()), `3: primer mensaje que no llegó: vuelve al cuadro: ${p.seen()}`);
  const t = server((x) => { x.saved = {}; x.model.send = async (m) => { x.saved[9] = [{ id: 'a', role: 'me', text: m.message, time: 3 }]; throw cut(); }; });
  const q = await open({ server: t, conversation: 0 });
  await q.write(LONG);
  ok(q.box().props.value === '' && /sí llegó/.test(q.seen()) && q.seen().includes(LONG), `3: y si el servidor alcanzó a crearla, se abre: ${q.seen()}`);
}
{ // 4
  const s = server((x) => { x.saved[7].push({ id: 'm3', role: 'me', text: 'sí', time: 3 }, { id: 'm4', role: 'assistant', text: 'Hecho.', time: 4 }); });
  const p = await open({ server: s });
  await p.write('sí');
  ok(p.box().props.value === 'sí', '4: el mismo texto de antes no se toma por el nuevo: vuelve al cuadro');
}
{ // 5
  const s = server((x) => { x.pending = [{ id: 'act1', text: 'Voy a cambiar el título.', ability: 'x', state: 'pending', details: [], warnings: [] }]; x.model.confirm = async () => { x.pending = []; x.saved[7].push({ id: 't1', role: 'assistant', text: 'Quedó cambiado.', time: 5 }); throw cut(); }; });
  const p = await open({ server: s });
  await p.press('Sí, hazlo');
  ok(/Quedó cambiado\./.test(p.seen()) && /Se cortó la conexión/.test(p.seen()) && p.box().props.value === '', `5: al confirmar: lo guardado y el aviso: ${p.seen()}`);
}
{ // 6
  let fails = 2;
  const s = server((x) => { const get = x.history.get; x.model.send = async (m) => { x.saved[7].push({ id: 'm3', role: 'me', text: m.message, time: 3 }); x.history.get = async (id) => { if (fails-- > 0) throw cut(); return get(id); }; throw cut(); }; });
  const p = await open({ server: s });
  await p.write(LONG);
  ok(s.checks === 3 && /sí llegó/.test(p.seen()) && p.box().props.value === '', `6: si releer falla se vuelve a intentar (${s.checks}): ${p.seen()}`);
  const t = server((x) => { x.model.check = async (q, on) => { x.checks++; on({ type: 'check', state: 'running', text: '' }); }; });
  const r = await open({ server: t });
  await r.write(LONG);
  const total = r.waits.filter((ms) => ms >= 1000).reduce((a, b) => a + b, 0);
  ok(total > 660000 && r.seen().includes(LONG) && /Sigo sin poder/.test(r.seen()), `6: la espera cubre lo que puede durar la petición (${total / 1000} s) y el mensaje sigue a la vista`);
}
console.log(`Asistente IA, un corte sin acción a medias: ${checks} comprobaciones correctas.`);
