// Servidor de actualizaciones privado (D-0038, docs/ACTUALIZACIONES-PRIVADAS.md): sólo atiende a los WordPress del
// hosting y nunca expone el token de GitHub. Se prueba con un GitHub simulado (repositorio privado: sin token, 404) y un
// WordPress simulado que responde el reto, todo en 127.0.0.1; las IP de los sitios llegan por X-Forwarded-For desde un
// proxy de confianza (127.0.0.1), como detrás del proxy del servidor real.
//  1. Una IP fuera de ALLOWED_IPS recibe 404 sin firma, también con una clave válida.
//  2. Registro: dominio de la lista o pedido desde AUTO_REGISTER_IPS, y el WordPress del dominio responde el reto;
//     un dominio ajeno, un reto que no responde el sitio o un dominio revocado → 403.
//  3. Con clave: el índice y los ZIP (de la última Release y de una anterior) idénticos byte a byte a los de la Release,
//     con el mismo CRC de cada entrada; la segunda descarga sale de la caché.
//  4. Clave equivocada, de otro dominio, rotada o revocada → 403 con el motivo; restaurada → vuelve a servir.
//  5. El token de GitHub sólo viaja a la API (nunca a la redirección de descarga), y ni el token ni las claves ni el
//     token del reto aparecen en respuestas, registros ni en sitios.json (que guarda el SHA-256).
//  6. La IP real sólo se toma de X-Forwarded-For si el socket es un proxy de confianza; IP permitidas y proxies no se
//     pueden solapar.
import assert from 'node:assert/strict';
import { createHash, createHmac } from 'node:crypto';
import { existsSync, mkdirSync, mkdtempSync, readFileSync, readdirSync, rmSync, statSync, writeFileSync } from 'node:fs';
import http from 'node:http';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { deflateRawSync } from 'node:zlib';
import { createUpdateServer, prepareConfig } from '../update-server/server.mjs';
import { verifyChallenge } from '../update-server/lib/challenge.mjs';
import { report } from '../update-server/admin.mjs';
import { clientIp, isPublicIp, parseCidrList } from '../update-server/lib/net.mjs';
import { issueManual, issueOperator, setRevoked } from '../update-server/lib/sites.mjs';

const REPO = 'danbutanda/digitalisimo-plugin';
const TOKEN = 'github_pat_SOLOLECTURA_de_prueba_0123456789abcdef';
const PROD = '199.85.208.102';
const VM = '199.85.208.103';
const OFFICE = '203.0.113.7';
const OUTSIDER = '8.8.8.8';
const EXTRA = '198.51.100.30';

// ── ZIP real (deflate) con su CRC por entrada ──────────────────────────────────────────────────────────────────────
const CRC_TABLE = Array.from({ length: 256 }, (_, n) => { let c = n; for (let k = 0; k < 8; k++) c = c & 1 ? 0xedb88320 ^ (c >>> 1) : c >>> 1; return c >>> 0; });
const crc32 = (buffer) => { let c = 0xffffffff; for (const byte of buffer) c = CRC_TABLE[(c ^ byte) & 0xff] ^ (c >>> 8); return (c ^ 0xffffffff) >>> 0; };
function makeZip(files) {
  const locals = []; const centrals = []; let offset = 0;
  for (const [name, text] of Object.entries(files)) {
    const data = Buffer.from(text); const packed = deflateRawSync(data); const crc = crc32(data); const fname = Buffer.from(name);
    const local = Buffer.alloc(30); local.writeUInt32LE(0x04034b50, 0); local.writeUInt16LE(20, 4); local.writeUInt16LE(8, 8); local.writeUInt32LE(crc, 14); local.writeUInt32LE(packed.length, 18); local.writeUInt32LE(data.length, 22); local.writeUInt16LE(fname.length, 26);
    const central = Buffer.alloc(46); central.writeUInt32LE(0x02014b50, 0); central.writeUInt16LE(20, 4); central.writeUInt16LE(20, 6); central.writeUInt16LE(8, 10); central.writeUInt32LE(crc, 16); central.writeUInt32LE(packed.length, 20); central.writeUInt32LE(data.length, 24); central.writeUInt16LE(fname.length, 28); central.writeUInt32LE(offset, 42);
    locals.push(local, fname, packed); centrals.push(central, fname); offset += 30 + fname.length + packed.length;
  }
  const cd = Buffer.concat(centrals); const end = Buffer.alloc(22); end.writeUInt32LE(0x06054b50, 0); end.writeUInt16LE(centrals.length / 2, 8); end.writeUInt16LE(centrals.length / 2, 10); end.writeUInt32LE(cd.length, 12); end.writeUInt32LE(offset, 16);
  return Buffer.concat([...locals, cd, end]);
}
/** CRC de cada entrada según el directorio central, y comprobación de que coincide con los datos descomprimidos. */
function zipCrcs(buffer) {
  const end = buffer.lastIndexOf(Buffer.from([0x50, 0x4b, 0x05, 0x06]));
  assert.ok(end > 0, 'El ZIP servido debe tener directorio central');
  const count = buffer.readUInt16LE(end + 10); let pos = buffer.readUInt32LE(end + 16); const out = {};
  for (let i = 0; i < count; i++) {
    const len = buffer.readUInt16LE(pos + 28); const extra = buffer.readUInt16LE(pos + 30); const comment = buffer.readUInt16LE(pos + 32);
    out[buffer.subarray(pos + 46, pos + 46 + len).toString()] = buffer.readUInt32LE(pos + 16); pos += 46 + len + extra + comment;
  }
  return out;
}
const sha = (buffer) => createHash('sha256').update(buffer).digest('hex');

// ── Releases simuladas ─────────────────────────────────────────────────────────────────────────────────────────────
const NEW_TAG = 'v2026.12.03.600';
const OLD_TAG = 'v2026.12.01.500';
const toolsNew = makeZip({ 'digitalisimo-tools/digitalisimo-tools.php': '<?php /* Version: 1.0.56 */', 'digitalisimo-tools/readme.txt': 'nuevo '.repeat(5000) });
const toolsOld = makeZip({ 'digitalisimo-tools/digitalisimo-tools.php': '<?php /* Version: 1.0.55 */' });
const hostingZip = makeZip({ 'digitalisimo-hosting/digitalisimo-hosting.php': '<?php /* privado */' });
const entry = (tag, slug, version) => ({ version, file: `${slug}-${version}.zip`, url: `https://github.com/${REPO}/releases/download/${tag}/${slug}-${version}.zip` });
const manifest = Buffer.from(JSON.stringify({ tag: NEW_TAG, release_url: `https://github.com/${REPO}/releases/tag/${NEW_TAG}`, plugins: { 'digitalisimo-tools': entry(NEW_TAG, 'digitalisimo-tools', '1.0.56'), 'digitalisimo-hosting': entry(NEW_TAG, 'digitalisimo-hosting', '1.0.45') }, themes: {} }, null, 2) + '\n');
// Release a medio subir (el workflow aún sube sus archivos): su índice nombra un ZIP que todavía no está.
const HALF_TAG = 'v2026.12.04.700';
const halfManifest = Buffer.from(JSON.stringify({ tag: HALF_TAG, plugins: { 'digitalisimo-tools': entry(HALF_TAG, 'digitalisimo-tools', '1.0.57') }, themes: {} }) + '\n');
const BLOBS = { 1: manifest, 2: toolsNew, 3: toolsOld, 4: hostingZip, 5: halfManifest };
const asset = (id, name) => ({ id, name, size: BLOBS[id].length, digest: `sha256:${sha(BLOBS[id])}`, url: `https://api.github.com/repos/${REPO}/releases/assets/${id}`, browser_download_url: `https://github.com/${REPO}/releases/download/x/${name}`, uploader: { login: 'quien-subio' } });
const RELEASES = {
  [NEW_TAG]: { tag_name: NEW_TAG, name: NEW_TAG, body: 'Notas', draft: false, prerelease: false, assets: [asset(1, 'digitalisimo-plugins.json'), asset(2, 'digitalisimo-tools-1.0.56.zip'), asset(4, 'digitalisimo-hosting-1.0.45.zip')], author: { login: 'x' } },
  [HALF_TAG]: { tag_name: HALF_TAG, name: HALF_TAG, body: '', draft: false, prerelease: false, assets: [asset(5, 'digitalisimo-plugins.json')] },
  [OLD_TAG]: { tag_name: OLD_TAG, name: OLD_TAG, body: 'Antes', draft: false, prerelease: false, assets: [asset(3, 'digitalisimo-tools-1.0.55.zip')] },
};

let latestTag = NEW_TAG;
const ghLog = [];
const github = http.createServer((req, res) => {
  const url = new URL(req.url, 'http://x');
  ghLog.push({ path: url.pathname, auth: req.headers.authorization || '' });
  if (url.pathname.startsWith('/blob/')) {
    // Almacenamiento al que GitHub redirige: firmado en la URL, sin token.
    const blob = BLOBS[url.pathname.split('/').pop()];
    if (!blob || url.searchParams.get('firma') !== 'ok') { res.writeHead(403); return res.end(); }
    res.writeHead(200, { 'Content-Type': 'application/octet-stream', 'Content-Length': blob.length });
    return res.end(blob);
  }
  // Repositorio privado: sin el token, GitHub responde 404.
  if (req.headers.authorization !== `Bearer ${TOKEN}`) { res.writeHead(404); return res.end('{"message":"Not Found"}'); }
  const send = (body) => { res.writeHead(200, { 'Content-Type': 'application/json' }); res.end(JSON.stringify(body)); };
  if (url.pathname === `/repos/${REPO}/releases/latest`) return send(RELEASES[latestTag]);
  let m = url.pathname.match(new RegExp(`^/repos/${REPO}/releases/tags/(.+)$`));
  if (m) { if (!RELEASES[m[1]]) { res.writeHead(404); return res.end('{}'); } return send(RELEASES[m[1]]); }
  if (url.pathname === `/repos/${REPO}/releases`) return send([...(latestTag !== NEW_TAG ? [RELEASES[latestTag]] : []), RELEASES[NEW_TAG], RELEASES[OLD_TAG], { tag_name: 'v2026.12.09.999', draft: true, assets: [] }]);
  m = url.pathname.match(new RegExp(`^/repos/${REPO}/releases/assets/(\\d+)$`));
  if (m && req.headers.accept === 'application/octet-stream') { res.writeHead(302, { Location: `http://127.0.0.1:${github.address().port}/blob/${m[1]}?firma=ok` }); return res.end(); }
  res.writeHead(404); res.end();
});

// ── WordPress simulados para el reto: responden HMAC(N, token) sólo si tienen un registro pendiente ────────────────
const pending = new Map();
const challengeHits = [];
const sites = http.createServer((req, res) => {
  const url = new URL(req.url, 'http://x');
  const host = String(req.headers.host || '').toLowerCase();
  const nonce = url.searchParams.get('digitalisimo_update_challenge') || '';
  challengeHits.push(host + url.pathname);
  const token = pending.get(host + url.pathname.replace(/\/$/, ''));
  if (!token || !/^[a-f0-9]{64}$/.test(nonce)) { res.writeHead(200, { 'Content-Type': 'text/html' }); return res.end('<html>Inicio</html>'); }
  res.writeHead(200, { 'Content-Type': 'text/plain' });
  res.end(createHmac('sha256', token).update(nonce).digest('hex'));
});

const listen = (server) => new Promise((done) => server.listen(0, '127.0.0.1', done));
await listen(github); await listen(sites);

const data = mkdtempSync(join(tmpdir(), 'digi-actualizaciones-'));
writeFileSync(join(data, 'dominios.txt'), '# Lista del hosting\ncliente-lista.test\nwww.otro-cliente.test\n*.digitalisimo.website\npendiente.test\n');
const lines = [];
const update = await createUpdateServer({
  host: '127.0.0.1', port: 0, dataDir: data, repo: REPO, githubApi: `http://127.0.0.1:${github.address().port}`, token: TOKEN,
  allowedIps: `${PROD}/32, ${VM}, ${OFFICE}/32, ${EXTRA}/32`, autoRegisterIps: `${PROD}/32,${VM}/32`, trustedProxies: '127.0.0.1/32',
  domainsFile: join(data, 'dominios.txt'), revokedFile: join(data, 'revocados.txt'), pollSeconds: 0, reloadInterval: 0, registerPerIp: 8,
  latestTtlMs: 0, listTtlMs: 0, logFile: join(data, 'accesos.log'), logMaxBytes: 6000,
  testChallengeOrigin: `http://127.0.0.1:${sites.address().port}`,
}, { log: (line) => lines.push(line) });
const base = `http://127.0.0.1:${update.port}`;

async function call(path, { ip = PROD, domain, key, method = 'GET', body, forwarded, operator } = {}) {
  const headers = { 'X-Forwarded-For': forwarded ?? ip };
  if (operator !== undefined) headers['X-Digitalisimo-Operator'] = operator;
  if (domain) headers['X-Digitalisimo-Site'] = domain;
  if (key) headers.Authorization = `Bearer ${key}`;
  if (body) headers['Content-Type'] = 'application/json';
  headers['X-Digitalisimo-Source'] = '1.0.0';
  const response = await fetch(base + path, { method, headers, body: body ? JSON.stringify(body) : undefined });
  const buffer = Buffer.from(await response.arrayBuffer());
  return { status: response.status, signed: response.headers.get('x-digitalisimo-update-server') === '1', reason: response.headers.get('x-digitalisimo-reason'), headers: response.headers, buffer, text: buffer.toString('utf8') };
}
async function registerSite(domain, { ip = PROD, answer = true, path = '' } = {}) {
  const token = 'T' + createHash('sha256').update(domain + Math.random()).digest('hex').slice(0, 47);
  if (answer) pending.set(domain + path, token);
  const result = await call('/v1/register', { ip, method: 'POST', body: { domain, path, token } });
  pending.delete(domain + path);
  return { ...result, token, key: result.status === 200 ? JSON.parse(result.text).key : '' };
}
const MANIFEST = '/v1/gh/releases/latest/download/digitalisimo-plugins.json';
const secrets = [TOKEN];

try {
  // 1. Fuera de la lista de IP: 404 sin firma en todo.
  for (const path of [MANIFEST, '/v1/salud', '/', '/v1/gh/api/releases?per_page=50']) {
    const r = await call(path, { ip: OUTSIDER });
    assert.equal(r.status, 404, `Una IP ajena recibe 404 en ${path}`);
    assert.equal(r.signed, false, `Ante una IP ajena el servidor no se identifica (${path})`);
  }
  const outsiderRegister = await registerSite('cliente-lista.test', { ip: OUTSIDER });
  assert.equal(outsiderRegister.status, 404, 'Una IP ajena no puede registrarse ni con un dominio de la lista');
  assert.ok(!challengeHits.length, 'Ante una IP ajena ni siquiera se consulta el sitio');

  // Salud desde una IP permitida (lo usa la guía de despliegue).
  const health = await call('/v1/salud', { ip: OFFICE });
  assert.equal(health.status, 200); assert.equal(JSON.parse(health.text).release, NEW_TAG, 'La salud dice la última Release');
  assert.equal(JSON.parse(health.text).ip, OFFICE, 'La salud dice la IP que vio (diagnóstico del despliegue)');

  // 2. Sin clave → 403 «key», firmado (el sitio sabe que debe registrarse).
  const noKey = await call(MANIFEST);
  assert.deepEqual([noKey.status, noKey.signed, noKey.reason], [403, true, 'key'], 'Sin clave: 403 firmado con motivo «key»');

  // Registro automático desde un servidor del hosting (dominio fuera de la lista).
  const auto = await registerSite('sitio-nuevo.test', { ip: PROD });
  assert.equal(auto.status, 200, 'Un WordPress del servidor del hosting se registra solo aunque su dominio aún no esté en la lista');
  assert.match(auto.key, /^[A-Za-z0-9_-]{43}$/, 'La clave es aleatoria de 256 bits');
  assert.ok(challengeHits.includes('sitio-nuevo.test/'), 'El registro consulta el reto en el propio dominio');
  secrets.push(auto.key, auto.token);

  // Dominio de la lista desde la oficina (IP permitida, sin registro automático): vale; uno fuera de la lista, no.
  const listed = await registerSite('www.cliente-lista.test', { ip: OFFICE });
  assert.equal(listed.status, 200, 'Un dominio de la lista (con o sin www) se registra desde una IP permitida');
  assert.equal(JSON.parse(listed.text).domain, 'cliente-lista.test', 'La identidad del sitio no lleva www.');
  secrets.push(listed.key, listed.token);
  const wildcard = await registerSite('cliente9.digitalisimo.website', { ip: OFFICE });
  assert.equal(wildcard.status, 200, 'Los comodines de la lista (*.digitalisimo.website) valen');
  const notListed = await registerSite('ajeno.test', { ip: OFFICE });
  assert.deepEqual([notListed.status, notListed.reason], [403, 'domain'], 'Desde una IP sin registro automático, un dominio fuera de la lista no se registra');

  // Reto no respondido: alguien pide la clave de un dominio cuyo WordPress no inició el registro.
  const hijack = await registerSite('victima.test', { ip: PROD, answer: false });
  assert.deepEqual([hijack.status, hijack.reason], [403, 'challenge'], 'Sin la respuesta del WordPress del dominio no hay clave');
  for (const bad of [{ domain: '127.0.0.1', token: 'x'.repeat(40) }, { domain: 'localhost', token: 'x'.repeat(40) }, { domain: 'ok.test', token: 'corto' }, { domain: 'a/b.test', token: 'x'.repeat(40) }]) {
    const r = await call('/v1/register', { method: 'POST', body: bad });
    assert.equal(r.status, 400, `Registro rechazado por datos inválidos: ${JSON.stringify(bad)}`);
  }

  // 3. Con clave: índice y ZIP idénticos a la Release.
  const m1 = await call(MANIFEST, { domain: 'sitio-nuevo.test', key: auto.key });
  assert.deepEqual([m1.status, m1.signed], [200, true], 'Con clave, el índice se sirve firmado');
  assert.ok(m1.buffer.equals(manifest), 'El índice es byte a byte el de la Release');
  const zipPath = `/v1/gh/releases/download/${NEW_TAG}/digitalisimo-tools-1.0.56.zip`;
  const z1 = await call(zipPath, { domain: 'www.cliente-lista.test', key: listed.key, ip: OFFICE });
  assert.equal(z1.status, 200, 'Con clave, el ZIP de la Release se sirve');
  assert.equal(z1.headers.get('content-type'), 'application/zip');
  assert.equal(Number(z1.headers.get('content-length')), toolsNew.length, 'Con su tamaño');
  assert.equal(sha(z1.buffer), sha(toolsNew), 'El ZIP servido es idéntico byte a byte (SHA-256) al de la Release');
  assert.deepEqual(zipCrcs(z1.buffer), zipCrcs(toolsNew), 'Y cada entrada conserva el CRC de la Release');
  const assetFetches = () => ghLog.filter((entry) => entry.path.startsWith('/blob/')).length;
  const before = assetFetches();
  const z2 = await call(zipPath, { domain: 'sitio-nuevo.test', key: auto.key });
  assert.ok(z2.buffer.equals(toolsNew) && assetFetches() === before, 'La segunda descarga sale de la caché, sin volver a GitHub');
  const latestZip = await call('/v1/gh/releases/latest/download/digitalisimo-tools-1.0.56.zip', { domain: 'sitio-nuevo.test', key: auto.key });
  assert.ok(latestZip.buffer.equals(toolsNew), 'También por releases/latest/download');
  const old = await call(`/v1/gh/releases/download/${OLD_TAG}/digitalisimo-tools-1.0.55.zip`, { domain: 'sitio-nuevo.test', key: auto.key });
  assert.ok(old.status === 200 && old.buffer.equals(toolsOld), 'El ZIP de una Release anterior también (una actualización que empezó antes de la nueva Release)');
  const head = await call(zipPath, { domain: 'sitio-nuevo.test', key: auto.key, method: 'HEAD' });
  assert.equal(head.status, 200);
  const missing = await call(`/v1/gh/releases/download/${NEW_TAG}/digitalisimo-otro-9.zip`, { domain: 'sitio-nuevo.test', key: auto.key });
  assert.deepEqual([missing.status, missing.signed], [404, true], 'Un archivo que la Release no tiene: 404');
  const noTag = await call('/v1/gh/releases/download/v2099.01.01.1/digitalisimo-tools-1.0.56.zip', { domain: 'sitio-nuevo.test', key: auto.key });
  assert.equal(noTag.status, 404, 'Una etiqueta que no existe: 404');
  assert.ok(!ghLog.some((e) => e.path.includes('/releases/tags/')), 'Las etiquetas salen sólo de la lista de Releases: una etiqueta desconocida no genera consultas a GitHub');
  for (const evil of ['/v1/gh/releases/download/..%2F..%2Fsitios.json/x.zip', '/v1/gh/releases/download/v1/..%2Fsitios.json', '/v1/gh/releases/latest/download/..', '/v1/gh/releases/download/%2e%2e/%2e%2e']) {
    const r = await call(evil, { domain: 'sitio-nuevo.test', key: auto.key });
    assert.equal(r.status, 404, `Ruta con «..» rechazada: ${evil}`);
    assert.ok(!r.text.includes('hash'), 'Nada del registro sale por una ruta rara');
  }

  // API de Releases como la de GitHub (respaldo de los actualizadores), sin borradores ni URL internas.
  const list = await call('/v1/gh/api/releases?per_page=50', { domain: 'sitio-nuevo.test', key: auto.key });
  const releases = JSON.parse(list.text);
  assert.equal(list.status, 200);
  assert.deepEqual(releases.map((r) => r.tag_name), [NEW_TAG, OLD_TAG], 'La lista no trae borradores');
  assert.equal(releases[0].assets[1].browser_download_url, `https://github.com/${REPO}/releases/download/${NEW_TAG}/digitalisimo-tools-1.0.56.zip`, 'Las direcciones son las de github.com (las que aceptan los plugins)');
  assert.ok(!list.text.includes('api.github.com') && !list.text.includes('quien-subio'), 'Sin URL de la API ni datos de quien subió');
  const latest = await call('/v1/gh/api/releases/latest', { domain: 'sitio-nuevo.test', key: auto.key });
  assert.equal(JSON.parse(latest.text).tag_name, NEW_TAG);

  // 4. Claves equivocadas, de otro dominio, rotadas o revocadas.
  const wrong = await call(MANIFEST, { domain: 'sitio-nuevo.test', key: 'A'.repeat(43) });
  assert.deepEqual([wrong.status, wrong.reason], [403, 'key'], 'Clave equivocada: 403');
  const crossed = await call(MANIFEST, { domain: 'cliente-lista.test', key: auto.key });
  assert.deepEqual([crossed.status, crossed.reason], [403, 'key'], 'La clave de un dominio no sirve para otro');
  const fromOutside = await call(MANIFEST, { domain: 'sitio-nuevo.test', key: auto.key, ip: OUTSIDER });
  assert.deepEqual([fromOutside.status, fromOutside.signed], [404, false], 'Una clave válida usada desde fuera del hosting: 404');
  const autoFromOffice = await call(MANIFEST, { domain: 'sitio-nuevo.test', key: auto.key, ip: OFFICE });
  assert.deepEqual([autoFromOffice.status, autoFromOffice.reason], [403, 'domain'], 'Un sitio registrado por IP fuera de la lista sólo consulta desde los servidores del registro automático');

  setRevoked(join(data, 'revocados.txt'), 'www.sitio-nuevo.test', true);
  const revokedCall = await call(MANIFEST, { domain: 'sitio-nuevo.test', key: auto.key });
  assert.deepEqual([revokedCall.status, revokedCall.reason], [403, 'revoked'], 'Dominio revocado: 403 al momento');
  assert.equal((await call(MANIFEST, { domain: 'sitio-nuevo.test', key: 'C'.repeat(43) })).reason, 'key', 'Sin una clave válida no se revela que el dominio está revocado');
  const revokedRegister = await registerSite('sitio-nuevo.test');
  assert.deepEqual([revokedRegister.status, revokedRegister.reason], [403, 'revoked'], 'Un dominio revocado tampoco puede registrarse de nuevo');
  setRevoked(join(data, 'revocados.txt'), 'sitio-nuevo.test', false);
  assert.equal((await call(MANIFEST, { domain: 'sitio-nuevo.test', key: auto.key })).status, 200, 'Restaurado, vuelve a servir');

  const rotated = await registerSite('sitio-nuevo.test');
  assert.equal(rotated.status, 200); secrets.push(rotated.key, rotated.token);
  assert.equal((await call(MANIFEST, { domain: 'sitio-nuevo.test', key: auto.key })).reason, 'key', 'Un registro nuevo invalida la clave anterior');
  assert.equal((await call(MANIFEST, { domain: 'sitio-nuevo.test', key: rotated.key })).status, 200, 'Y la nueva sirve');

  // Herramienta interna del hosting (el filtro de Softaculous que instala los plugins en cada WordPress nuevo): clave de
  // operador, sin dominio, sólo desde las IP permitidas; el archivo guarda el SHA-256.
  const operatorKey = issueOperator(join(data, 'operadores.txt'), 'softaculous', createHash('sha256').update('operador' + Math.random()).digest('base64url'));
  secrets.push(operatorKey);
  const op = await call(MANIFEST, { operator: 'softaculous', key: operatorKey });
  assert.ok(op.status === 200 && op.buffer.equals(manifest), 'Con la clave de operador, el índice');
  const opZip = await call(zipPath, { operator: 'softaculous', key: operatorKey });
  assert.ok(opZip.status === 200 && opZip.buffer.equals(toolsNew), 'Y el ZIP idéntico');
  assert.deepEqual([(await call(MANIFEST, { operator: 'otro', key: operatorKey })).status, (await call(MANIFEST, { operator: 'softaculous', key: 'B'.repeat(43) })).status], [403, 403], 'Etiqueta o clave de operador equivocadas: 403');
  assert.equal((await call(MANIFEST, { operator: 'softaculous', key: operatorKey, ip: OUTSIDER })).status, 404, 'La clave de operador tampoco sirve fuera de las IP permitidas');
  assert.ok(!readFileSync(join(data, 'operadores.txt'), 'utf8').includes(operatorKey), 'operadores.txt guarda el SHA-256, no la clave');
  writeFileSync(join(data, 'operadores.txt'), '');
  assert.equal((await call(MANIFEST, { operator: 'softaculous', key: operatorKey })).status, 403, 'Borrar su línea revoca la clave de operador');

  // Límite de registros por IP: estricto para una IP cualquiera, amplio para un servidor del hosting (decenas de sitios
  // detrás de la misma IP se registran a la vez tras publicar).
  // Sólo cuentan los retos fallidos, por IP y por (IP, sitio): una ráfaga de datos inválidos o de registros buenos no.
  const bad = async (ip) => { const codes = []; for (let i = 0; i < 12; i++) codes.push((await call('/v1/register', { ip, method: 'POST', body: { domain: `r${i}.test`, token: 'corto' } })).status); return codes; };
  assert.ok(!(await bad(EXTRA)).includes(429), 'Datos inválidos no cuentan para el límite');
  const failed = async (ip, fixed) => { const codes = []; for (let i = 0; i < 12; i++) codes.push((await registerSite(fixed || `f${i}.digitalisimo.website`, { ip, answer: false })).status); return codes; };
  assert.ok((await failed(EXTRA)).includes(429), 'Una IP sin registro automático tiene un límite de retos fallidos');
  assert.ok(!(await failed(PROD)).includes(429), 'Un servidor del hosting no topa con el límite de su IP en una ráfaga normal');
  assert.ok((await failed(VM, 'insistente.test')).includes(429), 'Pero un mismo sitio que falla una y otra vez sí (límite por IP y sitio)');
  assert.equal((await registerSite('otro-de-la-vm.test', { ip: VM })).status, 200, 'Y eso no bloquea a otro sitio de la misma IP');

  // Subcarpeta: un WordPress en cliente-lista.test/blog es otro sitio, con su propio reto y su propia clave.
  const blog = await registerSite('cliente-lista.test', { ip: OFFICE, path: '/blog' });
  assert.equal(blog.status, 200, 'Un WordPress en una subcarpeta se registra');
  assert.ok(challengeHits.includes('cliente-lista.test/blog/'), 'El reto se pide en su ruta (/blog/)');
  assert.equal(JSON.parse(blog.text).domain, 'cliente-lista.test/blog');
  secrets.push(blog.key, blog.token);
  assert.equal((await call(MANIFEST, { domain: 'www.cliente-lista.test/blog', key: blog.key, ip: OFFICE })).status, 200, 'Y consulta con su clave');
  assert.equal((await call(MANIFEST, { domain: 'cliente-lista.test', key: blog.key, ip: OFFICE })).reason, 'key', 'La clave de la subcarpeta no vale para la raíz');
  for (const path of ['/../x', '/a//b', '/a/./b', 'sin-barra', '/' + 'a'.repeat(300)]) assert.equal((await call('/v1/register', { ip: OFFICE, method: 'POST', body: { domain: 'cliente-lista.test', path, token: 'x'.repeat(40) } })).status, 400, `Ruta inválida rechazada: ${path}`);

  // Clave manual (admin.mjs emitir): un sitio que no puede responder el reto (DNS aún fuera, autenticación básica).
  const manualKey = issueManual(join(data, 'manuales.txt'), 'manual.test', createHash('sha256').update('m' + Math.random()).digest('base64url'));
  secrets.push(manualKey);
  assert.equal((await call(MANIFEST, { domain: 'manual.test', key: manualKey, ip: OFFICE })).status, 200, 'Una clave emitida a mano sirve, también fuera de la lista');
  assert.equal((await call(MANIFEST, { domain: 'manual.test', key: manualKey, ip: OUTSIDER })).status, 404, 'Pero sólo desde las IP permitidas');
  assert.ok(!readFileSync(join(data, 'manuales.txt'), 'utf8').includes(manualKey), 'manuales.txt guarda el SHA-256');

  // DIGITALÍSIMO Hosting se instala a mano: su ZIP no se sirve a cualquier sitio con clave.
  const hostingPath = `/v1/gh/releases/download/${NEW_TAG}/digitalisimo-hosting-1.0.45.zip`;
  const hostingDenied = await call(hostingPath, { domain: 'sitio-nuevo.test', key: rotated.key });
  assert.deepEqual([hostingDenied.status, hostingDenied.reason], [403, 'hosting'], 'Un sitio cualquiera no recibe el ZIP de Hosting');
  writeFileSync(join(data, 'hosting-plugin.txt'), 'sitio-nuevo.test\n');
  assert.ok((await call(hostingPath, { domain: 'sitio-nuevo.test', key: rotated.key })).buffer.equals(hostingZip), 'Un dominio marcado en hosting-plugin.txt sí');
  const opHostingKey = issueOperator(join(data, 'operadores.txt'), 'softaculous2', createHash('sha256').update('o2' + Math.random()).digest('base64url'));
  secrets.push(opHostingKey);
  assert.equal((await call(hostingPath, { operator: 'softaculous2', key: opHostingKey })).status, 200, 'Y un operador también');

  // Caché identificada por huella y revalidada: un archivo alterado en disco no se sirve.
  const cached = join(data, 'cache', 'sha256', sha(toolsNew));
  assert.ok(existsSync(cached), 'La caché guarda cada archivo por su SHA-256');
  const tampered = Buffer.from(toolsNew); tampered[40] ^= 0xff; writeFileSync(cached, tampered);
  const afterTamper = await call(zipPath, { domain: 'sitio-nuevo.test', key: rotated.key });
  assert.ok(afterTamper.status === 200 && afterTamper.buffer.equals(toolsNew), 'Un archivo de la caché que ya no coincide con su SHA-256 se vuelve a bajar y se sirve el bueno');

  // Release a medio subir: no se toma como la última mientras le falten archivos de su índice.
  latestTag = HALF_TAG;
  const half = await call(MANIFEST, { domain: 'sitio-nuevo.test', key: rotated.key });
  assert.ok(half.status === 200 && half.buffer.equals(manifest), 'Con la Release nueva incompleta se sigue sirviendo la anterior');
  latestTag = NEW_TAG;

  // X-Forwarded-For con basura: rechazado como una IP ajena.
  const junk = await call(MANIFEST, { domain: 'sitio-nuevo.test', key: rotated.key, forwarded: `basura, ${PROD}` });
  assert.deepEqual([junk.status, junk.signed], [404, false], 'X-Forwarded-For con entradas que no son IP: 404');

  // Falla al guardar el registro: 500 y el servidor sigue vivo.
  const registryFile = join(data, 'sitios.json');
  await update.registry.flush();
  const saved = readFileSync(registryFile, 'utf8');
  rmSync(registryFile); mkdirSync(registryFile);
  const brokenSave = await registerSite('guardar-falla.test');
  assert.equal(brokenSave.status, 500, 'Si no se puede guardar el registro, 500 (sin clave entregada)');
  assert.equal((await call('/v1/salud', { ip: OFFICE })).status, 200, 'Y el servidor sigue atendiendo');
  rmSync(registryFile, { recursive: true }); writeFileSync(registryFile, saved);

  // Registros: rutas recortadas, rechazos por IP sin detalle y una línea por IP, y rotación del archivo.
  await call('/v1/gh/' + 'x'.repeat(900), { domain: 'sitio-nuevo.test', key: rotated.key });
  for (let i = 0; i < 5; i++) await call('/wp-login.php?' + 'y'.repeat(50), { ip: '9.9.9.9' });
  const parsedNow = lines.map((line) => JSON.parse(line));
  assert.ok(parsedNow.every((e) => !e.p || e.p.length <= 200), 'Las rutas registradas se recortan');
  const byIp = parsedNow.filter((e) => e.ip === '9.9.9.9');
  assert.ok(byIp.length === 1 && !byIp[0].p, 'Los rechazos por IP: una línea por IP y sin la ruta');
  for (let i = 0; i < 40; i++) await call(MANIFEST, { domain: 'sitio-nuevo.test', key: rotated.key });
  assert.ok(existsSync(join(data, 'accesos.log.1')) && statSync(join(data, 'accesos.log')).size <= 6000, 'El archivo de registro rota al llegar a su tamaño');

  // Informe del paso 2: lo esperado que falta por registrarse.
  await update.close();
  const r2 = report({ dataDir: data, domainsFile: join(data, 'dominios.txt'), revokedFile: join(data, 'revocados.txt') }, 2);
  assert.deepEqual(r2.missing, ['otro-cliente.test', 'pendiente.test'], 'El informe lista los dominios del hosting que aún no se registran');
  assert.ok(r2.extra.includes('sitio-nuevo.test') && r2.extra.includes('cliente9.digitalisimo.website') && !r2.extra.includes('cliente-lista.test/blog'), 'Y los registrados fuera de la lista exacta (una subcarpeta cuenta por su dominio)');

  // 5. El token de GitHub sólo a la API; nada secreto en respuestas, registros ni en disco.
  assert.ok(ghLog.filter((e) => !e.path.startsWith('/blob/')).every((e) => e.auth === `Bearer ${TOKEN}`), 'Toda consulta a la API lleva el token');
  assert.ok(ghLog.filter((e) => e.path.startsWith('/blob/')).every((e) => e.auth === ''), 'La descarga a la que redirige GitHub nunca recibe el token');
  const stored = readFileSync(join(data, 'sitios.json'), 'utf8');
  const allLogs = lines.join('\n');
  for (const secret of secrets) {
    assert.ok(!allLogs.includes(secret), 'Los registros no llevan el token de GitHub, claves ni tokens del reto');
    assert.ok(!stored.includes(secret), 'sitios.json no guarda claves ni tokens');
  }
  assert.ok(!/Bearer|authorization/i.test(allLogs), 'Los registros no copian cabeceras de autenticación');
  assert.ok(JSON.parse(stored).sites['sitio-nuevo.test'].hash === createHash('sha256').update(rotated.key).digest('hex'), 'Se guarda el SHA-256 de la clave');
  for (const response of [m1, z1, list, latest, noKey, health]) assert.ok(!response.text.includes(TOKEN), 'Ninguna respuesta lleva el token');
  const parsed = lines.map((line) => JSON.parse(line));
  assert.ok(parsed.some((e) => e.d === 'sitio-nuevo.test' && e.st === 200 && e.p === MANIFEST), 'Cada acceso queda registrado con dominio, ruta y estado');
  assert.ok(parsed.some((e) => e.ip === OUTSIDER && e.st === 404 && e.r === 'ip'), 'Y los rechazos por IP, con la IP');

  // 6. IP real y configuración.
  const trusted = parseCidrList('127.0.0.1/32,10.0.0.0/8');
  assert.equal(clientIp('10.0.0.5', `${PROD}, 10.0.0.9`, trusted).ip, PROD, 'Detrás de proxies de confianza, la primera IP ajena de la derecha');
  assert.equal(clientIp('::ffff:127.0.0.1', `${OUTSIDER}, ${PROD}`, trusted).ip, PROD, 'Una IP falsa escrita por el cliente a la izquierda no cuenta');
  const direct = clientIp('198.51.100.20', PROD, trusted);
  assert.deepEqual([direct.ip, direct.ignoredForwarded], ['198.51.100.20', true], 'Desde un socket que no es proxy, X-Forwarded-For se ignora');
  assert.throws(() => prepareConfig({ token: TOKEN, allowedIps: '127.0.0.1/32', trustedProxies: '127.0.0.2/32,127.0.0.1/32' }), /se solapan/, 'IP permitidas y proxies de confianza no se pueden solapar');
  assert.throws(() => prepareConfig({ token: TOKEN, allowedIps: `${PROD}/32`, trustedProxies: '10.0.0.0/8' }), /exact/, 'TRUSTED_PROXIES sólo admite direcciones exactas (/32 o /128)');
  assert.throws(() => prepareConfig({ token: TOKEN, allowedIps: `${PROD}/32,192.168.122.1/32` }), /TRUSTED_PROXIES/, 'Sin proxies de confianza no arranca con IP privadas permitidas (detrás de un proxy, todo parecería venir de ahí)');
  assert.throws(() => prepareConfig({ token: TOKEN, allowedIps: `${PROD}/32`, autoRegisterIps: '199.85.0.0/16' }), /dentro de ALLOWED_IPS/);
  // El reto nunca se conecta a una red interna (SSRF): sólo direcciones públicas.
  for (const ip of ['127.0.0.1', '10.1.2.3', '172.20.0.1', '192.168.1.10', '169.254.169.254', '100.64.0.1', '0.0.0.0', '::1', '::ffff:192.168.1.1', 'fd00::1', 'fe80::1']) assert.equal(isPublicIp(ip), false, `${ip} no es pública`);
  for (const ip of [PROD, '8.8.8.8', '2606:4700:4700::1111']) assert.equal(isPublicIp(ip), true, `${ip} es pública`);
  assert.throws(() => prepareConfig({ token: TOKEN, allowedIps: '' }), /ALLOWED_IPS/, 'Sin ALLOWED_IPS no arranca');
  assert.throws(() => prepareConfig({ token: TOKEN, allowedIps: `${PROD}/32`, autoRegisterIps: '199.85.208.0/24' }), /dentro de ALLOWED_IPS/, 'El registro automático no puede abarcar más que las IP permitidas');
  assert.doesNotThrow(() => prepareConfig({ token: TOKEN, allowedIps: '199.85.208.0/24', autoRegisterIps: `${PROD}/32` }));
  assert.throws(() => prepareConfig({ token: '', allowedIps: PROD }), /GITHUB_TOKEN/, 'Sin token no arranca');
  assert.throws(() => prepareConfig({ token: TOKEN, allowedIps: PROD, testChallengeOrigin: 'http://evil.example:80' }), /pruebas/, 'El origen de pruebas del reto sólo puede ser local');
  // 7. Camino real de red del reto: DNS resuelto una vez y fijado, sólo direcciones permitidas, redirecciones sólo al
  // mismo sitio (o su www) conservando el reto, tiempo total limitado.
  const challengeLog = [];
  let nonceSeen = '';
  const wp = http.createServer((req, res) => {
    const url = new URL(req.url, 'http://x'); const host = String(req.headers.host || '').split(':')[0];
    const nonce = url.searchParams.get('digitalisimo_update_challenge') || '';
    challengeLog.push(`${host}${url.pathname}`); nonceSeen = nonce;
    const answer = () => { res.writeHead(200); res.end(createHmac('sha256', 'TokenDeRed0123456789abcdefghijkl').update(nonce).digest('hex')); };
    if (host === 'lento.test') return; // nunca responde
    if (url.pathname === '/final' || host === 'directo.test' || host === 'www.www-var.test') return answer();
    const port = wp.address().port;
    const go = (location) => { res.writeHead(301, { Location: location }); res.end(); };
    if (host === 'mismo.test') return go(`/final?digitalisimo_update_challenge=${nonce}`);
    if (host === 'www-var.test') return go(`http://www.www-var.test:${port}/?digitalisimo_update_challenge=${nonce}`);
    if (host === 'ajeno.test') return go(`http://otro.test:${port}/final?digitalisimo_update_challenge=${nonce}`);
    if (host === 'sin-reto.test') return go('/final');
    answer();
  });
  await listen(wp);
  const closed = http.createServer(); await listen(closed); const closedPort = closed.address().port; await new Promise((done) => closed.close(done));
  let lookups = [];
  const pinned = (address) => async (host) => { lookups.push(host); return [{ address, family: 4 }]; };
  const opts = (extra = {}) => ({ lookup: pinned('127.0.0.1'), allowAddress: (ip) => ip === '127.0.0.1', ports: { https: closedPort, http: wp.address().port }, totalMs: 3000, ...extra });
  const TOK = 'TokenDeRed0123456789abcdefghijkl';
  assert.equal(await verifyChallenge('directo.test', TOK, opts()), true, 'Reto por la red: https no responde, http sí, y la respuesta coincide');
  assert.ok(lookups.includes('directo.test') && challengeLog.includes('directo.test/') && /^[a-f0-9]{64}$/.test(nonceSeen), 'Se resuelve el nombre y se conecta a la dirección comprobada con el dominio en Host');
  assert.equal(await verifyChallenge('directo.test', 'OtroToken0123456789abcdefghijklmn', opts()), false, 'Con otro token no coincide');
  assert.equal(await verifyChallenge('directo.test', TOK, opts({ path: '/blog' })), true);
  assert.ok(challengeLog.includes('directo.test/blog/'), 'En una subcarpeta el reto se pide en su ruta');
  assert.equal(await verifyChallenge('mismo.test', TOK, opts()), true, 'Redirección dentro del mismo sitio, conservando el reto: vale');
  assert.equal(await verifyChallenge('www-var.test', TOK, opts()), true, 'Redirección a su www: vale');
  challengeLog.length = 0;
  assert.equal(await verifyChallenge('ajeno.test', TOK, opts()), false, 'Redirección a otro dominio: no vale');
  assert.ok(!challengeLog.some((hit) => hit.startsWith('otro.test')), 'Y ni siquiera se sigue');
  assert.equal(await verifyChallenge('sin-reto.test', TOK, opts()), false, 'Redirección que pierde el reto: no vale');
  challengeLog.length = 0;
  assert.equal(await verifyChallenge('directo.test', TOK, { ...opts(), allowAddress: undefined }), false, 'Por omisión, un nombre que resuelve a una dirección interna no se consulta');
  assert.equal(await verifyChallenge('directo.test', TOK, opts({ lookup: async () => [{ address: '8.8.4.4', family: 4 }, { address: '127.0.0.1', family: 4 }] })), false, 'Si alguna dirección del nombre no está permitida, no se consulta');
  assert.equal(await verifyChallenge('directo.test', TOK, opts({ blockIps: '127.0.0.1/32' })), false, 'Las IP bloqueadas (las del propio servidor) no se consultan');
  assert.ok(!challengeLog.length, 'Nada de eso llegó a conectarse');
  const t0 = Date.now();
  assert.equal(await verifyChallenge('lento.test', TOK, opts({ totalMs: 600 })), false, 'Un sitio que no responde no gana');
  assert.ok(Date.now() - t0 < 2500, 'Y el reto entero tiene un límite de tiempo');
  for (const ip of ['::ffff:8.8.8.8', '::8.8.8.8', '2002:808:808::1', 'fec0::1', '2001:0:4136:e378::1', '64:ff9b::808:808']) assert.equal(isPublicIp(ip), false, `${ip} (IPv6 que envuelve o traduce IPv4, o de sitio) no se acepta`);
  wp.close();

  console.log('Servidor de actualizaciones privado: IP, registro con reto, claves, revocación, ZIP idénticos a la Release y token oculto: bien.');
} finally {
  await update.close().catch(() => {});
  github.close(); sites.close();
  rmSync(data, { recursive: true, force: true });
}
