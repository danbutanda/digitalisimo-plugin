// plugin.digitalisimo.net con interruptor (paso 4 de D-0038, docs/ACTUALIZACIONES-PRIVADAS.md). «abierta» se comporta
// como el servicio de hoy (cada ruta al ZIP más reciente de su plugin; Hosting y lo desconocido, a la última Release);
// «cerrada» no lleva a GitHub ni a ningún ZIP desde ninguna ruta.
import assert from 'node:assert/strict';
import http from 'node:http';
import { createDescarga } from '../update-server/plugin-descarga.mjs';

const REPO = 'https://github.com/danbutanda/digitalisimo-plugin';
const TAG = 'v2026.12.03.600';
const registry = { tag: TAG, plugins: {}, themes: { 'digitalisimo-theme': { version: '1.0.3', url: `${REPO}/releases/download/${TAG}/digitalisimo-theme-1.0.3.zip` } } };
for (const slug of ['tools', 'elements', 'backups', 'seo', 'ia-tools', 'migration', 'store', 'security', 'hosting']) registry.plugins[`digitalisimo-${slug}`] = { version: '1.0.9', url: `${REPO}/releases/download/${TAG}/digitalisimo-${slug}-1.0.9.zip` };
const source = http.createServer((req, res) => { res.writeHead(200, { 'Content-Type': 'application/json' }); res.end(JSON.stringify(registry)); });
const listen = (server) => new Promise((done) => server.listen(0, '127.0.0.1', () => done(server.address().port)));
const registryUrl = `http://127.0.0.1:${await listen(source)}/digitalisimo-plugins.json`;

async function locations(mode) {
  const server = createDescarga({ mode, registryUrl, socks: '' });
  const port = await listen(server);
  const out = {};
  try {
    for (const path of ['/', '/tools', '/elements', '/backups', '/seo', '/ia-tools', '/migracion', '/tienda', '/seguridad', '/tema', '/hosting', '/cualquiera', '/elements.zip']) {
      const response = await fetch(`http://127.0.0.1:${port}${path}`, { redirect: 'manual' });
      assert.equal(response.status, 302, `${mode}: ${path} redirige`);
      out[path] = response.headers.get('location');
    }
    const robots = await fetch(`http://127.0.0.1:${port}/robots.txt`);
    assert.match(await robots.text(), /Disallow: \//, `${mode}: robots.txt no deja indexar`);
  } finally {
    server.close();
  }
  return out;
}

try {
  const open = await locations('abierta');
  assert.equal(open['/'], `${REPO}/releases/download/${TAG}/digitalisimo-tools-1.0.9.zip`, 'Abierta: «/» lleva al ZIP de Tools, como hoy');
  assert.equal(open['/tienda'], `${REPO}/releases/download/${TAG}/digitalisimo-store-1.0.9.zip`);
  assert.equal(open['/seguridad'], `${REPO}/releases/download/${TAG}/digitalisimo-security-1.0.9.zip`);
  assert.equal(open['/tema'], `${REPO}/releases/download/${TAG}/digitalisimo-theme-1.0.3.zip`);
  assert.equal(open['/hosting'], `${REPO}/releases/latest`, 'Abierta: Hosting nunca por este enlace');
  assert.equal(open['/cualquiera'], `${REPO}/releases/latest`);

  const closed = await locations('cerrada');
  for (const [path, location] of Object.entries(closed)) {
    assert.equal(location, 'https://digitalisimo.mx/', `Cerrada: ${path} lleva a digitalisimo.mx`);
    assert.ok(!/github|\.zip/i.test(location), `Cerrada: ${path} no lleva a GitHub ni a un ZIP`);
  }
  assert.throws(() => createDescarga({ mode: 'medio' }), /abierta|cerrada/, 'Sólo dos estados del interruptor');
  console.log('plugin.digitalisimo.net: abierta igual que hoy y cerrada sin descargas: bien.');
} finally {
  source.close();
}
