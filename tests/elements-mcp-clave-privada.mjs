// La opción privada del MCP (D-0070), lado del navegador: assets/js/private-key.js con un DOM mínimo.
//   J1  «Crear clave privada para VS Code» pide la clave por POST con el nonce y sin caché; la clave no se copia sola ni
//       se pinta: aparece «Copiar clave»; al pulsarlo va al portapapeles, el botón dice «Copiada» y la clave se olvida;
//   J2  la clave nunca está en el DOM, la consola ni una variable global; volver a crear da otra;
//   J3  sin contexto seguro (http) o sin portapapeles no se pide ninguna clave (la anterior sigue sirviendo) y se dice;
//   J4  si el portapapeles falla, se explica en llano y se ofrece crear otra; la clave nunca se muestra como respaldo;
//   J5  un error del servidor se dice con su texto; una respuesta que no es JSON, con el texto genérico;
//   J6  «Copiar el comando» copia el comando (no una clave); J7 el código no usa consola, almacenamiento ni HTML.
// Uso: node tests/elements-mcp-clave-privada.mjs
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import { createDocument, response, sleep } from './elements-woo-be/dom.mjs';

const SOURCE = readFileSync(new URL('../digitalisimo-elements/modules/digitalisimo-mcp/assets/js/private-key.js', import.meta.url), 'utf8');
const MSG = { working: 'Creando tu clave…', ready: 'Lista. Pulsa «Copiar clave».', copied: 'Copiada. Haz el paso 2.', done: 'Copiada', nocopy: 'No se pudo copiar.', insecure: 'Entra con https.', error: 'No se pudo crear.' };
const HTML = '<div class="digitalisimo-mcp-private" data-url="https://tienda.test/wp-admin/admin-ajax.php" data-action="digitalisimo_elements_mcp_private_key" data-nonce="n0nce"'
  + Object.entries(MSG).map(([k, v]) => ` data-msg-${k}="${v}"`).join('')
  + '><p><button type="button" class="digitalisimo-mcp-private-create">Crear clave privada para VS Code</button> <button type="button" class="digitalisimo-mcp-private-copy" hidden>Copiar clave</button> <span class="digitalisimo-mcp-private-status" role="status"></span></p>'
  + '<pre class="digitalisimo-mcp-private-command"><code>wp-clave-guardar tienda.test ana</code></pre><p><button type="button" class="digitalisimo-mcp-private-command-copy">Copiar el comando</button></p></div>';

let n = 0;
function page({ secure = true, clipboard = 'ok', reply = null } = {}) {
  const doc = createDocument();
  doc.body.innerHTML = HTML;
  const calls = [];
  const copied = [];
  const logs = [];
  const keys = [];
  const spy = (kind) => (...a) => logs.push([kind, ...a]);
  const ctx = {
    document: doc, Promise, JSON, String, Object, URLSearchParams, setTimeout,
    console: { log: spy('log'), info: spy('info'), warn: spy('warn'), error: spy('error'), debug: spy('debug') },
    isSecureContext: secure,
    navigator: clipboard === 'none' ? {} : {
      clipboard: { writeText: (t) => { copied.push(t); if (clipboard === 'throw') throw new Error('NotAllowedError'); return clipboard === 'fail' ? Promise.reject(new Error('NotAllowedError')) : Promise.resolve(); } },
    },
    fetch: (url, init = {}) => {
      calls.push({ url, init, body: Object.fromEntries(new URLSearchParams(init.body)) });
      if (reply) return Promise.resolve(reply(calls.length));
      const key = 'ClaveSecreta' + (++n) + 'AbCdEfGhIjKl';
      keys.push(key);
      return Promise.resolve(response(200, { success: true, data: { password: key } }));
    },
  };
  ctx.window = ctx;
  const before = new Set(Object.keys(ctx));
  vm.runInNewContext(SOURCE, ctx);
  const q = (s) => doc.querySelector(s);
  const html = () => doc.documentElement ? doc.documentElement.outerHTML : doc.body.outerHTML;
  return { doc, ctx, calls, copied, logs, keys, before, q, html, status: () => q('.digitalisimo-mcp-private-status').textContent, create: () => q('.digitalisimo-mcp-private-create'), copy: () => q('.digitalisimo-mcp-private-copy') };
}
const settle = async () => { for (let i = 0; i < 6; i++) await sleep(0); };
const leaks = (p, key) => {
  assert.ok(p.html().includes('wp-clave-guardar') && !p.html().includes(key), 'la clave no queda en el DOM');
  assert.deepEqual(p.logs, [], 'nada en la consola');
  assert.deepEqual(Object.keys(p.ctx).filter((k) => !p.before.has(k)), [], 'ninguna variable global nueva');
  assert.ok(!Object.values(p.ctx).some((v) => typeof v === 'string' && v.includes(key)), 'ningún global guarda la clave');
};

// J1 y J2. Crear y después copiar.
{
  const p = page();
  assert.equal(p.copy().hidden, true, '«Copiar clave» oculto al principio');
  p.create().click();
  assert.equal(p.status(), MSG.working, 'mientras tanto, «creando»');
  await settle();
  assert.equal(p.calls.length, 1);
  const { url, init, body } = p.calls[0];
  assert.equal(url, 'https://tienda.test/wp-admin/admin-ajax.php');
  assert.equal(init.method, 'POST');
  assert.equal(init.credentials, 'same-origin');
  assert.equal(init.cache, 'no-store');
  assert.deepEqual(body, { action: 'digitalisimo_elements_mcp_private_key', _wpnonce: 'n0nce' });
  assert.deepEqual(p.copied, [], 'crear no copia nada todavía');
  assert.equal(p.copy().hidden, false, 'aparece «Copiar clave»');
  assert.equal(p.status(), MSG.ready);
  leaks(p, p.keys[0]);
  p.copy().click();
  await settle();
  assert.deepEqual(p.copied, [p.keys[0]], 'la clave va al portapapeles desde el clic de «Copiar clave»');
  assert.equal(p.copy().textContent, 'Copiada', 'el botón dice «Copiada»');
  assert.equal(p.status(), MSG.copied);
  leaks(p, p.keys[0]);
  p.copy().click();
  await settle();
  assert.deepEqual(p.copied, [p.keys[0]], 'copiada una vez, la clave se olvida: otro clic no copia nada');
  // Volver a crear da otra (el servidor borra la anterior) y «Copiar clave» vuelve a su texto.
  p.create().click();
  await settle();
  assert.equal(p.calls.length, 2);
  assert.notEqual(p.keys[0], p.keys[1]);
  assert.equal(p.copy().textContent, 'Copiar clave');
  p.copy().click();
  await settle();
  assert.deepEqual(p.copied, p.keys);
  leaks(p, p.keys[1]);
}

// J3. Sin contexto seguro (http) o sin portapapeles: no se pide ninguna clave y se dice por qué.
for (const opts of [{ secure: false }, { clipboard: 'none' }]) {
  const p = page(opts);
  p.create().click();
  await settle();
  assert.equal(p.calls.length, 0, 'sin portapapeles no se crea ninguna clave');
  assert.equal(p.status(), MSG.insecure);
  assert.equal(p.copy().hidden, true);
  assert.deepEqual(p.copied, []);
}

// J4. El portapapeles falla (rechaza o lanza): aviso en llano, la clave se olvida y nunca se muestra.
for (const clipboard of ['fail', 'throw']) {
  const p = page({ clipboard });
  p.create().click();
  await settle();
  p.copy().click();
  await settle();
  assert.equal(p.status(), MSG.nocopy);
  assert.equal(p.copy().hidden, true, 'se oculta «Copiar clave»: hay que crear otra');
  assert.equal(p.create().disabled, false, '«Crear clave privada» vuelve a servir');
  leaks(p, p.keys[p.keys.length - 1]);
}

// J5. Un error del servidor (nonce caducado, sin permiso) se dice con su texto; nada al portapapeles.
{
  const p = page({ reply: () => response(403, { success: false, data: { code: 'nonce', message: 'La página caducó. Recárgala y vuelve a pulsar el botón.' } }) });
  p.create().click();
  await settle();
  assert.equal(p.status(), 'La página caducó. Recárgala y vuelve a pulsar el botón.');
  assert.equal(p.copy().hidden, true);
  assert.deepEqual(p.copied, []);
}
{
  const p = page({ reply: () => response(500, '<html>error</html>') });
  p.create().click();
  await settle();
  assert.equal(p.status(), MSG.error, 'una respuesta que no es JSON también se explica');
  assert.equal(p.create().disabled, false);
  assert.deepEqual(p.copied, []);
}

// J6. «Copiar el comando» copia el comando (no una clave).
{
  const p = page();
  p.q('.digitalisimo-mcp-private-command-copy').click();
  await settle();
  assert.deepEqual(p.copied, ['wp-clave-guardar tienda.test ana']);
  assert.equal(p.calls.length, 0);
}

// J7. En el código: sin consola, almacenamiento, HTML ni value; y sin la palabra del motor (marca propia).
assert.ok(!/console\.|localStorage|sessionStorage|innerHTML|outerHTML|\.value\s*=|textarea/i.test(SOURCE), 'el script no usa consola, almacenamiento ni escribe HTML');
assert.ok(!/elementor/i.test(SOURCE), 'el script no nombra el motor');

console.log('MCP, clave privada (navegador): ok');
