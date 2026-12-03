// Firma de una Release (D-0038, docs/ACTUALIZACIONES-PRIVADAS.md): digitalisimo-firmas.json con el SHA-256 de cada ZIP y
// del índice, firmado con Ed25519. La clave privada (PEM PKCS#8) llega en DIGITALISIMO_RELEASE_SIGNING_KEY, un secreto
// de GitHub Actions; la pública está embebida en Digitalisimo_Update_Source (y en scripts/release-signing-public.txt).
// Los plugins sólo instalan lo que el servidor de actualizaciones propio les da si su SHA-256 está firmado aquí.
// Uso: node scripts/sign-release.mjs <carpeta con los archivos de la Release> <vAAAA.MM.DD.N> [--exigir]
// Sin el secreto no firma y sale bien (los sitios en transición siguen con GitHub), salvo con --exigir.
import { createHash, createPrivateKey, createPublicKey, sign } from 'node:crypto';
import { readdirSync, readFileSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';

const [directory, tag] = process.argv.slice(2);
const strict = process.argv.includes('--exigir');
if (!directory || !/^v\d{4}\.\d{2}\.\d{2}\.\d+$/.test(tag || '')) throw new Error('Uso: sign-release.mjs <carpeta> <vAAAA.MM.DD.N> [--exigir]');
const pem = process.env.DIGITALISIMO_RELEASE_SIGNING_KEY || '';
if (!pem.trim()) {
  console.log(`AVISO: Release ${tag} sin firmar (falta el secreto DIGITALISIMO_RELEASE_SIGNING_KEY): los sitios no usarán el servidor de actualizaciones propio para esta Release.`);
  process.exit(strict ? 1 : 0);
}
const privateKey = createPrivateKey(pem);
if (privateKey.asymmetricKeyType !== 'ed25519') throw new Error('DIGITALISIMO_RELEASE_SIGNING_KEY debe ser una clave Ed25519 (PEM PKCS#8)');
const files = {};
for (const name of readdirSync(directory).sort()) {
  if (!/^digitalisimo-[a-z0-9.-]+\.(zip|json)$/.test(name) || name === 'digitalisimo-firmas.json') continue;
  files[name] = createHash('sha256').update(readFileSync(join(directory, name))).digest('hex');
}
if (!files['digitalisimo-plugins.json']) throw new Error('Falta digitalisimo-plugins.json: se firma después del índice');
const repository = process.env.GITHUB_REPOSITORY || 'danbutanda/digitalisimo-plugin';
const payload = Buffer.from(JSON.stringify({ version: 1, repo: repository, tag, files }));
const signature = sign(null, payload, privateKey);
writeFileSync(join(directory, 'digitalisimo-firmas.json'), JSON.stringify({ version: 1, payload: payload.toString('base64'), signature: signature.toString('base64') }, null, 2) + '\n');
const publicRaw = createPublicKey(privateKey).export({ type: 'spki', format: 'der' }).subarray(-32).toString('base64');
console.log(`Firmas de ${tag}: ${Object.keys(files).length} archivos, clave pública ${publicRaw}`);
