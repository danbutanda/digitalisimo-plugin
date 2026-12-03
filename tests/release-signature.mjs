// Firma de cada Release (revisión crítica de D-0038): el CI firma con Ed25519 un índice con el SHA-256 de cada archivo
// de la Release (digitalisimo-firmas.json), con la clave privada en el secreto DIGITALISIMO_RELEASE_SIGNING_KEY; los
// plugins verifican con la clave pública embebida antes de instalar lo que les da el servidor propio.
//  1. Con la clave: el archivo lleva repo, etiqueta y el SHA-256 de cada ZIP y del índice, y la firma verifica.
//  2. Un cambio en la carga (otro SHA-256, otra etiqueta) ya no verifica; otra clave tampoco.
//  3. Sin el secreto: no se firma y la publicación sigue (en la transición los sitios usan GitHub); con --exigir, falla.
//  4. release.yml firma después del índice, sube el archivo de firmas y la clave pública del CI coincide con la del plugin.
import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { createHash, createPublicKey, generateKeyPairSync, verify } from 'node:crypto';
import { mkdtempSync, readFileSync, rmSync, writeFileSync, existsSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

const root = new URL('..', import.meta.url).pathname;
const dir = mkdtempSync(join(tmpdir(), 'digi-firma-'));
const TAG = 'v2026.12.03.601';
try {
  const files = { 'digitalisimo-tools-1.0.56.zip': 'zip tools', 'digitalisimo-theme-1.0.3.zip': 'zip tema', 'digitalisimo-elements-installer.zip': 'instalador', 'digitalisimo-plugins.json': '{"tag":"' + TAG + '"}\n' };
  for (const [name, text] of Object.entries(files)) writeFileSync(join(dir, name), text);
  const { publicKey, privateKey } = generateKeyPairSync('ed25519');
  const pem = privateKey.export({ type: 'pkcs8', format: 'pem' });
  const run = (env, extra = []) => spawnSync(process.execPath, [join(root, 'scripts/sign-release.mjs'), dir, TAG, ...extra], { env: { ...process.env, ...env }, encoding: 'utf8' });

  // 3. Sin secreto.
  const unsigned = run({ DIGITALISIMO_RELEASE_SIGNING_KEY: '' });
  assert.equal(unsigned.status, 0, 'Sin el secreto la publicación sigue');
  assert.match(unsigned.stdout + unsigned.stderr, /sin firmar/i, 'Y avisa que la Release sale sin firmar');
  assert.ok(!existsSync(join(dir, 'digitalisimo-firmas.json')), 'Sin secreto no hay archivo de firmas');
  assert.notEqual(run({ DIGITALISIMO_RELEASE_SIGNING_KEY: '' }, ['--exigir']).status, 0, 'Con --exigir, sin secreto falla');

  // 1. Con la clave.
  const signed = run({ DIGITALISIMO_RELEASE_SIGNING_KEY: pem });
  assert.equal(signed.status, 0, signed.stderr);
  const doc = JSON.parse(readFileSync(join(dir, 'digitalisimo-firmas.json'), 'utf8'));
  const payload = Buffer.from(doc.payload, 'base64');
  const data = JSON.parse(payload.toString('utf8'));
  assert.equal(data.repo, 'danbutanda/digitalisimo-plugin');
  assert.equal(data.tag, TAG);
  for (const [name, text] of Object.entries(files)) assert.equal(data.files[name], createHash('sha256').update(text).digest('hex'), `SHA-256 de ${name}`);
  assert.ok(!('digitalisimo-firmas.json' in data.files), 'El archivo de firmas no se firma a sí mismo');
  assert.ok(verify(null, payload, publicKey, Buffer.from(doc.signature, 'base64')), 'La firma verifica con la clave pública');
  const raw = publicKey.export({ type: 'spki', format: 'der' }).subarray(-32).toString('base64');
  assert.match(signed.stdout, new RegExp(raw.replace(/[+/=]/g, (c) => `\\${c}`)), 'Imprime la clave pública que corresponde a la privada (para comprobar la del plugin)');

  // 2. Manipulación.
  const forged = Buffer.from(JSON.stringify({ ...data, files: { ...data.files, 'digitalisimo-tools-1.0.56.zip': '0'.repeat(64) } }));
  assert.ok(!verify(null, forged, publicKey, Buffer.from(doc.signature, 'base64')), 'Otro SHA-256 no verifica');
  const other = generateKeyPairSync('ed25519').publicKey;
  assert.ok(!verify(null, payload, other, Buffer.from(doc.signature, 'base64')), 'Otra clave no verifica');

  // 4. Workflow y clave pública del plugin.
  const workflow = readFileSync(join(root, '.github/workflows/release.yml'), 'utf8');
  const manifestAt = workflow.indexOf('node scripts/release-manifest.mjs');
  const signAt = workflow.indexOf('node scripts/sign-release.mjs');
  assert.ok(manifestAt > 0 && signAt > manifestAt, 'release.yml firma después de generar el índice');
  assert.match(workflow, /DIGITALISIMO_RELEASE_SIGNING_KEY: \$\{\{ secrets\.DIGITALISIMO_RELEASE_SIGNING_KEY \}\}/, 'La clave privada sale de un secreto de Actions');
  assert.match(workflow, /digitalisimo-suite\/digitalisimo-\*\.json/, 'La Release sube el índice y, si existe, el archivo de firmas');
  const php = readFileSync(join(root, 'digitalisimo-tools/includes/class-digitalisimo-update-source.php'), 'utf8');
  const embedded = php.match(/const PUBLIC_KEY\s*=\s*'([A-Za-z0-9+/=]{44})'/);
  assert.ok(embedded, 'La clase lleva la clave pública embebida');
  assert.equal(readFileSync(join(root, 'scripts/release-signing-public.txt'), 'utf8').trim(), embedded[1], 'La clave pública del plugin es la publicada en scripts/release-signing-public.txt');
  createPublicKey({ key: Buffer.concat([Buffer.from('302a300506032b6570032100', 'hex'), Buffer.from(embedded[1], 'base64')]), format: 'der', type: 'spki' });
  console.log('Firma de la Release: SHA-256 de cada archivo firmado con Ed25519, verificable, sin secreto no bloquea: bien.');
} finally {
  rmSync(dir, { recursive: true, force: true });
}
