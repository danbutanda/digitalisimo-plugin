// Higiene del repositorio: .gitignore no puede dejar fuera archivos de un tema o de un plugin en una subcarpeta (un
// patrón sin ancla como `functions.php` o `dist/` valdría en cualquier nivel y la Release, que se compila desde el
// repositorio, saldría sin ellos), y debe seguir ignorando las copias de terceros (`reference/`), los paquetes
// generados (`dist/`) y cualquier ZIP, porque el repositorio es público.
import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { existsSync, readdirSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { phpNodeCommands, phpSuiteCommands } from '../scripts/ci-php-suite.mjs';

const root = fileURLToPath(new URL('..', import.meta.url));

function git(...args) {
  const result = spawnSync('git', ['-C', root, ...args], { encoding: 'utf8' });
  assert.ok(!result.error, `No se pudo ejecutar git: ${result.error?.message}`);
  return result;
}

// `--no-index` evalúa sólo las reglas de .gitignore, aunque la ruta no exista o ya esté versionada.
function ignored(path) {
  const result = git('check-ignore', '--no-index', '-v', '--', path);
  assert.ok(result.status === 0 || result.status === 1, `git check-ignore falló con ${path}: ${result.stderr.trim()}`);
  return result.status === 0 ? result.stdout.trim() : '';
}

const mustTrack = [
  'digitalisimo-theme/style.css',
  'digitalisimo-theme/functions.php',
  'digitalisimo-theme/index.php',
  'digitalisimo-theme/theme.json',
  'digitalisimo-theme/screenshot.png',
  'digitalisimo-theme/inc/x.php',
  'digitalisimo-theme/inc/updater/functions.php',
  'digitalisimo-theme/assets/css/style.css',
  'digitalisimo-theme/assets/dist/theme.css',
  'digitalisimo-theme/languages/digitalisimo-theme.pot',
  'otro-tema/functions.php',
  'otro-tema/style.css',
  'digitalisimo-tools/includes/functions.php',
  'digitalisimo-elements/assets/css/style.css',
  'digitalisimo-elements/assets/dist/x.js',
];
for (const path of mustTrack) {
  const rule = ignored(path);
  assert.equal(rule, '', `.gitignore ignora ${path} (${rule}): ancla el patrón a la raíz con «/» para no perder archivos de un tema o plugin`);
}

const mustIgnore = [
  'reference/',
  'reference/Divi.zip',
  'reference/samples/README.txt',
  'reference/otro/functions.php',
  'digitalisimo-theme/reference/x.php',
  'dist/',
  'dist/digitalisimo-seo-1.0.0.zip',
  'dist/nuevo.txt',
  'x.zip',
  'digitalisimo-theme/x.zip',
  'rollback/digitalisimo-seo-1.0.0.zip',
];
for (const path of mustIgnore) {
  assert.notEqual(ignored(path), '', `.gitignore dejó de ignorar ${path}: reference/, dist/ y los ZIP nunca se versionan`);
}

// Un tema real en la raíz (style.css con `Theme Name:`) no puede tener archivos ignorados en disco: o se versionan
// o no deberían estar ahí. Se toleran sólo restos locales que nunca forman parte del paquete.
const localLeftovers = /(^|\/)(node_modules|__pycache__)\/|(^|\/)\.DS_Store$|\.zip$/;
const themes = readdirSync(root, { withFileTypes: true })
  .filter((entry) => entry.isDirectory() && !entry.name.startsWith('.') && entry.name !== 'reference')
  .map((entry) => entry.name)
  .filter((dir) => {
    const style = join(root, dir, 'style.css');
    return existsSync(style) && /^[ \t/*#@]*Theme Name\s*:/im.test(readFileSync(style, 'utf8').slice(0, 8192));
  });
for (const theme of themes) {
  const leftovers = git('ls-files', '--others', '--ignored', '--exclude-standard', '--', `${theme}/`).stdout
    .split('\n').filter(Boolean).filter((path) => !localLeftovers.test(path));
  assert.deepEqual(leftovers, [], `Archivos del tema ${theme} ignorados por .gitignore: ${leftovers.join(', ')}`);
  const forced = git('ls-files', '--cached', '--ignored', '--exclude-standard', '--', `${theme}/`).stdout
    .split('\n').filter(Boolean).filter((path) => !localLeftovers.test(path));
  assert.deepEqual(forced, [], `Archivos del tema ${theme} versionados a pesar de .gitignore (se añadieron con -f): ${forced.join(', ')}`);
}

// validate.yml (cada push) y release.yml (publicación) corren la misma lista de pruebas, y toda prueba suelta de
// tests/ está en ella: una prueba que ningún workflow ejecuta no protege nada.
const workflowTests = (name) => readFileSync(join(root, '.github/workflows', name), 'utf8').split('\n')
  .map((line) => line.trim()).filter((line) => /^(?:(?:php|node) tests\/|for module in )/.test(line));
const releaseTests = workflowTests('release.yml');
assert.ok(releaseTests.length > 100, 'release.yml debe correr la suite de pruebas');
assert.deepEqual(workflowTests('validate.yml'), releaseTests, 'validate.yml y release.yml deben correr la misma lista de pruebas');
const listed = new Set(releaseTests.flatMap((line) => line.match(/tests\/[^ ;"]+/g) || []));
const standalone = readdirSync(join(root, 'tests')).filter((file) => /\.(php|mjs)$/.test(file) && file !== 'validate-suite.mjs').map((file) => `tests/${file}`);
assert.deepEqual(standalone.filter((file) => !listed.has(file)), [], 'Pruebas de tests/ que ningún workflow ejecuta');

// Sin trabajo «PHP 7.4» (el dueño dejó de probar con PHP 7.4, 2026-12-04): ninguno de los dos workflows lo tiene, y la
// publicación espera sólo al trabajo php85 (Tienda y Seguridad). scripts/ci-php-suite.mjs se conserva para correr la
// suite PHP con otra versión: debe seguir leyendo todas las pruebas PHP de «Probar la suite» de cada workflow.
const jobBlock = (text, id) => {
  const lines = text.split('\n');
  const start = lines.indexOf(`  ${id}:`);
  if (start < 0) return '';
  const end = lines.findIndex((line, i) => i > start && /^ {0,2}\S/.test(line));
  return lines.slice(start, end < 0 ? lines.length : end).join('\n');
};
const phpListed = releaseTests.filter((line) => /^php tests\//.test(line) || / php tests\//.test(line));
for (const name of ['validate.yml', 'release.yml']) {
  const text = readFileSync(join(root, '.github/workflows', name), 'utf8');
  assert.equal(jobBlock(text, 'php74'), '', `${name} no debe tener el trabajo php74: ya no se prueba con PHP 7.4`);
  assert.doesNotMatch(text, /php-version: '7\.4'/, `${name} no debe instalar PHP 7.4`);
  assert.doesNotMatch(text, /ci-php74-pendientes/, `${name} no debe usar scripts/ci-php74-pendientes.txt`);
  assert.ok(jobBlock(text, 'php85'), `${name} debe tener el trabajo php85 (Tienda y Seguridad con PHP 8.5)`);
  assert.deepEqual(phpSuiteCommands(text), phpListed, `${name}: scripts/ci-php-suite.mjs debe leer todas las pruebas PHP de la lista`);
}
assert.ok(!existsSync(join(root, 'scripts/ci-php74-pendientes.txt')), 'scripts/ci-php74-pendientes.txt ya no se usa: no debe volver');
assert.match(jobBlock(readFileSync(join(root, '.github/workflows/release.yml'), 'utf8'), 'release'), /\n {4}needs: \[php85\]\n/, 'release.yml debe publicar sólo tras pasar el trabajo php85');
// Una prueba Node que lanza PHP lo toma de PHP_BIN (así scripts/ci-php-suite.mjs la corre con otro PHP), nunca de un `php` fijo.
const nodeTests = readdirSync(join(root, 'tests')).filter((file) => file.endsWith('.mjs'));
assert.deepEqual(nodeTests.filter((file) => /\b(?:spawnSync|execFileSync|execSync|spawn|execFile)\(\s*['"]php['"]/.test(readFileSync(join(root, 'tests', file), 'utf8')) && !/process\.env\.PHP_BIN\b/.test(readFileSync(join(root, 'tests', file), 'utf8'))), [], 'Pruebas Node que lanzan `php` sin mirar PHP_BIN');
const phpNode = phpNodeCommands(readFileSync(join(root, '.github/workflows/release.yml'), 'utf8'), root);

console.log(`Higiene del repositorio: ${mustTrack.length} rutas de tema y plugin se versionan, ${mustIgnore.length} de terceros y paquetes se ignoran; ${themes.length} tema(s) en la raíz sin archivos ignorados; ${releaseTests.length} pruebas iguales en validate.yml y release.yml, de las que ${phpListed.length} PHP y ${phpNode.length} de Node que lanzan PHP lee scripts/ci-php-suite.mjs; sin trabajo php74 y la publicación espera a php85.`);
