// Motor de la Red neuronal (digitalisimo-elements/assets/js/red-neuronal.js) con un DOM simulado, sin navegador:
//   J1 «reducir movimiento»: imagen fija dibujada, ningún requestAnimationFrame, sin escuchar el puntero;
//   J2 sin animación hasta que el lienzo se ve (IntersectionObserver), anima al verse, se pausa fuera de pantalla y con la
//      pestaña oculta, y vuelve al mostrarse;
//   J3 lienzo del tamaño del contenedor con devicePixelRatio con tope 2, aria-hidden, y menos puntos en el celular;
//   J4 fondo: el widget va detrás del contenido del contenedor (que queda posicionado y aislado);
//   J5 las sinapsis por cuadrícula dan los mismos pares que todos contra todos; el cuadrado libre de la zona reservada;
//   J6 opciones acotadas; «Partículas en el fondo» crea su capa dentro de la sección y la rehace si cambia la firma.
import { readFileSync } from 'node:fs';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';
import vm from 'node:vm';

const ROOT = join(dirname(fileURLToPath(import.meta.url)), '..');
const FILE = join(ROOT, 'digitalisimo-elements/assets/js/red-neuronal.js');
let fails = 0, count = 0;
const check = (ok, what, detail = '') => { count++; if (!ok) { fails++; console.log(`FALLA: ${what}${detail ? ' · ' + detail : ''}`); } };

function ctx2d(log) {
  return new Proxy({ _fill: '#000000' }, {
    get(t, k) {
      if (k === 'fillStyle') return t._fill;
      if (k === 'getImageData') return (x, y, w, h) => ({ data: new Uint8ClampedArray(w * h * 4).map((_, i) => (i % 4 === 3 && (i >> 2) % 7 === 0 ? 255 : 0)) });
      if (k === 'createRadialGradient') return () => ({ addColorStop() {} });
      if (k in t) return t[k];
      return (...a) => { log.push(String(k)); };
    },
    set(t, k, v) {
      if (k === 'fillStyle') { if (typeof v === 'string' && /^#[0-9a-f]{6}$/i.test(v)) t._fill = v.toLowerCase(); else if (typeof v === 'string' && /^rgb/.test(v)) t._fill = v; return true; }
      t[k] = v; return true;
    },
  });
}

function mundo({ reduce = false, mobile = false, dpr = 3, ready = 'complete' } = {}) {
  const log = [], rafs = [], ios = [], ros = [], listeners = {}, docListeners = {};
  let hidden = false;
  class El {
    constructor(tag) { this.tagName = tag.toUpperCase(); this.children = []; this.parentElement = null; this.dataset = {}; this.attrs = {}; this.style = { setProperty(k, v) { this[k] = v; }, removeProperty(k) { delete this[k]; } }; this._cls = new Set(); this.clientWidth = 1200; this.clientHeight = 500; this.nodeType = 1; }
    get classList() { const s = this._cls; return { add: (c) => s.add(c), contains: (c) => s.has(c) }; }
    set className(v) { this._cls = new Set(String(v).split(/\s+/).filter(Boolean)); }
    get className() { return [...this._cls].join(' '); }
    get isConnected() { let e = this; while (e.parentElement) e = e.parentElement; return e === doc.documentElement; }
    get parentNode() { return this.parentElement; }
    get firstChild() { return this.children[0] || null; }
    setAttribute(k, v) { this.attrs[k] = String(v); if (k.startsWith('data-')) this.dataset[k.slice(5).replace(/-([a-z])/g, (_, c) => c.toUpperCase())] = String(v); }
    getAttribute(k) { return k in this.attrs ? this.attrs[k] : null; }
    removeAttribute(k) { delete this.attrs[k]; }
    appendChild(c) { c.parentElement = this; this.children.push(c); return c; }
    insertBefore(c, ref) { c.parentElement = this; const i = this.children.indexOf(ref); if (i < 0) this.children.push(c); else this.children.splice(i, 0, c); return c; }
    removeChild(c) { this.children = this.children.filter((x) => x !== c); c.parentElement = null; }
    contains(o) { for (let e = o; e; e = e.parentElement) if (e === this) return true; return false; }
    get offsetParent() { for (let e = this.parentElement; e; e = e.parentElement) if (e._cls.has('e-con')) return e; return null; }
    all() { return this.children.flatMap((c) => [c, ...c.all()]); }
    matches(sel) { return sel.split(',').some((s) => match(this, s.trim())); }
    closest(sel) { for (let e = this; e; e = e.parentElement) if (e.matches && e.matches(sel)) return e; return null; }
    querySelector(sel) { return this.querySelectorAll(sel)[0] || null; }
    querySelectorAll(sel) { return this.all().filter((e) => e.matches(sel)); }
    getBoundingClientRect() { return { left: 0, top: 0, right: this.clientWidth, bottom: this.clientHeight, width: this.clientWidth, height: this.clientHeight }; }
    getContext() { return this.tagName === 'CANVAS' ? (this._ctx = this._ctx || ctx2d(log)) : null; }
  }
  function match(e, s) {
    if (s === 'canvas') return e.tagName === 'CANVAS';
    let m;
    if ((m = s.match(/^\[([a-z_-]+)(?:\^?="([^"]*)")?\]$/))) { const v = e.getAttribute(m[1]); return v !== null && (m[2] === undefined || (s.includes('^=') ? v.startsWith(m[2]) : v === m[2])); }
    if ((m = s.match(/^\.([\w-]+)$/))) return e._cls.has(m[1]);
    return /^[a-z0-9]+$/.test(s) && e.tagName === s.toUpperCase();
  }
  const doc = {
    readyState: ready, documentElement: new El('html'),
    get hidden() { return hidden; },
    createElement: (t) => new El(t),
    addEventListener: (k, f) => { (docListeners[k] = docListeners[k] || []).push(f); },
    querySelectorAll: (s) => doc.documentElement.querySelectorAll(s),
  };
  const mq = (q) => ({ matches: /reduce/.test(q) ? reduce : mobile, addEventListener() {} });
  const win = {
    document: doc, devicePixelRatio: dpr, matchMedia: mq,
    getComputedStyle: (e) => ({ position: e.style.position || 'static', isolation: e.style.isolation || 'auto', zIndex: 'auto', getPropertyValue: (k) => (e.css && e.css[k]) || '' }),
    requestAnimationFrame: (f) => { rafs.push(f); return rafs.length; }, cancelAnimationFrame() {},
    requestIdleCallback: (f) => setTimeout(f, 0),
    IntersectionObserver: class { constructor(cb) { this.cb = cb; ios.push(this); } observe(t) { this.t = t; } disconnect() {} },
    ResizeObserver: class { constructor(cb) { this.cb = cb; ros.push(this); } observe() {} disconnect() {} },
    addEventListener: (k, f) => { (listeners[k] = listeners[k] || []).push(f); },
    removeEventListener: (k, f) => { listeners[k] = (listeners[k] || []).filter((x) => x !== f); },
    performance: { now: () => Date.now() }, setTimeout, Math, Float32Array, Int32Array, Uint8Array, Uint16Array, Uint8ClampedArray, String, Array, Object, isFinite, parseFloat, parseInt,
  };
  win.window = win; win.getComputedStyle = win.getComputedStyle; win.frameElement = null;
  const sandbox = vm.createContext(Object.assign(win, { console, module: { exports: {} } }));
  return { win, doc, El, log, rafs, ios, ros, listeners, docListeners, setHidden: (h) => { hidden = h; (docListeners.visibilitychange || []).forEach((f) => f()); }, run: () => { vm.runInContext(readFileSync(FILE, 'utf8'), sandbox); return sandbox.module.exports; } };
}

function escena(w, attrs = {}) {
  const cont = new w.El('div'); cont.className = 'e-con'; cont.setAttribute('data-element_type', 'container');
  w.doc.documentElement.appendChild(cont);
  const wrap = new w.El('div'); wrap.setAttribute('data-widget_type', 'digitalisimo-red-neuronal.default'); cont.appendChild(wrap);
  const raiz = new w.El('div'); raiz.className = 'digi-red digi-red--fondo';
  raiz.setAttribute('data-digi-red', '');
  for (const [k, v] of Object.entries({ modo: 'fondo', estilo: 'red', puntos: '360', 'puntos-movil': '160', figuras: 'ai,code,marketing,cloud', zona: 'auto', ...attrs })) raiz.setAttribute('data-' + k, v);
  wrap.appendChild(raiz);
  const lienzo = new w.El('canvas'); raiz.appendChild(lienzo);
  const h1 = new w.El('h1'); h1.getBoundingClientRect = () => ({ left: 400, top: 150, right: 800, bottom: 260, width: 400, height: 110 }); cont.appendChild(h1);
  return { cont, wrap, raiz, lienzo, h1 };
}
const tick = () => new Promise((r) => setTimeout(r, 5));
const gesto = (w) => (w.listeners.pointermove || []).slice().forEach((f) => f({ clientX: 5, clientY: 5 }));

// J1 reducir movimiento.
{
  const w = mundo({ reduce: true });
  const { raiz, lienzo } = escena(w);
  w.run();
  w.ios[0].cb([{ isIntersecting: true }]);
  check(raiz.getAttribute('data-digi-red-estado') === 'estatico', 'J1 con «reducir movimiento» queda una imagen fija', raiz.getAttribute('data-digi-red-estado'));
  check(w.rafs.length === 0, 'J1 sin requestAnimationFrame', String(w.rafs.length));
  check(w.log.includes('drawImage'), 'J1 la imagen fija se dibuja');
  gesto(w);
  check(w.rafs.length === 0 && raiz.getAttribute('data-digi-red-estado') === 'estatico', 'J1 ni con un gesto se anima');
  check(lienzo.getAttribute('aria-hidden') === 'true', 'J1 lienzo con aria-hidden');
}

// J2 a J4 movimiento normal.
{
  const w = mundo();
  const { cont, wrap, raiz, lienzo } = escena(w);
  w.run();
  check(raiz.getAttribute('data-digi-red-estado') === 'espera' && w.rafs.length === 0 && !w.log.includes('drawImage'), 'J2 nada se prepara ni anima hasta que se ve (carga diferida)');
  w.ios[0].cb([{ isIntersecting: true }]);
  check(w.rafs.length === 0 && raiz.getAttribute('data-digi-red-estado') === 'espera' && w.log.includes('drawImage'), 'J2 al verse, un cuadro quieto mientras espera el arranque (reposo)', raiz.getAttribute('data-digi-red-estado'));
  gesto(w);
  check(w.rafs.length === 1 && raiz.getAttribute('data-digi-red-estado') === 'animando', 'J2 con el primer gesto, anima', raiz.getAttribute('data-digi-red-estado'));
  w.rafs.shift()(16); w.rafs.shift()(33);
  check(w.rafs.length === 1 && w.log.includes('drawImage') && w.log.includes('stroke'), 'J2 cada cuadro dibuja puntos y sinapsis y pide el siguiente');
  check(w.log.includes('clip') && w.log.includes('restore'), 'J2 el lienzo se recorta sobre la zona reservada (tampoco pasan líneas sobre el título)');
  w.ios[0].cb([{ isIntersecting: false }]);
  const n = w.rafs.length; if (n) w.rafs.shift()(50);
  check(w.rafs.length === 0 && raiz.getAttribute('data-digi-red-estado') === 'pausado', 'J2 fuera de pantalla se pausa');
  w.ios[0].cb([{ isIntersecting: true }]);
  check(w.rafs.length === 1, 'J2 vuelve al verse');
  w.setHidden(true);
  if (w.rafs.length) w.rafs.shift()(70);
  check(w.rafs.length === 0 && raiz.getAttribute('data-digi-red-estado') === 'pausado', 'J2 con la pestaña oculta se pausa');
  w.setHidden(false);
  check(w.rafs.length === 1 && raiz.getAttribute('data-digi-red-estado') === 'animando', 'J2 y sigue al mostrarse');
  check(lienzo.width === 2400 && lienzo.height === 1000, 'J3 lienzo del tamaño del contenedor con devicePixelRatio con tope 2', `${lienzo.width}x${lienzo.height}`);
  check(!!w.listeners.pointermove, 'J3 el cursor se escucha una sola vez en la ventana (relativo al contenedor al dibujar)');
  const h1 = cont.children.find((c) => c.tagName === 'H1');
  check(wrap.classList.contains('digi-red-fondo') && cont.style.position === 'relative' && !cont.style.isolation, 'J4 como fondo: el contenedor posicionado pero sin aislar (sus submenús pueden salir por encima de lo que sigue)', JSON.stringify(cont.style));
  check(h1.style.position === 'relative' && h1.style.zIndex === '1' && !wrap.style.zIndex, 'J4 los hermanos del widget quedan encima de la capa (posicionados, índice z 1)', JSON.stringify(h1.style));
}
{
  const w = mundo({ mobile: true, dpr: 1 });
  const { raiz, lienzo } = escena(w);
  w.run();
  w.ios[0].cb([{ isIntersecting: true }]);
  check(lienzo.width === 1200, 'J3 con devicePixelRatio 1, el lienzo a 1:1');
  gesto(w);
  w.log.length = 0;
  w.rafs.shift()(16);
  const puntos = w.log.filter((x) => x === 'drawImage').length;
  // Los dibujos dependen de posiciones al azar (un punto a medio cambiar de figura cuenta 1 o 2 veces): 99 salió en la CI.
  check(puntos >= 80 && puntos <= 160 + 40, 'J3 en el celular usa los puntos del celular', String(puntos));
}

// J8 arranque en reposo: nada anima con la página cargando ni recién cargada; sí con el primer gesto o a los 3,5 s.
{
  const w = mundo({ ready: 'interactive' });
  const { raiz } = escena(w);
  w.run();
  w.ios[0].cb([{ isIntersecting: true }]);
  check(w.rafs.length === 0 && raiz.getAttribute('data-digi-red-estado') === 'espera', 'J8 antes del load no anima', raiz.getAttribute('data-digi-red-estado'));
  (w.listeners.load || []).forEach((f) => f());
  check(w.rafs.length === 0 && raiz.getAttribute('data-digi-red-estado') === 'espera', 'J8 recién cargada, todavía en reposo');
  await new Promise((r) => setTimeout(r, 3700));
  check(w.rafs.length === 1 && raiz.getAttribute('data-digi-red-estado') === 'animando', 'J8 arranca solo 3,5 s después del load', raiz.getAttribute('data-digi-red-estado'));
  const w2 = mundo({ ready: 'interactive' });
  const e2 = escena(w2);
  w2.run();
  w2.ios[0].cb([{ isIntersecting: true }]);
  (w2.listeners.scroll || []).forEach((f) => f({}));
  check(w2.rafs.length === 1 && e2.raiz.getAttribute('data-digi-red-estado') === 'animando', 'J8 o con el primer gesto (desplazarse)');
}

// J9 si cambia de tamaño mientras no se ve, al volver a verse se vuelve a medir.
{
  const w = mundo({ dpr: 1 });
  const { raiz, lienzo } = escena(w);
  w.run();
  w.ios[0].cb([{ isIntersecting: true }]);
  w.ios[0].cb([{ isIntersecting: false }]);
  raiz.clientWidth = 800; raiz.clientHeight = 300;
  w.ros[0].cb([]);
  check(lienzo.width === 1200, 'J9 fuera de pantalla no se redimensiona', String(lienzo.width));
  w.ios[0].cb([{ isIntersecting: true }]);
  check(lienzo.width === 800 && lienzo.height === 300, 'J9 al volver a verse toma el tamaño nuevo', `${lienzo.width}x${lienzo.height}`);
}

// J5 cuadrícula y cuadrado libre.
{
  const w = mundo();
  const api = w.run();
  const n = 400, xs = new Float32Array(n), ys = new Float32Array(n);
  for (let i = 0; i < n; i++) { xs[i] = Math.random() * 1200; ys[i] = Math.random() * 600; }
  const got = api.pares(xs, ys, n, 70, 1200, 600);
  const set = new Set(); for (let i = 0; i < got.length; i += 3) set.add(got[i] + '-' + got[i + 1]);
  let brute = 0, missing = 0;
  for (let i = 0; i < n; i++) for (let j = i + 1; j < n; j++) { const dx = xs[i] - xs[j], dy = ys[i] - ys[j]; if (dx * dx + dy * dy < 4900) { brute++; if (!set.has(i + '-' + j)) missing++; } }
  check(brute === got.length / 3 && missing === 0, 'J5 la cuadrícula da exactamente los mismos pares que todos contra todos', `${got.length / 3} de ${brute}`);
  const zona = new Uint8Array(20 * 10); for (let f = 0; f < 10; f++) for (let c = 5; c < 12; c++) zona[f * 20 + c] = 1;
  const q = api.cuadrado(zona, 20, 10);
  check(q && q.s === 8 && q.x > 12, 'J5 la figura va al cuadrado libre más grande (a la derecha del texto)', JSON.stringify(q));
  check(api.cuadrado(new Uint8Array(4).fill(1), 2, 2) === null, 'J5 sin espacio libre no hay figura');
  const op = api.opciones({ puntos: '99999', velocidad: '-4', opacidad: 'x', figuras: 'cloud,<b>,ai', zona: 'margenes', zonaMargenes: '60,0,60,0' });
  check(op.puntos === 1200 && op.vel === 0.1 && op.opacidad === 1 && op.figuras.join() === 'cloud,ai' && op.zona === 'no', 'J6 opciones acotadas: números, figuras conocidas y márgenes imposibles', JSON.stringify(op));
  const op2 = api.opciones({ estilo: 'particulas', figuras: 'ai', lineas: '0', senales: '1' });
  check(op2.libre && op2.figuras.length === 0 && op2.puntos === 90 && !op2.lineas && !op2.senales && op2.distancia === 120, 'J6 partículas: sin figuras, sin líneas no hay señales', JSON.stringify(op2));
}

// J6 partículas en el fondo de una sección.
{
  const w = mundo();
  const sec = new w.El('section'); sec.className = 'e-con';
  for (const [k, v] of Object.entries({ '': 'abc12345', puntos: '70', 'puntos-movil': '30', lineas: '1', senales: '0', cursor: '1', tamano: '2', velocidad: '1.5', opacidad: '0.6', distancia: '110' })) sec.setAttribute('data-digi-particulas' + (k ? '-' + k : ''), v);
  const texto = new w.El('p'); sec.appendChild(texto);
  w.doc.documentElement.appendChild(sec);
  const api = w.run();
  const capa = sec.children[0];
  check(capa && capa !== texto && capa.classList.contains('digi-red--capa') && capa.getAttribute('aria-hidden') === 'true', 'J6 la capa se crea como primer hijo, decorativa');
  check(capa && capa.dataset.estilo === 'particulas' && capa.dataset.puntos === '70' && capa.dataset.puntosMovil === '30' && capa.dataset.senales === '0' && capa.dataset.velocidad === '1.5' && capa.dataset.zona === 'no', 'J6 con los ajustes del contenedor', JSON.stringify(capa && capa.dataset));
  w.ios[0].cb([{ isIntersecting: true }]);
  check(!sec.style.isolation && texto.style.zIndex === '1' && texto.style.position === 'relative' && capa.classList.contains('digi-red-fondo'), 'J6 detrás del contenido de la sección, sin aislarla');
  gesto(w);
  w.rafs.shift()(16);
  check(w.log.filter((x) => x === 'drawImage').length >= 70, 'J6 dibuja las partículas');
  sec.setAttribute('data-digi-particulas', 'zzz99999'); sec.setAttribute('data-digi-particulas-puntos', '20');
  api.iniciar(sec);
  check(sec.children.length === 2 && sec.children[0] !== capa && sec.children[0].dataset.puntos === '20', 'J6 si cambia la firma, la capa se rehace (editor)');
  sec.removeAttribute('data-digi-particulas');
  api.iniciar(sec);
  check(sec.children.length === 1 && sec.children[0] === texto, 'J6 al apagarlo la capa se quita');
}

await tick();
const src = readFileSync(FILE, 'utf8');
check(!/\bfetch\(|XMLHttpRequest|new Image|import\(|JSON\.parse|https?:\/\//.test(src), 'J7 sin peticiones, imágenes, JSON libre ni direcciones externas');
if (fails) { console.log(`${fails} de ${count} comprobaciones fallaron.`); process.exit(1); }
console.log(`Motor de la Red neuronal: ${count} comprobaciones correctas.`);
