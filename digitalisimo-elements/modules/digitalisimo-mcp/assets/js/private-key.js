/*
 * «MCP de este sitio» → la opción privada (D-0070). «Crear clave privada para VS Code» pide una clave nueva por
 * admin-ajax (POST con nonce, sin caché); la clave queda sólo en una variable de este script, nunca en la página ni en
 * la consola. «Copiar clave» la pasa al portapapeles desde ese clic y la olvida. Si el portapapeles falla, se explica
 * y se ofrece crear otra; la clave nunca se muestra como respaldo. Sin portapapeles (http sin candado) no se pide
 * ninguna clave, para no dejar sin servicio la anterior.
 */
(function () {
	var box = document.querySelector('.digitalisimo-mcp-private');
	if (!box) {
		return;
	}
	var create = box.querySelector('.digitalisimo-mcp-private-create');
	var copy = box.querySelector('.digitalisimo-mcp-private-copy');
	var status = box.querySelector('.digitalisimo-mcp-private-status');
	var command = box.querySelector('.digitalisimo-mcp-private-command');
	var commandButton = box.querySelector('.digitalisimo-mcp-private-command-copy');
	var copyLabel = copy.textContent;
	var key = null;
	var busy = false;

	function msg(id) {
		return box.getAttribute('data-msg-' + id) || '';
	}
	function say(text) {
		status.textContent = text;
	}
	function canCopy() {
		return !!(window.isSecureContext && navigator.clipboard && typeof navigator.clipboard.writeText === 'function');
	}
	function forget() {
		key = null;
		copy.hidden = true;
		copy.disabled = false;
		copy.textContent = copyLabel;
	}

	create.addEventListener('click', function () {
		if (busy) {
			return;
		}
		forget();
		if (!canCopy()) {
			say(msg('insecure'));
			return;
		}
		busy = true;
		create.disabled = true;
		say(msg('working'));
		var body = new URLSearchParams();
		body.append('action', box.getAttribute('data-action'));
		body.append('_wpnonce', box.getAttribute('data-nonce'));
		fetch(box.getAttribute('data-url'), {
			method: 'POST',
			credentials: 'same-origin',
			cache: 'no-store',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: body.toString()
		})
			.then(function (response) {
				return response.json();
			})
			.then(
				function (json) {
					if (!json || true !== json.success || !json.data || 'string' !== typeof json.data.password || '' === json.data.password) {
						say((json && json.data && 'string' === typeof json.data.message && json.data.message) || msg('error'));
						return;
					}
					key = json.data.password;
					copy.hidden = false;
					say(msg('ready'));
				},
				function () {
					say(msg('error'));
				}
			)
			.then(function () {
				busy = false;
				create.disabled = false;
			});
	});

	copy.addEventListener('click', function () {
		if (null === key) {
			return;
		}
		var value = key;
		key = null;
		copy.disabled = true;
		var done;
		try {
			done = navigator.clipboard.writeText(value);
		} catch (e) {
			done = Promise.reject(e);
		}
		value = null;
		Promise.resolve(done).then(
			function () {
				copy.textContent = msg('done');
				say(msg('copied'));
			},
			function () {
				forget();
				say(msg('nocopy'));
			}
		);
	});

	if (command && commandButton) {
		commandButton.addEventListener('click', function () {
			if (!canCopy()) {
				return;
			}
			navigator.clipboard.writeText(command.textContent).then(function () {
				commandButton.textContent = 'Copiado';
			});
		});
	}
})();
