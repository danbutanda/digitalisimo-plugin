// Marca propia, versión B (docs/MARCA_PROPIA.md): `marca/arbol.php` es la huella del ZIP TERMINADO. scripts/build-packages.sh
// pasa documentos y JSON a `.php` (docs_to_php, json_to_php) después de scripts/marca-empaquetar.mjs; con la huella de antes
// de eso, `Package::tree_ok()` da false y «Salud del sitio» marca crítico en cada sitio con B (revisión del 2026-12-14:
// 18 de 6917 rutas no estaban en el ZIP). Aquí: scripts/marca-arbol.mjs detecta una huella vieja, la reescribe bien, y
// build-packages.sh la reescribe y la comprueba después de las conversiones.
import assert from 'node:assert/strict';
import { mkdtempSync, mkdirSync, writeFileSync, renameSync, readFileSync, rmSync, existsSync } from 'node:fs';
import { join, dirname } from 'node:path';
import { tmpdir } from 'node:os';
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';

const ROOT = join(dirname(fileURLToPath(import.meta.url)), '..');
const SCRIPT = join(ROOT, 'scripts/marca-arbol.mjs');
let fails = 0;
let total = 0;
const check = (ok, msg) => { total++; if (!ok) { fails++; console.log(`FALLA ${msg}`); } };

check(existsSync(SCRIPT), 'existe scripts/marca-arbol.mjs (la huella del ZIP terminado)');
if (existsSync(SCRIPT)) {
  const { writeTree, checkZip, treeOf } = await import(SCRIPT);
  const tmp = mkdtempSync(join(tmpdir(), 'digi-arbol-test-'));
  try {
    const plugin = join(tmp, 'digitalisimo-elements');
    for (const [rel, text] of Object.entries({ 'pro-elements.php': '<?php // x', 'readme.txt': 'texto', 'modules/digitalisimo-sales/templates/manifest.json': '{"templates":[]}', 'marca/reglas.php': '<?php return array();', '.htaccess': 'x' })) {
      mkdirSync(dirname(join(plugin, rel)), { recursive: true });
      writeFileSync(join(plugin, rel), text);
    }
    const zip = (name) => { const f = join(tmp, name); rmSync(f, { force: true }); execFileSync('zip', ['-qr', f, 'digitalisimo-elements'], { cwd: tmp }); return f; };
    const tree = writeTree(plugin);
    check(tree.files === 5 && tree.paths.includes('.htaccess') && !tree.paths.includes('marca/arbol.php'), 'la huella cuenta todo menos arbol.php (también los archivos ocultos)');
    check(checkZip(zip('a.zip')).length === 0, 'un ZIP con su huella pasa');
    // Lo que hacía build-packages.sh: convertir después de la huella.
    const moved = join(plugin, 'modules/digitalisimo-sales/templates/manifest.json');
    writeFileSync(`${moved}.php`, `<?php __halt_compiler();\n${readFileSync(moved, 'utf8')}`);
    rmSync(moved);
    renameSync(join(plugin, 'readme.txt'), join(plugin, 'readme.txt.php'));
    const problems = checkZip(zip('b.zip'));
    check(problems.length > 0 && problems.join(' ').includes('faltan en el ZIP 2') && problems.join(' ').includes('manifest.json'), `una huella de antes de convertir no pasa y dice qué falta (${problems.join(' · ')})`);
    execFileSync('node', [SCRIPT, '--escribir', plugin]);
    check(checkZip(zip('c.zip')).length === 0 && treeOf(plugin).paths.includes('readme.txt.php'), 'reescrita con el contenido final, pasa');
    let exit = 0;
    try { execFileSync('node', [SCRIPT, '--zip', join(tmp, 'b.zip')], { stdio: 'pipe' }); } catch (e) { exit = e.status; }
    check(exit === 1, 'la comprobación por línea de órdenes sale 1 con la huella vieja (la CI falla)');
  } finally {
    rmSync(tmp, { recursive: true, force: true });
  }
}

// build-packages.sh reescribe y comprueba la huella de B DESPUÉS de docs_to_php y json_to_php; la CI la comprueba en el ZIP B.
const build = readFileSync(join(ROOT, 'scripts/build-packages.sh'), 'utf8');
const conv = build.lastIndexOf('json_to_php "$archive" "$folder"');
check(conv > build.lastIndexOf('docs_to_php "$archive" "$directory" "$folder"'), 'build-packages.sh: json_to_php después de docs_to_php');
check(build.indexOf('marca-arbol.mjs" --escribir') > conv && build.indexOf('marca-arbol.mjs" --zip') > conv, 'build-packages.sh reescribe y comprueba marca/arbol.php después de convertir');
const ci = readFileSync(join(ROOT, '.github/workflows/validate.yml'), 'utf8');
check(/MARCA_PAQUETE=1 bash scripts\/build-packages\.sh[\s\S]{0,600}node scripts\/marca-arbol\.mjs --zip/.test(ci), 'validate.yml comprueba marca/arbol.php en el ZIP B construido');

// Versión B (docs/MARCA_PROPIA.md, «Versión B», revisión del 2026-12-14): la Release publica el ZIP de siempre de Elements
// (la entrada principal del índice, la única que leen los actualizadores anteriores) y, si el paquete transformado pasa
// sus pruebas en una entrega aparte, también digitalisimo-elements-b-<versión>.zip; si no, sale igual con un aviso.
const release = readFileSync(join(ROOT, '.github/workflows/release.yml'), 'utf8');
/** Bloque de un paso del workflow por su nombre (hasta el paso siguiente). */
const step = (text, name) => {
  const start = text.indexOf(`- name: ${name}\n`);
  if (start < 0) return '';
  const next = text.indexOf('\n      - name: ', start + 1);
  return text.slice(start, next < 0 ? text.length : next);
};
const prepare = step(release, 'Preparar paquetes para validar toda la suite');
check(/\n\s+bash scripts\/build-packages\.sh "\$RUNNER_TEMP\/digitalisimo-suite"\n/.test(prepare) && !/MARCA_PAQUETE/.test(prepare) && !/MARCA_PAQUETE/.test(step(release, 'Validar suite')), 'release.yml: la suite que se publica lleva el ZIP de siempre de Elements (entrada principal del índice)');
const bStep = step(release, 'Paquete transformado de Elements (marca propia, versión B)');
check(/id: version_b/.test(bStep) && /continue-on-error: true/.test(bStep), 'release.yml: si la versión B falla, la Release sigue (no frena la corrección de otro plugin)');
check(/MARCA_PAQUETE=1 bash scripts\/build-packages\.sh "\$b" digitalisimo-elements/.test(bStep) && /MARCA_PAQUETE=1 node tests\/validate-suite\.mjs/.test(bStep) && /brand-zero-trace\.mjs --zip "\$zip"/.test(bStep) && /marca-arbol\.mjs --zip "\$zip"/.test(bStep), 'release.yml: la versión B se construye y se valida entera (suite en modo B, cero rastro, huella) en una entrega aparte');
check(/cp "\$zip" "\$RUNNER_TEMP\/digitalisimo-suite\/digitalisimo-elements-b-/.test(bStep) && bStep.trim().split('\n').pop().includes('digitalisimo-elements-b-'), 'release.yml: sólo al final, ya validada, la versión B pasa a la Release como digitalisimo-elements-b-<versión>.zip');
const warn = step(release, 'Aviso si la versión B de Elements no salió');
check(/if: steps\.version_b\.outcome != 'success'/.test(warn) && /rm -f "\$RUNNER_TEMP"\/digitalisimo-suite\/digitalisimo-elements-b-\*\.zip/.test(warn) && /::error /.test(warn) && /VERSION_B: \$\{\{ steps\.version_b\.outcome \}\}/.test(release), 'release.yml: si la versión B falla, aviso fuerte (anotación y notas de la Release) y ningún ZIP B a medias');
check(/files: \|\n\s+\$\{\{ runner\.temp \}\}\/digitalisimo-suite\/\*\.zip/.test(release) && /release-manifest\.mjs "\$RUNNER_TEMP\/digitalisimo-suite"/.test(release), 'release.yml publica los ZIP de digitalisimo-suite y el índice anota la B que haya');
const ciB = step(ci, 'Paquete transformado de Elements (marca propia, versión B)');
check(/MARCA_PAQUETE=1 node tests\/validate-suite\.mjs/.test(ciB) && /verify-release\.mjs --installer/.test(ciB) && /brand-zero-trace\.mjs --todos --dist/.test(ciB) && /release-manifest\.mjs/.test(ciB) && !/continue-on-error/.test(ciB), 'validate.yml valida la versión B y la entrega con el ZIP B aparte, y ahí sí frena');
// En el ZIP B, los documentos del núcleo (motor/) que marca-empaquetar.mjs no trata también pasan a .php.
check(!/grep -vE "\^\$folder\/motor\/"/.test(build), 'build-packages.sh pasa a .php los documentos de motor/ que quedan');
check(!/startsWith\(`\$\{folder\}\/motor\/`\)/.test(readFileSync(join(ROOT, 'scripts/verify-release.mjs'), 'utf8')), 'verify-release.mjs exige documentos en .php también en motor/');

console.log(`${fails} fallos de ${total} comprobaciones`);
process.exit(fails ? 1 : 0);
