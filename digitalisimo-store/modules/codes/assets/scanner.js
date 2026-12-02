/**
 * Escáner de códigos de DIGITALÍSIMO Tienda (shortcode [digitalisimo_escaner_codigos]). Escrito por DIGITALÍSIMO, sin
 * dependencias:
 * - un lector que escribe como teclado se reconoce aunque el cursor no esté en la casilla: teclas muy seguidas
 *   (menos de 50 ms entre una y otra) que terminan en Enter;
 * - con la cámara, si el navegador sabe leer códigos (BarcodeDetector, por ejemplo Chrome en Android);
 * - cada resultado se dice en voz para lectores de pantalla (role="status").
 */
(function () {
  'use strict';
  var config = window.digitalisimoStoreScanner || {};
  var labels = config.labels || {};

  function text(tag, value, className) {
    var el = document.createElement(tag);
    if (className) el.className = className;
    el.textContent = value;
    return el;
  }

  function show(box, data, ok) {
    box.innerHTML = '';
    box.appendChild(text('p', data.message || '', ok ? 'digitalisimo-store-scanner-ok' : 'digitalisimo-store-scanner-error'));
    var order = data.order;
    if (!order) return;
    var list = document.createElement('ul');
    list.appendChild(text('li', 'Pedido #' + order.number + ' · ' + order.status_label + (order.paid ? '' : ' · SIN PAGAR')));
    if (order.customer) list.appendChild(text('li', 'Cliente: ' + order.customer));
    list.appendChild(text('li', 'Entrada: ' + order.checked_in));
    list.appendChild(text('li', 'Total: ' + order.total));
    (order.items || []).forEach(function (item) { list.appendChild(text('li', item.quantity + ' × ' + item.name)); });
    box.appendChild(list);
  }

  function setup(root) {
    var form = root.querySelector('form');
    var input = form.querySelector('[name="code"]');
    var action = form.querySelector('[name="action"]');
    var box = root.querySelector('.digitalisimo-store-scanner-result');
    var busy = false;

    function send(code) {
      code = String(code || '').trim();
      if (!code) { show(box, { message: labels.empty }, false); input.focus(); return; }
      if (busy) return;
      busy = true;
      box.textContent = labels.working || '';
      fetch(config.url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': config.nonce },
        body: JSON.stringify({ code: code, action: action.value })
      }).then(function (r) { return r.json(); }).then(function (data) {
        show(box, data, !!data.ok);
      }).catch(function () {
        show(box, { message: labels.error }, false);
      }).then(function () {
        busy = false;
        input.value = '';
        input.focus();
      });
    }

    form.addEventListener('submit', function (event) { event.preventDefault(); send(input.value); });

    // Lector que escribe como teclado, con el cursor en otro lado de la página.
    var buffer = '';
    var last = 0;
    document.addEventListener('keydown', function (event) {
      var target = event.target;
      if (target === input || (target && /^(INPUT|TEXTAREA|SELECT)$/.test(target.tagName))) return;
      var now = Date.now();
      if (now - last > 50) buffer = '';
      last = now;
      if (event.key === 'Enter') {
        if (buffer.length >= 4) { event.preventDefault(); send(buffer); }
        buffer = '';
      } else if (event.key && event.key.length === 1) {
        buffer += event.key;
      }
    });

    // Cámara (sólo si el navegador sabe leer códigos).
    var cameraButton = form.querySelector('[data-camera]');
    var video = root.querySelector('[data-video]');
    if (!('BarcodeDetector' in window) || !navigator.mediaDevices) return;
    cameraButton.hidden = false;
    cameraButton.addEventListener('click', function () {
      var detector = new window.BarcodeDetector({ formats: ['qr_code', 'code_128'] });
      navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } }).then(function (stream) {
        video.srcObject = stream;
        video.hidden = false;
        video.play();
        box.textContent = labels.camera || '';
        var stop = function () { stream.getTracks().forEach(function (t) { t.stop(); }); video.hidden = true; };
        var tick = function () {
          detector.detect(video).then(function (codes) {
            if (codes && codes.length) { stop(); send(codes[0].rawValue); return; }
            requestAnimationFrame(tick);
          }).catch(function () { requestAnimationFrame(tick); });
        };
        tick();
      }).catch(function () { show(box, { message: labels.noCamera }, false); });
    });
  }

  document.querySelectorAll('[data-digitalisimo-scanner]').forEach(setup);
})();
