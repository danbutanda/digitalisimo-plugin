/*
 * Mi cuenta → Mis servicios: activar la renovación automática, cambiar la tarjeta o volver al pago con enlace.
 * La tarjeta se escribe en los campos seguros de Mercado Pago (MercadoPago.js v2, iframes de Mercado Pago): el número y
 * el código nunca pasan por la tienda. Al servidor sólo llega un token de un solo uso por cada suscripción del servicio
 * (una para el hosting y otra para el dominio si vencen en fechas distintas), con la clave pública y el nonce wp_rest.
 */
(function () {
	'use strict';
	var cfg = window.digitalisimoAutorenew || {};
	var form = document.getElementById('dh-card-form');
	if (!form || !cfg.rest) return;
	var mp = null, fields = null, brand = '', current = null;

	function say(el, text, bad) { if (!el) return; el.textContent = text || ''; el.style.color = bad ? '#b32d2e' : ''; }

	function post(data) {
		return fetch(cfg.rest, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.nonce }, body: JSON.stringify(data) })
			.then(function (r) { return r.json().catch(function () { return { ok: false, message: 'Respuesta inesperada (' + r.status + ').' }; }); });
	}

	function mount() {
		if (fields) return true;
		if (!window.MercadoPago || !cfg.publicKey) { say(form.querySelector('.dh-form-msg'), 'No se pudo cargar el formulario de Mercado Pago. Recarga la página.', true); return false; }
		mp = new window.MercadoPago(cfg.publicKey, { locale: 'es-MX' });
		var number = mp.fields.create('cardNumber', { placeholder: '1234 1234 1234 1234' }).mount('dh-card-number');
		mp.fields.create('expirationDate', { placeholder: 'MM/AA' }).mount('dh-card-exp');
		mp.fields.create('securityCode', { placeholder: '123' }).mount('dh-card-cvv');
		number.on('binChange', function (e) {
			if (!e || !e.bin) { brand = ''; return; }
			mp.getPaymentMethods({ bin: e.bin }).then(function (r) { brand = r && r.results && r.results[0] ? r.results[0].id : ''; }).catch(function () { brand = ''; });
		});
		fields = true;
		return true;
	}

	document.addEventListener('click', function (e) {
		var open = e.target.closest('.dh-open');
		var cancel = e.target.closest('.dh-cancel');
		var close = e.target.closest('.dh-close');
		if (close) { form.hidden = true; current = null; return; }
		if (open) {
			var box = open.closest('.dh-svc');
			// Un botón puede pedir sólo algunas partes (p. ej. el dominio que faltó en un alta parcial).
			current = { box: box, op: open.getAttribute('data-op'), service: box.getAttribute('data-service'), parts: (open.getAttribute('data-parts') || box.getAttribute('data-parts') || 'main').split(',').filter(Boolean) };
			box.appendChild(form);
			form.hidden = false;
			say(form.querySelector('.dh-form-msg'), '');
			if (cfg.charger !== 'wc') mount();
			return;
		}
		if (cancel) {
			var b = cancel.closest('.dh-svc');
			if (!window.confirm(cfg.confirmCancel)) return;
			var data = { op: 'cancel', service: b.getAttribute('data-service') };
			// Sitio en revisión (¿una copia?): cancelar aquí cancela la suscripción real; se pide una segunda confirmación.
			if (cfg.moved) { if (!window.confirm(cfg.confirmCancelMoved)) return; data.confirm_moved = 1; }
			cancel.disabled = true;
			post(data).then(function (r) {
				say(b.querySelector('.dh-msg'), r.message, !r.ok);
				if (r.ok) setTimeout(function () { window.location.reload(); }, 1500); else cancel.disabled = false;
			});
		}
	});

	form.addEventListener('submit', function (e) {
		e.preventDefault();
		// Con una pasarela de WooCommerce: la tarjeta guardada elegida sirve para todas las partes del servicio.
		if (cfg.charger === 'wc') {
			if (!current) return;
			var sel = document.getElementById('dh-wc-token');
			var wmsg = form.querySelector('.dh-form-msg');
			if (!sel || !sel.value) { say(wmsg, 'Elige una tarjeta.', true); return; }
			var wtokens = {};
			current.parts.forEach(function (part) { wtokens[part] = sel.value; });
			post({ op: current.op, service: current.service, tokens: wtokens }).then(function (r) {
				say(wmsg, r.message, !r.ok);
				if (r.ok) setTimeout(function () { window.location.reload(); }, 1500);
			});
			return;
		}
		if (!current || !mount()) return;
		var msg = form.querySelector('.dh-form-msg');
		var holder = (document.getElementById('dh-holder').value || '').trim();
		if (!holder) { say(msg, 'Escribe el nombre como aparece en la tarjeta.', true); return; }
		var btn = form.querySelector('button[type=submit]');
		btn.disabled = true;
		say(msg, 'Autorizando con Mercado Pago…');
		// Un token por suscripción (cada token sirve una sola vez).
		var tokens = {};
		var chain = Promise.resolve();
		current.parts.forEach(function (part) {
			chain = chain.then(function () { return mp.fields.createCardToken({ cardholderName: holder }).then(function (t) { tokens[part] = t.id; }); });
		});
		chain.then(function () { return post({ op: current.op, service: current.service, tokens: tokens, brand: brand }); })
			.then(function (r) {
				say(msg, r.message, !r.ok);
				btn.disabled = false;
				if (r.ok) setTimeout(function () { window.location.reload(); }, 1500);
			})
			.catch(function () { btn.disabled = false; say(msg, 'Revisa los datos de la tarjeta e inténtalo otra vez.', true); });
	});
})();
