/* Red neuronal DIGITALÍSIMO. Dos estilos con el mismo motor: «red» (los puntos orbitan el cursor y, cada tanto, se
   juntan para dibujar las figuras elegidas, AI, CODE, MARKETING y CLOUD, con su nombre también hecho de puntos) y
   «partículas» (puntos libres que flotan, con líneas entre vecinos). Código propio, sin dependencias ni recursos
   externos. Decorativa: lienzo con aria-hidden y sin eventos de puntero; con «reducir movimiento», imagen fija. Sólo
   anima lo que se ve (IntersectionObserver) y con la pestaña a la vista; prepara las figuras en ratos libres. */
(function () {
  'use strict';
  var TAU = 6.283;
  var MARCA = { puntos: [21, 146, 218], puntos2: [60, 194, 238], acento: [0, 255, 153], lineas: [60, 194, 238] };
  var VARS = { puntos: ['puntos', 'primary'], puntos2: ['puntos-2', 'secondary'], acento: ['acento', 'accent'], lineas: ['lineas', 'secondary'] };
  var FIGURAS = {
    ai: ['AI', function (g) {          /* chip: cuadro, núcleo y patitas */
      rr(g, 68, 68, 104, 104, 14); rr(g, 98, 98, 44, 44, 6);
      [94, 120, 146].forEach(function (k) {
        linea(g, [[k, 68], [k, 42]]); linea(g, [[k, 172], [k, 198]]); linea(g, [[68, k], [42, k]]); linea(g, [[172, k], [198, k]]);
      });
    }],
    code: ['CODE', function (g) {      /* </> */
      g.lineWidth = 12; linea(g, [[80, 70], [30, 120], [80, 170]]); linea(g, [[160, 70], [210, 120], [160, 170]]); linea(g, [[138, 52], [102, 188]]);
    }],
    marketing: ['MARKETING', function (g) { /* megáfono con ondas */
      linea(g, [[45, 95], [135, 52], [135, 188], [45, 145], [45, 95]]); rr(g, 22, 95, 23, 50, 6);
      linea(g, [[72, 152], [88, 200], [108, 194], [98, 162]]);
      [30, 55, 80].forEach(function (r) { g.beginPath(); g.arc(150, 120, r, -0.6, 0.6); g.stroke(); });
    }],
    cloud: ['CLOUD', function (g) {    /* servidor */
      [28, 95, 162].forEach(function (y) { rr(g, 38, y, 164, 52, 10); g.beginPath(); g.arc(64, y + 26, 5, 0, TAU); g.fill(); });
    }]
  };
  /* Fondo de partículas de una sección o un contenedor: sus data-* pasan a la capa que se crea dentro. */
  var CAPA = ['puntos', 'puntosMovil', 'tamano', 'velocidad', 'opacidad', 'lineas', 'distancia', 'cursor', 'senales'];
  var CELDA = 16;            /* cuadrícula de la zona reservada (px) */
  var mm = function (q) { return window.matchMedia ? window.matchMedia(q) : { matches: false }; };
  var reducir = mm('(prefers-reduced-motion: reduce)'), movil = mm('(max-width: 767px)');
  var instancias = [], puntero = { x: 0, y: 0, t: -1e9, presion: false, escucha: false }, sprites = {}, normal = null, cola = [];
  /* Arranque en reposo: un cuadro quieto y la animación al primer gesto (cursor, toque, desplazamiento, tecla) o 3,5 s
     después de cargar la página. Animar desde el primer momento subía el TBT del celular unos 300 ms (Lighthouse,
     cabecera de digitalisimo.lat, 2026-12-02). En la vista previa del editor arranca enseguida. */
  var ESPERA = 3500, GESTOS = ['pointermove', 'pointerdown', 'touchstart', 'scroll', 'keydown', 'wheel'];
  var arrancado = false;

  function rr(g, x0, y0, w, h, r) { g.beginPath(); if (g.roundRect) g.roundRect(x0, y0, w, h, r); else g.rect(x0, y0, w, h); g.stroke(); }
  function linea(g, p) { g.beginPath(); g.moveTo(p[0][0], p[0][1]); for (var i = 1; i < p.length; i++) g.lineTo(p[i][0], p[i][1]); g.stroke(); }
  function num(v, d, min, max) { v = parseFloat(v); if (!isFinite(v)) v = d; return Math.min(max, Math.max(min, v)); }

  /* Ajustes del marcado (data-*), siempre acotados: el marcado viene del editor, del MCP o de una migración. */
  function opciones(d) {
    var libre = d.estilo === 'particulas';
    var figs = libre ? [] : String(d.figuras || '').split(',').filter(function (f) { return FIGURAS.hasOwnProperty(f); });
    var m = String(d.zonaMargenes || '').split(',').map(function (v) { return num(v, 0, 0, 95); });
    var zona = d.zona === 'margenes' || d.zona === 'no' ? d.zona : 'auto';
    if (zona === 'margenes' && (m.length !== 4 || m[0] + m[2] >= 100 || m[1] + m[3] >= 100)) zona = 'no';
    return {
      fondo: d.modo !== 'bloque', libre: libre,
      puntos: Math.round(num(d.puntos, libre ? 90 : 360, 10, 1200)), puntosMovil: Math.round(num(d.puntosMovil, libre ? 40 : 160, 10, 1200)),
      tamano: num(d.tamano, 0, 0, 12), vel: num(d.velocidad, 1, 0.1, 4), opacidad: num(d.opacidad, 1, 0.05, 1),
      lineas: d.lineas !== '0', distancia: num(d.distancia, libre ? 120 : 70, 20, 400), senales: d.senales !== '0' && d.lineas !== '0',
      figuras: figs, zona: zona, margenes: m, cursor: d.cursor !== '0'
    };
  }

  /* Cualquier color de CSS → [r, g, b]; null si no es un color. */
  function rgb(valor) {
    valor = String(valor || '').trim();
    if (!valor) return null;
    if (!normal) normal = document.createElement('canvas').getContext('2d');
    if (!normal) return null;
    normal.fillStyle = '#010203'; normal.fillStyle = valor;
    var v = String(normal.fillStyle);
    if (v === '#010203' && !/^#010203$/i.test(valor)) return null;
    if (v.charAt(0) === '#') return [parseInt(v.substr(1, 2), 16), parseInt(v.substr(3, 2), 16), parseInt(v.substr(5, 2), 16)];
    var n = v.match(/[\d.]+/g);
    return n && n.length >= 3 ? [+n[0], +n[1], +n[2]] : null;
  }
  function mezcla(c, d, k) { return [Math.round(c[0] + (d[0] - c[0]) * k), Math.round(c[1] + (d[1] - c[1]) * k), Math.round(c[2] + (d[2] - c[2]) * k)]; }
  /* Colores: los del widget o del contenedor; si no, los globales del kit; si no, los de la marca. */
  function colores(raiz) {
    var cs = getComputedStyle(raiz), r = {};
    for (var k in VARS) r[k] = rgb(cs.getPropertyValue('--digi-red-' + VARS[k][0])) || rgb(cs.getPropertyValue('--e-global-color-' + VARS[k][1])) || MARCA[k];
    r.figuras = rgb(cs.getPropertyValue('--digi-red-figuras'));
    var p = r.puntos, s = r.puntos2, a = r.acento;
    r.paleta = [p, s, a, mezcla(s, [255, 255, 255], 0.85), mezcla(p, [0, 0, 0], 0.2), s, mezcla(a, [0, 0, 0], 0.34), p, s];
    return r;
  }
  /* Un punto con brillo, pintado una vez por color: mucho más barato que shadowBlur en cada cuadro. */
  function brillo(c) {
    var k = c.join(',');
    if (sprites[k]) return sprites[k];
    var s = document.createElement('canvas'); s.width = s.height = 64;
    var g = s.getContext('2d'), gr = g.createRadialGradient(32, 32, 0, 32, 32, 32);
    gr.addColorStop(0, 'rgba(' + k + ',1)'); gr.addColorStop(0.2, 'rgba(' + k + ',1)');
    gr.addColorStop(0.32, 'rgba(' + k + ',.4)'); gr.addColorStop(1, 'rgba(' + k + ',0)');
    g.fillStyle = gr; g.fillRect(0, 0, 64, 64);
    return (sprites[k] = s);
  }

  /* Dibuja en un lienzo oculto y reparte n puntos sobre lo dibujado (separados con una cuadrícula, no todos contra todos). */
  function muestrear(dibujar, w, h, n, paso) {
    var o = document.createElement('canvas'); o.width = w; o.height = h;
    var g = o.getContext('2d');
    g.strokeStyle = g.fillStyle = '#fff'; g.lineWidth = 9; g.lineCap = g.lineJoin = 'round'; dibujar(g);
    var px = g.getImageData(0, 0, w, h).data, pts = [], x0 = w, x1 = 0, y0 = h, y1 = 0, i, j;
    for (var yy = 0; yy < h; yy += paso) for (var xx = 0; xx < w; xx += paso) if (px[(yy * w + xx) * 4 + 3] > 100) {
      pts.push([xx, yy]); if (xx < x0) x0 = xx; if (xx > x1) x1 = xx; if (yy < y0) y0 = yy; if (yy > y1) y1 = yy;
    }
    for (i = pts.length - 1; i > 0; i--) { j = Math.floor(Math.random() * (i + 1)); var t = pts[i]; pts[i] = pts[j]; pts[j] = t; }
    var ok = [];
    for (var dmin = 18; dmin >= 1; dmin--) {
      ok = []; var celdas = {}, d2 = dmin * dmin;
      for (var k = 0; k < pts.length && ok.length < n; k++) {
        var p = pts[k], cx = Math.floor(p[0] / dmin), cy = Math.floor(p[1] / dmin), lejos = true;
        for (var a = -1; a <= 1 && lejos; a++) for (var b = -1; b <= 1 && lejos; b++) {
          var l = celdas[(cx + a) * 4096 + cy + b];
          if (l) for (var m = 0; m < l.length; m++) { var ex = l[m][0] - p[0], ey = l[m][1] - p[1]; if (ex * ex + ey * ey < d2) { lejos = false; break; } }
        }
        if (lejos) { ok.push(p); (celdas[cx * 4096 + cy] = celdas[cx * 4096 + cy] || []).push(p); }
      }
      if (ok.length >= n) break;
    }
    while (ok.length < n) ok.push(ok[ok.length % Math.max(1, ok.length)] || [w / 2, h / 2]);
    var mx = (x0 + x1) / 2, my = (y0 + y1) / 2;
    return { pts: ok.map(function (q) { return [q[0] - mx, q[1] - my]; }), ancho: Math.max(1, x1 - x0), alto: Math.max(1, y1 - y0) };
  }
  function figura(id, nIcono, nTexto) {
    var f = FIGURAS[id];
    return {
      icono: muestrear(f[1], 240, 240, nIcono, 2),
      texto: muestrear(function (g) {
        g.font = '700 64px system-ui, -apple-system, Segoe UI, Roboto, Arial, sans-serif';
        g.textAlign = 'center'; g.textBaseline = 'middle'; g.fillText(f[0], 360, 50);
      }, 720, 100, nTexto, 2)
    };
  }

  /* Sinapsis: pares de puntos a menos de `radio`, con una cuadrícula espacial (cada punto sólo mira sus 9 celdas).
     Devuelve [i, j, distancia², …]. */
  function pares(xs, ys, n, radio, w, h, vale) {
    var cols = Math.max(1, Math.ceil(w / radio) + 2), filas = Math.max(1, Math.ceil(h / radio) + 2);
    var cab = new Int32Array(cols * filas).fill(-1), sig = new Int32Array(n), cel = new Int32Array(n), out = [], r2 = radio * radio, i;
    for (i = 0; i < n; i++) {
      if (vale && !vale(i)) { cel[i] = -1; continue; }
      var c = Math.min(cols - 1, Math.max(0, Math.floor(xs[i] / radio) + 1)), f = Math.min(filas - 1, Math.max(0, Math.floor(ys[i] / radio) + 1));
      cel[i] = f * cols + c; sig[i] = cab[cel[i]]; cab[cel[i]] = i;
    }
    for (i = 0; i < n; i++) {
      if (cel[i] < 0) continue;
      var ci = cel[i] % cols, fi = (cel[i] - ci) / cols;
      for (var df = -1; df <= 1; df++) for (var dc = -1; dc <= 1; dc++) {
        var ff = fi + df, cc = ci + dc;
        if (ff < 0 || cc < 0 || ff >= filas || cc >= cols) continue;
        for (var j = cab[ff * cols + cc]; j >= 0; j = sig[j]) {
          if (j <= i) continue;
          var dx = xs[i] - xs[j], dy = ys[i] - ys[j], d2 = dx * dx + dy * dy;
          if (d2 < r2) out.push(i, j, d2);
        }
      }
    }
    return out;
  }

  /* El cuadrado libre más grande de la cuadrícula (1 = reservada), en celdas: prefiere el centro vertical y, a igual
     distancia, la derecha. Devuelve { s: lado, x, y: centro } o null. */
  function cuadrado(zona, cols, filas) {
    var prev = new Uint16Array(cols + 1), cur = new Uint16Array(cols + 1), mejor = { s: 0, c: 0, f: 0, d: 1e9 };
    for (var f = 0; f < filas; f++) {
      for (var c = 0; c < cols; c++) {
        var s = zona[f * cols + c] ? 0 : 1 + Math.min(prev[c], prev[c + 1], cur[c]);
        cur[c + 1] = s;
        if (s && s >= mejor.s) {
          var d = Math.abs((f + 1 - s / 2) - filas / 2);
          if (s > mejor.s || d < mejor.d - 0.01 || (Math.abs(d - mejor.d) <= 0.01 && c > mejor.c)) mejor = { s: s, c: c, f: f, d: d };
        }
      }
      var t = prev; prev = cur; cur = t; cur.fill(0);
    }
    return mejor.s ? { s: mejor.s, x: mejor.c + 1 - mejor.s / 2, y: mejor.f + 1 - mejor.s / 2 } : null;
  }

  /* La zona reservada como rectángulos que no se tocan (tramos por fila, unidos hacia abajo), para recortar el lienzo. */
  function tramos(zona, cols, filas) {
    var out = [], abiertos = {};
    for (var f = 0; f < filas; f++) {
      var vistos = {};
      for (var c = 0; c < cols; c++) {
        if (!zona[f * cols + c]) continue;
        var c0 = c;
        while (c + 1 < cols && zona[f * cols + c + 1]) c++;
        var k = c0 + '-' + c, r = abiertos[k];
        if (r) r[3] += CELDA; else { r = [c0 * CELDA, f * CELDA, (c - c0 + 1) * CELDA, CELDA]; out.push(r); }
        vistos[k] = r;
      }
      abiertos = vistos;
    }
    return out;
  }

  function enRatoLibre(fn) { if (window.requestIdleCallback) window.requestIdleCallback(fn, { timeout: 600 }); else setTimeout(fn, 40); }
  /* Las figuras se preparan de una en una, en ratos libres, para no bloquear la página. */
  function trabajar() {
    if (!cola.length) return;
    enRatoLibre(function () { var t = cola.shift(); if (t) t(); trabajar(); });
  }

  function crear(raiz) {
    if (raiz.__digiRed) return;
    var op = opciones(raiz.dataset), lienzo = raiz.querySelector('canvas');
    if (!lienzo) { lienzo = document.createElement('canvas'); lienzo.className = 'digi-red__lienzo'; raiz.appendChild(lienzo); }
    lienzo.setAttribute('aria-hidden', 'true');
    var x = lienzo.getContext && lienzo.getContext('2d');
    if (!x) return;
    var yo = { raiz: raiz }, host = null, cont = null, W = 0, H = 0, dpr = 1, N = 0, nIcono = 0;
    var luces = [], xs = null, ys = null, figs = {}, col = null, zona = null, cols = 0, filas = 0, L = null, cortes = [];
    var fase = { modo: 'orbita', fin: 0, i: -1, en: false }, senales = [], cerca = [], t = 0, obj = { x: 0, y: 0, usa: false }, escala = 1, mezclaFig = 0;
    var visible = false, listo = false, raf = 0, ultimo = 0, estado = '';
    raiz.__digiRed = yo;
    lienzo.style.opacity = String(op.opacidad);

    function marcar(e) { if (e !== estado) { estado = e; raiz.setAttribute('data-digi-red-estado', e); } }
    marcar('espera');

    /* Fondo: ocupa su sección o contenedor, detrás del contenido y sin tapar clics. El contenedor NO se aísla (un
       contexto de apilamiento propio dejaba sus submenús debajo de la sección siguiente): la capa va en el nivel 0 y
       sus hermanos, posicionados con índice z 1, quedan encima, también lo que se sale del contenedor. */
    if (op.fondo) {
      host = raiz.__digiCapaDe ? raiz : (raiz.closest('[data-widget_type^="digitalisimo-red-neuronal"]') || raiz);
      cont = raiz.__digiCapaDe || (host.parentElement && host.parentElement.closest('.e-con, [data-element_type="section"]')) || host.parentElement;
      host.classList.add('digi-red-fondo');
      if (cont && getComputedStyle(cont).position === 'static') cont.style.position = 'relative';
      encima();
    }
    function encima() {
      if (!host || !host.parentElement) return;
      var hs = host.parentElement.children;
      for (var i = 0; i < hs.length; i++) {
        var h = hs[i];
        if (h === host || h.nodeType !== 1 || h.__digiRed || /^(SCRIPT|STYLE|TEMPLATE|LINK)$/.test(h.tagName)) continue;
        var cs = getComputedStyle(h);
        if (cs.position === 'absolute' || cs.position === 'fixed') continue;
        if (cs.position === 'static') h.style.position = 'relative';
        if (cs.zIndex === 'auto') h.style.zIndex = '1';
      }
    }
    /* Si entre el widget y su contenedor hay otro elemento posicionado (columnas de una sección), se ajusta a mano. */
    function encajar() {
      if (!host || !cont) return;
      var p = host.offsetParent, s = host.style;
      if (!p || p === cont) { ['top', 'left', 'width', 'height'].forEach(function (k) { s.removeProperty(k); }); return; }
      var a = cont.getBoundingClientRect(), b = p.getBoundingClientRect();
      s.setProperty('top', (a.top - b.top - p.clientTop) + 'px', 'important');
      s.setProperty('left', (a.left - b.left - p.clientLeft) + 'px', 'important');
      s.setProperty('width', a.width + 'px', 'important');
      s.setProperty('height', a.height + 'px', 'important');
    }

    function cuantos() { return movil.matches ? op.puntosMovil : op.puntos; }
    function grosor(i) {
      if (op.tamano) return op.tamano * (0.5 + Math.random() * 0.5);
      return i < nIcono ? 1 + Math.random() * 1.8 : 1 + Math.random() * 0.8;
    }
    function preparar() {
      N = cuantos(); nIcono = op.libre ? N : Math.min(N, Math.max(6, Math.round(N * 100 / 360)));
      luces = []; xs = new Float32Array(N); ys = new Float32Array(N); figs = {}; senales = []; cerca = [];
      obj.x = W / 2; obj.y = H / 2;
      for (var i = 0; i < N; i++) {
        var ang = Math.random() * TAU, rap = 0.25 + Math.random() * 0.5;
        luces.push({
          c: i % 9, ang: ang, vel: 0.005 + Math.random() * 0.014, seguir: 0.015 + Math.random() * 0.03, f: 0.35 + Math.random() * 0.65,
          cx: obj.x, cy: obj.y, vx: Math.cos(ang) * rap, vy: Math.sin(ang) * rap,
          x: op.libre ? Math.random() * W : obj.x + (Math.random() - 0.5) * W * 0.6, y: op.libre ? Math.random() * H : obj.y + (Math.random() - 0.5) * H * 0.6,
          grosor: grosor(i), vis: 1, orbita: 0
        });
      }
      orbitas();
      if (!reducir.matches) op.figuras.forEach(function (id) {
        var n = N;
        cola.push(function () { if (n === N && !figs[id] && raiz.isConnected) figs[id] = figura(id, nIcono, N - nIcono); });
      });
      trabajar();
    }
    function orbitas() { var radio = Math.sqrt(0.30 * W * H / Math.PI); for (var k = 0; k < luces.length; k++) luces[k].orbita = radio * luces[k].f; }

    /* Zona reservada: márgenes del ajuste o el contenido hermano (títulos, textos, botones, imágenes) con 12 px de aire. */
    function medirZona() {
      zona = null; cols = Math.max(1, Math.ceil(W / CELDA)); filas = Math.max(1, Math.ceil(H / CELDA));
      var rects = [];
      if (op.zona === 'margenes') {
        var m = op.margenes;
        rects.push([W * m[3] / 100, H * m[0] / 100, W * (1 - m[1] / 100), H * (1 - m[2] / 100)]);
      } else if (op.zona === 'auto' && op.fondo && cont && host) {
        var base = raiz.getBoundingClientRect(), els = cont.querySelectorAll('h1,h2,h3,h4,h5,h6,p,a,button,img,svg,video,iframe,input,select,textarea,label,li,blockquote,figure');
        for (var i = 0; i < els.length && rects.length < 240; i++) {
          if (host.contains(els[i])) continue;
          var r = els[i].getBoundingClientRect();
          if (r.width < 1 || r.height < 1) continue;
          rects.push([r.left - base.left - 12, r.top - base.top - 12, r.right - base.left + 12, r.bottom - base.top + 12]);
        }
      }
      if (rects.length) {
        zona = new Uint8Array(cols * filas);
        rects.forEach(function (q) {
          var c0 = Math.max(0, Math.floor(q[0] / CELDA)), c1 = Math.min(cols - 1, Math.ceil(q[2] / CELDA) - 1);
          var f0 = Math.max(0, Math.floor(q[1] / CELDA)), f1 = Math.min(filas - 1, Math.ceil(q[3] / CELDA) - 1);
          for (var f = f0; f <= f1; f++) for (var c = c0; c <= c1; c++) zona[f * cols + c] = 1;
        });
      }
      cortes = zona ? tramos(zona, cols, filas) : [];
      /* Dónde se arma la figura: en el cuadrado libre más grande; sin zona, al centro. */
      var lado, cx, cy;
      if (zona) { var q = cuadrado(zona, cols, filas); if (!q) { L = null; return; } lado = q.s * CELDA; cx = q.x * CELDA; cy = q.y * CELDA; }
      else { lado = Math.min(W, H); cx = W / 2; cy = H / 2; }
      var tam = Math.min(250, lado * 0.7);
      L = tam < 48 ? null : { x: cx, y: cy - tam * 0.16, tam: tam, anchoTexto: Math.min(lado * 0.95, 460) };
    }
    function reservada(px, py) {
      if (!zona || px < 0 || py < 0 || px >= W || py >= H) return false;
      return zona[Math.floor(py / CELDA) * cols + Math.floor(px / CELDA)] === 1;
    }

    function medir() {
      if (!raiz.isConnected) return destruir();
      encajar();
      var w = raiz.clientWidth, h = raiz.clientHeight;
      if (w < 2 || h < 2) return;
      var nd = Math.min(window.devicePixelRatio || 1, 2), cambio = w !== W || h !== H || nd !== dpr;
      if (w !== W || h !== H) simulado = false;
      if (listo && op.libre && W && H && (w !== W || h !== H)) for (var i = 0; i < luces.length; i++) { luces[i].x *= w / W; luces[i].y *= h / H; }
      W = w; H = h; dpr = nd;
      if (cambio) { lienzo.width = Math.round(W * dpr); lienzo.height = Math.round(H * dpr); x.setTransform(dpr, 0, 0, dpr, 0, 0); }
      col = colores(raiz);
      if (!listo || cuantos() !== N) { preparar(); listo = true; } else orbitas();
      medirZona();
      if (reducir.matches) estatico(); else if (!arrancado) quieto(); else if (cambio) dibujar();
      seguir();
    }

    function destino(i, fg) {
      if (i < nIcono) { var p = fg.icono.pts[i], k = L.tam / Math.max(fg.icono.ancho, fg.icono.alto); return [L.x + p[0] * k, L.y + p[1] * k]; }
      var q = fg.texto.pts[i - nIcono], kt = Math.min(L.anchoTexto / fg.texto.ancho, L.tam * 0.2 / fg.texto.alto);
      return [L.x + q[0] * kt, L.y + L.tam * 0.72 + q[1] * kt];
    }
    function siguienteFigura() {
      if (!L) return -1;
      for (var k = 1; k <= op.figuras.length; k++) { var i = (fase.i + k) % op.figuras.length; if (figs[op.figuras[i]]) return i; }
      return -1;
    }
    /* Un paso de la animación (dt = cuadros de 60 Hz, ya por la velocidad). */
    function paso(dt, ahora, fijo) {
      t += dt;
      if (!op.libre && ahora > fase.fin) {
        /* Ciclo: unos segundos sueltas, un segundo la figura, otra vez sueltas y la siguiente figura. */
        var sig = fase.modo === 'orbita' && !fijo ? siguienteFigura() : -1;
        if (sig >= 0) { fase.modo = 'figura'; fase.i = sig; fase.fin = ahora + 1000; } else { fase.modo = 'orbita'; fase.fin = ahora + 3000 / op.vel; }
        senales = [];
      }
      var usa = !fijo && op.cursor && ahora - puntero.t < 4000, r = usa ? raiz.getBoundingClientRect() : null;
      if (usa && puntero.x >= r.left && puntero.x <= r.right && puntero.y >= r.top && puntero.y <= r.bottom) { obj.x = puntero.x - r.left; obj.y = puntero.y - r.top; }
      else { usa = false; if (!op.libre) { obj.x = W / 2 + Math.sin(t * 0.007) * Math.min(260, W * 0.3); obj.y = H / 2 + Math.sin(t * 0.014) * Math.min(140, H * 0.18); } }
      obj.usa = usa;
      escala += (((usa && puntero.presion) ? 1.8 : 1) - escala) * Math.min(1, 0.04 * dt);
      var fg = fase.modo === 'figura' && L ? figs[op.figuras[fase.i]] : null, enFig = !!fg;
      mezclaFig += ((enFig ? 1 : 0) - mezclaFig) * Math.min(1, 0.15 * dt);
      var eF = Math.min(1, 0.22 * dt), eO = Math.min(1, 0.06 * dt), eV = Math.min(1, 0.12 * dt);
      for (var i = 0; i < luces.length; i++) {
        var l = luces[i], tx, ty;
        if (op.libre) {
          /* Partículas: flotan en línea recta, salen por un borde y entran por el opuesto; el cursor las aparta. */
          l.x += l.vx * dt; l.y += l.vy * dt;
          if (usa) { var ax = l.x - obj.x, ay = l.y - obj.y, d2 = ax * ax + ay * ay; if (d2 < 10000 && d2 > 1) { var dd0 = Math.sqrt(d2), em = (1 - dd0 / 100) * 1.6 * dt; l.x += ax / dd0 * em; l.y += ay / dd0 * em; } }
          if (l.x < -10) l.x += W + 20; else if (l.x > W + 10) l.x -= W + 20;
          if (l.y < -10) l.y += H + 20; else if (l.y > H + 10) l.y -= H + 20;
        } else {
          var k = Math.min(1, l.seguir * dt);
          l.ang += l.vel * dt; l.cx += (obj.x - l.cx) * k; l.cy += (obj.y - l.cy) * k;
          if (enFig) { var dd = destino(i, fg); tx = dd[0] + Math.sin(t * 0.05 + i) * 0.6; ty = dd[1] + Math.cos(t * 0.04 + i) * 0.6; l.x += (tx - l.x) * eF; l.y += (ty - l.y) * eF; }
          else { tx = l.cx + Math.cos(l.ang + i) * l.orbita * escala; ty = l.cy + Math.sin(l.ang * 1.1 + i) * l.orbita * escala; l.x += (tx - l.x) * eO; l.y += (ty - l.y) * eO; }
        }
        l.vis += ((reservada(l.x, l.y) ? 0 : 1) - l.vis) * eV;
        xs[i] = l.x; ys[i] = l.y;
      }
      fase.en = enFig;
    }
    /* Nada se pinta sobre la zona reservada: ni puntos, ni líneas, ni señales. */
    function dibujar() {
      if (!col || !luces.length) return;
      x.clearRect(0, 0, W, H);
      if (cortes.length) {
        x.save(); x.beginPath(); x.rect(0, 0, W, H);
        for (var r = 0; r < cortes.length; r++) x.rect(cortes[r][0], cortes[r][1], cortes[r][2], cortes[r][3]);
        x.clip('evenodd');
      }
      pintar();
      if (cortes.length) x.restore();
    }
    function pintar() {
      var enFig = fase.en, sprFig = col.figuras && !op.libre ? brillo(col.figuras) : null, i, l, a, s, m = sprFig ? mezclaFig : 0;
      for (i = 0; i < luces.length; i++) {
        l = luces[i]; a = ((!enFig && i >= nIcono) ? 0.45 : 1) * l.vis;
        if (a < 0.02) continue;
        s = l.grosor * 10;
        if (m < 0.98) { x.globalAlpha = a * (1 - m); x.drawImage(brillo(col.paleta[l.c]), l.x - s / 2, l.y - s / 2, s, s); }
        if (m > 0.02) { x.globalAlpha = a * m; x.drawImage(sprFig, l.x - s / 2, l.y - s / 2, s, s); }
      }
      x.globalAlpha = 1;
      if (!op.lineas) return;
      /* Sinapsis: en la red, sólo entre los puntos del ícono (las letras van sin líneas para que se lean). */
      var SIN = enFig ? Math.max(9, L.tam * 0.075) : op.distancia, ln = col.lineas;
      cerca = pares(xs, ys, nIcono, SIN, W, H, function (k) { return luces[k].vis > 0.5; });
      var cubos = [[], [], [], [], []], tope = op.libre ? 0.4 : (enFig ? 0.45 : 0.18);
      for (i = 0; i < cerca.length; i += 3) cubos[Math.min(4, Math.floor((1 - Math.sqrt(cerca[i + 2]) / SIN) * 5))].push(xs[cerca[i]], ys[cerca[i]], xs[cerca[i + 1]], ys[cerca[i + 1]]);
      /* Partículas: líneas hacia el cursor cercano. */
      if (op.libre && obj.usa) for (i = 0; i < luces.length; i++) {
        var gx = xs[i] - obj.x, gy = ys[i] - obj.y, g2 = gx * gx + gy * gy;
        if (g2 < 19600) cubos[Math.min(4, Math.floor((1 - Math.sqrt(g2) / 140) * 5))].push(xs[i], ys[i], obj.x, obj.y);
      }
      x.lineWidth = enFig || op.libre ? 1 : 0.7;
      for (var b = 0; b < 5; b++) {
        var cu = cubos[b];
        if (!cu.length) continue;
        x.strokeStyle = 'rgba(' + ln[0] + ',' + ln[1] + ',' + ln[2] + ',' + (tope * (b + 0.5) / 5).toFixed(3) + ')';
        x.beginPath();
        for (var p = 0; p < cu.length; p += 4) { x.moveTo(cu[p], cu[p + 1]); x.lineTo(cu[p + 2], cu[p + 3]); }
        x.stroke();
      }
      /* Señales: viajan por las sinapsis y, al llegar, a veces siguen a una vecina. */
      if (!op.senales || reducir.matches) return;
      var np = cerca.length / 3;
      if (np && senales.length < 34 && Math.random() < 0.45) { var q = Math.floor(Math.random() * np) * 3; senales.push({ de: cerca[q], a: cerca[q + 1], t: 0, v: 0.025 + Math.random() * 0.03 }); }
      var spr = brillo(col.acento);
      for (s = senales.length - 1; s >= 0; s--) {
        var sg = senales[s], A = luces[sg.de], B = luces[sg.a];
        sg.t += sg.v * op.vel;
        if (!A || !B || sg.t >= 1) {
          senales.splice(s, 1);
          if (A && B && Math.random() < 0.6) for (var z = 0; z < cerca.length; z += 3) if (cerca[z] === sg.a || cerca[z + 1] === sg.a) {
            var nx = cerca[z] === sg.a ? cerca[z + 1] : cerca[z];
            if (nx !== sg.de) { senales.push({ de: sg.a, a: nx, t: 0, v: sg.v }); break; }
          }
          continue;
        }
        x.drawImage(spr, A.x + (B.x - A.x) * sg.t - 7.5, A.y + (B.y - A.y) * sg.t - 7.5, 15, 15);
      }
    }
    /* Mientras espera el arranque: un cuadro quieto, barato (sin preparar figuras). */
    function quieto() {
      if (!simulado) for (var k = 0; k < 60; k++) paso(1, 0, true);
      dibujar();
    }
    /* «Reducir movimiento»: una imagen fija, sin animación ni seguimiento del cursor. */
    var simulado = false;
    function estatico() {
      if (!simulado) fase.modo = 'orbita';
      fase.fin = Infinity; senales = [];
      if (!simulado) {   /* la misma imagen: sin saltos; con figuras, la primera armada */
        for (var k = 0; k < 140; k++) paso(1, 0, true);
        var id = op.figuras[0];
        if (id && L) {
          if (!figs[id]) figs[id] = figura(id, nIcono, N - nIcono);
          fase.modo = 'figura'; fase.i = 0;
          for (k = 0; k < 40; k++) paso(1, 0, true);
          mezclaFig = 1;
        }
        simulado = true;
      }
      dibujar(); marcar('estatico');
    }

    function activo() { return arrancado && visible && listo && !document.hidden && !reducir.matches && raiz.isConnected; }
    function cuadro(ahora) {
      raf = 0;
      if (!activo()) { ultimo = 0; marcar(reducir.matches ? 'estatico' : 'pausado'); return; }
      var dt = ultimo ? Math.min(3, (ahora - ultimo) / 16.667) : 1;
      ultimo = ahora;
      paso(dt * op.vel, ahora); dibujar();
      raf = window.requestAnimationFrame(cuadro);
    }
    function seguir() {
      if (!listo) return;
      if (reducir.matches) { if (raf) { window.cancelAnimationFrame(raf); raf = 0; } estatico(); return; }
      if (activo()) {
        if (!raf) { ultimo = 0; if (fase.fin === Infinity) fase.fin = 0; fase.fin = Math.max(fase.fin, performance.now() + 600); raf = window.requestAnimationFrame(cuadro); }
        marcar('animando');
      } else { if (raf) { window.cancelAnimationFrame(raf); raf = 0; } ultimo = 0; marcar(arrancado ? 'pausado' : 'espera'); }
    }
    var ro = window.ResizeObserver ? new ResizeObserver(function () { if (visible) medir(); }) : null;
    /* Al volver a verse: si cambió de tamaño mientras no se veía (el observador sólo mide lo visible), se vuelve a medir. */
    function otraVez() { return !listo || raiz.clientWidth !== W || raiz.clientHeight !== H; }
    var io = window.IntersectionObserver ? new IntersectionObserver(function (e) {
      visible = e[e.length - 1].isIntersecting;
      if (visible && otraVez()) medir(); else seguir();
    }, { rootMargin: '120px' }) : null;
    function destruir() {
      if (raf) window.cancelAnimationFrame(raf);
      raf = 0; listo = false;
      if (ro) ro.disconnect();
      if (io) io.disconnect();
      var k = instancias.indexOf(yo);
      if (k >= 0) instancias.splice(k, 1);
      delete raiz.__digiRed;
    }
    yo.seguir = seguir; yo.medir = function () { if (listo) medir(); else seguir(); }; yo.destruir = destruir;
    yo.zona = function () { if (listo) { medirZona(); encima(); if (reducir.matches) estatico(); } };
    /* Editor: un color cambiado en el panel sólo cambia el CSS; se vuelve a leer y, si cambió, se repinta. */
    yo.colores = function () {
      if (!listo) return;
      var c = colores(raiz), k = String([c.paleta, c.lineas, c.acento, c.figuras]);
      if (k === yo.firmaColor) return;
      var antes = yo.firmaColor; yo.firmaColor = k; col = c;
      if (antes && !raf) dibujar();
    };
    instancias.push(yo);
    if (ro) { ro.observe(raiz); if (cont) ro.observe(cont); }
    if (io) io.observe(raiz); else { visible = true; medir(); }
    if (op.cursor && !puntero.escucha && !reducir.matches) escuchar();
  }

  /* Fondo de partículas de una sección o un contenedor: una capa propia como primer hijo, con los ajustes copiados. */
  function capa(el) {
    var firma = el.getAttribute('data-digi-particulas') || '', previa = el.__digiCapa;
    if (previa && previa.isConnected && previa.__digiFirma === firma) return;
    if (previa) { if (previa.__digiRed) previa.__digiRed.destruir(); if (previa.parentNode) previa.parentNode.removeChild(previa); }
    if (!firma) return;
    var c = document.createElement('div');
    c.className = 'digi-red digi-red--fondo digi-red--capa';
    c.setAttribute('aria-hidden', 'true');
    c.setAttribute('data-digi-red', '');
    c.dataset.modo = 'fondo'; c.dataset.estilo = 'particulas'; c.dataset.zona = 'no';
    CAPA.forEach(function (k) { var v = el.dataset['digiParticulas' + k.charAt(0).toUpperCase() + k.slice(1)]; if (v != null) c.dataset[k] = v; });
    c.__digiCapaDe = el; c.__digiFirma = firma; el.__digiCapa = c;
    el.insertBefore(c, el.firstChild);
    crear(c);
  }

  function escuchar() {
    puntero.escucha = true;
    var mover = function (e) { puntero.x = e.clientX; puntero.y = e.clientY; puntero.t = performance.now(); };
    window.addEventListener('pointermove', mover, { passive: true });
    window.addEventListener('pointerdown', function (e) { mover(e); puntero.presion = true; }, { passive: true });
    window.addEventListener('pointerup', function () { puntero.presion = false; }, { passive: true });
  }
  function todas(fn) { instancias.slice().forEach(fn); }
  function iniciar(base) {
    base = base || document;
    var i, lista;
    if (base.__digiCapa || (base.matches && base.matches('[data-digi-particulas]'))) capa(base);
    lista = base.querySelectorAll ? base.querySelectorAll('[data-digi-particulas]') : [];
    for (i = 0; i < lista.length; i++) capa(lista[i]);
    if (base.matches && base.matches('[data-digi-red]')) crear(base);
    lista = base.querySelectorAll ? base.querySelectorAll('[data-digi-red]') : [];
    for (i = 0; i < lista.length; i++) crear(lista[i]);
  }

  document.addEventListener('visibilitychange', function () { todas(function (r) { r.seguir(); }); });
  var cambio = function () { todas(function (r) { r.medir(); }); };
  if (reducir.addEventListener) { reducir.addEventListener('change', cambio); movil.addEventListener('change', cambio); }
  /* El contenido hermano cambia de tamaño al cargar las fuentes y las imágenes: se vuelve a medir la zona reservada. */
  function arrancar() {
    if (arrancado) return;
    arrancado = true;
    GESTOS.forEach(function (g) { window.removeEventListener(g, arrancar, true); });
    todas(function (r) { r.seguir(); });
  }
  GESTOS.forEach(function (g) { window.addEventListener(g, arrancar, { passive: true, capture: true }); });
  function cargada() { todas(function (r) { r.zona(); }); setTimeout(arrancar, ESPERA); }
  if (document.readyState === 'complete') cargada(); else window.addEventListener('load', cargada);
  if (document.fonts && document.fonts.ready) document.fonts.ready.then(function () { todas(function (r) { r.zona(); }); });
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { iniciar(document); }); else iniciar(document);
  /* Dentro de la vista previa del editor los elementos se vuelven a pintar: se arrancan los nuevos y se sueltan los quitados. */
  var marco = null;
  try { marco = window.frameElement; } catch (e) { marco = null; }
  if (marco) { arrancar(); setInterval(function () { todas(function (r) { r.colores(); }); }, 1000); }
  if (marco && window.MutationObserver) {
    new MutationObserver(function (lista) {
      for (var i = 0; i < lista.length; i++) {
        if (lista[i].type === 'attributes') { capa(lista[i].target); continue; }
        for (var j = 0; j < lista[i].addedNodes.length; j++) { var n = lista[i].addedNodes[j]; if (n.nodeType === 1 && !n.__digiCapaDe) iniciar(n); }
      }
      todas(function (r) { if (!r.raiz.isConnected) r.destruir(); });
    }).observe(document.documentElement, { childList: true, subtree: true, attributes: true, attributeFilter: ['data-digi-particulas'] });
  }
  window.digitalisimoRedNeuronal = { iniciar: iniciar };
  if (typeof module === 'object' && module.exports) module.exports = { opciones: opciones, pares: pares, cuadrado: cuadrado, rgb: rgb, iniciar: iniciar, instancias: instancias };
})();
