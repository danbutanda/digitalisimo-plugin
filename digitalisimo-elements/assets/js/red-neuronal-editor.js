/* Vista previa del editor: los contenedores y secciones se pintan sin pasar por PHP, así que este puente copia sus
   ajustes de «Partículas en el fondo» a los mismos data-* que escribe el servidor y arranca la capa. Sólo se carga
   dentro de la vista previa del editor. */
(function () {
  'use strict';
  var P = 'digitalisimo_particulas';
  function num(v, d, min, max) { if (v && typeof v === 'object') v = v.size; v = parseFloat(v); if (!isFinite(v)) v = d; return Math.min(max, Math.max(min, v)); }
  function f(v) { return String(Math.round(v * 100) / 100); }
  function aplicar(el, get) {
    var lista = ['puntos', 'puntos-movil', 'tamano', 'velocidad', 'opacidad', 'lineas', 'distancia', 'senales', 'cursor'];
    if (get(P) !== 'yes') {
      el.removeAttribute('data-digi-particulas');
      lista.forEach(function (k) { el.removeAttribute('data-digi-particulas-' + k); });
    } else {
      var lineas = get(P + '_lineas') !== '';
      var d = {
        puntos: String(Math.round(num(get(P + '_puntos'), 90, 10, 1200))), 'puntos-movil': String(Math.round(num(get(P + '_puntos_movil'), 40, 10, 1200))),
        tamano: f(num(get(P + '_tamano'), 2.5, 0.5, 12)), velocidad: f(num(get(P + '_velocidad'), 1, 0.1, 4)), opacidad: f(num(get(P + '_opacidad'), 0.8, 0.05, 1)),
        lineas: lineas ? '1' : '0', distancia: String(Math.round(num(get(P + '_distancia'), 120, 20, 400))),
        senales: lineas && get(P + '_senales') !== '' ? '1' : '0', cursor: get(P + '_cursor') !== '' ? '1' : '0'
      };
      lista.forEach(function (k) { el.setAttribute('data-digi-particulas-' + k, d[k]); });
      el.setAttribute('data-digi-particulas', lista.map(function (k) { return d[k]; }).join('|'));
    }
    if (window.digitalisimoRedNeuronal) window.digitalisimoRedNeuronal.iniciar(el);
  }
  function listo($scope) {
    var el = $scope && ($scope[0] || $scope), front = window.elementorFrontend;
    if (!el || !front || !front.config || !front.config.elements) return;
    var datos = front.config.elements.data[el.getAttribute('data-model-cid')];
    if (!datos) return;
    aplicar(el, function (k) { var v = datos.get ? datos.get(k) : datos[k]; return v == null ? undefined : v; });
  }
  function enganchar() { ['container', 'section'].forEach(function (t) { window.elementorFrontend.hooks.addAction('frontend/element_ready/' + t, listo); }); }
  if (window.elementorFrontend && window.elementorFrontend.hooks) enganchar(); else window.addEventListener('elementor/frontend/init', enganchar);
})();
