// Índice de la Release (scripts/release-manifest.mjs) y comprobación de paquetes (scripts/verify-release.mjs) con el
// tema: diez ZIP mínimos cuyos nombres salen de las cabeceras del repositorio (la misma expresión que verify-release),
// el índice escrito se lee de vuelta y cada caso de error deja el índice sin escribir. El instalador de Elements
// (digitalisimo-elements-installer.zip) va aparte: fuera del índice y comprobado por verify-release --installer.
import { execFileSync, spawnSync } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { copyFileSync, existsSync, mkdirSync, mkdtempSync, readFileSync, readdirSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = join(dirname(fileURLToPath(import.meta.url)), '..');
const MODULES = [
  ['digitalisimo-seo', 'digitalisimo-integrations.php', 'digitalisimo-seo'],
  ['digitalisimo-ia-tools', 'digitalisimo-chatbot.php', 'digitalisimo-ia-tools', 'digitalisimo.chatbot'],
  ['digitalisimo-hosting', 'digitalisimo-hosting.php', 'digitalisimo-hosting'],
  ['digitalisimo-backups', 'digitalisimo-backups.php', 'digitalisimo-backups'],
  ['digitalisimo-tools', 'digitalisimo-tools.php', 'digitalisimo-tools'],
  ['digitalisimo-elements', 'pro-elements.php', 'digitalisimo-elements'],
  ['digitalisimo-migration', 'digitalisimo-migration.php', 'digitalisimo-migration'],
  // DIGITALÍSIMO Tienda: público, en los catálogos y en el índice para su actualizador.
  ['digitalisimo-store', 'digitalisimo-store.php', 'digitalisimo-store'],
  // DIGITALÍSIMO Seguridad: público, en los catálogos y en el índice para su actualizador.
  ['digitalisimo-security', 'digitalisimo-security.php', 'digitalisimo-security'],
];
const THEME = ['digitalisimo-theme', 'style.css', 'digitalisimo-theme'];
const TAG = 'v2026.10.17.999';
const REPOSITORY = 'danbutanda/digitalisimo-plugin';

function check(ok, message) { if (!ok) throw new Error(message); }
const header = (directory, file) => readFileSync(join(ROOT, directory, file), 'utf8');
const version = (directory, file) => {
  const found = header(directory, file).match(/^ \* Version: (\d+(?:\.\d+)+)\s*$/m)?.[1];
  check(found, `Falta versión numérica en ${directory}/${file}`);
  return found;
};
const themeHeader = header(THEME[0], THEME[1]);
const requires = themeHeader.match(/^\s*\*?\s*Requires at least:\s*([0-9.]+)\s*$/m)?.[1];
const requiresPhp = themeHeader.match(/^\s*\*?\s*Requires PHP:\s*([0-9.]+)\s*$/m)?.[1];
check(requires && requiresPhp, 'La cabecera del tema debe declarar «Requires at least» y «Requires PHP».');

const work = mkdtempSync(join(tmpdir(), 'digitalisimo-release-manifest-'));
try {
  // ZIP mínimo de cada paquete: su carpeta con el archivo principal (el style.css real, en el caso del tema).
  const source = join(work, 'source');
  const zips = new Map();
  // La carpeta dentro del ZIP es la de los sitios instalados (IA Tools: digitalisimo.chatbot), no la del repositorio.
  for (const [directory, file, slug, folder = directory] of [...MODULES, THEME]) {
    mkdirSync(join(source, folder), { recursive: true });
    if (slug === THEME[2]) copyFileSync(join(ROOT, directory, file), join(source, folder, file));
    else writeFileSync(join(source, folder, file), `<?php\n/**\n * Plugin Name: ${slug}\n * Version: ${version(directory, file)}\n */\n`);
    const zip = join(work, `${slug}-${version(directory, file)}.zip`);
    execFileSync('zip', ['-qr', zip, folder], { cwd: source });
    zips.set(slug, zip);
  }
  /** Carpeta de paquetes nueva con los ZIP indicados (por slug) y, opcionalmente, otros ya hechos. */
  const packages = (label, slugs, extra = []) => {
    const directory = join(work, label);
    mkdirSync(directory);
    for (const slug of slugs) copyFileSync(zips.get(slug), join(directory, zips.get(slug).split('/').pop()));
    for (const [name, from] of extra) copyFileSync(from, join(directory, name));
    return directory;
  };
  const node = (args, env = {}) => spawnSync(process.execPath, args, { cwd: ROOT, encoding: 'utf8', env: { ...process.env, GITHUB_REPOSITORY: REPOSITORY, ...env } });
  const manifest = (directory) => node([join(ROOT, 'scripts/release-manifest.mjs'), directory, TAG]);
  const index = (directory) => join(directory, 'digitalisimo-plugins.json');
  const all = [...MODULES.map((module) => module[2]), THEME[2]];

  // (a) Los diez ZIP: «plugins» con los nueve, «themes» con el tema y sus requisitos, leídos del JSON escrito.
  {
    const directory = packages('completa', all);
    const run = manifest(directory);
    check(0 === run.status, `El índice debe generarse con los diez paquetes: ${run.stderr}`);
    const written = JSON.parse(readFileSync(index(directory), 'utf8'));
    check(TAG === written.tag && `https://github.com/${REPOSITORY}/releases/tag/${TAG}` === written.release_url && !Number.isNaN(Date.parse(written.generated)), 'Etiqueta, enlace y fecha de la Release en el índice.');
    check(9 === Object.keys(written.plugins || {}).length && MODULES.every(([directory, file, slug]) => written.plugins[slug]?.version === version(directory, file)), '«plugins» lleva exactamente los nueve plugins con su versión.');
    check(!written.plugins[THEME[2]] && 1 === Object.keys(written.themes || {}).length, '«themes» lleva sólo el tema y «plugins» no lo incluye.');
    const theme = written.themes[THEME[2]];
    const zip = `${THEME[2]}-${version(THEME[0], THEME[1])}.zip`;
    check(theme && theme.version === version(THEME[0], THEME[1]) && theme.file === zip && theme.url === `https://github.com/${REPOSITORY}/releases/download/${TAG}/${zip}`, 'Entrada del tema con su versión, su ZIP y su enlace de la Release.');
    check(theme.requires === requires && theme.requires_php === requiresPhp, `Requisitos del tema según su cabecera (${requires}, ${requiresPhp}): ${theme.requires}, ${theme.requires_php}.`);
    check(Object.values(written.plugins).every((entry) => !('requires' in entry) && !('requires_php' in entry)), 'Las entradas de los plugins conservan su forma (sin requisitos).');
    check(/plugins .*digitalisimo-seo/.test(run.stdout) && /tema digitalisimo-theme/.test(run.stdout), `El mensaje lista los dos grupos: ${run.stdout}`);
  }
  // (b) Un undécimo paquete que no es ni plugin ni tema hace fallar el script.
  {
    const directory = packages('desconocido', all, [['digitalisimo-foo-1.0.zip', zips.get('digitalisimo-seo')]]);
    const run = manifest(directory);
    check(0 !== run.status && /Paquete desconocido: digitalisimo-foo/.test(run.stderr) && !existsSync(index(directory)), 'Un paquete desconocido detiene el índice sin escribirlo.');
  }
  // (c) Dos ZIP del mismo plugin, o del tema, lo hacen fallar.
  for (const slug of ['digitalisimo-seo', THEME[2]]) {
    const directory = packages(`duplicado-${slug}`, all, [[`${slug}-0.0.1.zip`, zips.get(slug)]]);
    const run = manifest(directory);
    check(0 !== run.status && new RegExp(`Dos ZIPs del mismo paquete: ${slug}`).test(run.stderr) && !existsSync(index(directory)), `Un ZIP duplicado de ${slug} detiene el índice sin escribirlo.`);
  }
  // (d) Sin el ZIP del tema: «Faltan paquetes» y ningún índice.
  {
    const directory = packages('sin-tema', all.filter((slug) => slug !== THEME[2]));
    const run = manifest(directory);
    check(0 !== run.status && /Faltan paquetes en la Release: digitalisimo-theme/.test(run.stderr) && !existsSync(index(directory)), 'Sin el tema el índice no se escribe.');
  }
  // (e) verify-release exige los diez: pasa con todos y falla si falta el tema.
  {
    const complete = packages('verificar-completa', all);
    const ok = node([join(ROOT, 'scripts/verify-release.mjs')], { DIGITALISIMO_PACKAGE_DIR: complete });
    check(0 === ok.status && /Paquetes completos: .*digitalisimo-theme-/.test(ok.stdout), `verify-release debe aceptar los diez paquetes: ${ok.stderr}`);
    const partial = packages('verificar-sin-tema', all.filter((slug) => slug !== THEME[2]));
    const failed = node([join(ROOT, 'scripts/verify-release.mjs')], { DIGITALISIMO_PACKAGE_DIR: partial });
    check(0 !== failed.status && /digitalisimo-theme-/.test(failed.stderr), 'verify-release debe rechazar una entrega sin el tema.');
    const selected = node([join(ROOT, 'scripts/verify-release.mjs'), THEME[2]], { DIGITALISIMO_PACKAGE_DIR: packages('verificar-solo-tema', [THEME[2]]) });
    check(0 === selected.status, `verify-release debe aceptar el tema como paquete seleccionado: ${selected.stderr}`);
    check(readdirSync(complete).every((name) => name.endsWith('.zip')), 'verify-release no escribe nada en la carpeta de paquetes.');
  }
  // (f) Instalador de Elements (digitalisimo-elements-installer.zip, sin versión): viaja en la misma carpeta y en la
  // Release, pero el índice sigue con nueve plugins y el tema, y verify-release lo comprueba aparte (< 1 MB, con su
  // archivo principal); con --installer es obligatorio.
  {
    const built = join(work, 'instalador');
    mkdirSync(built);
    const build = spawnSync('bash', [join(ROOT, 'scripts/build-packages.sh'), built, 'digitalisimo-elements-installer'], { cwd: ROOT, encoding: 'utf8' });
    const installer = join(built, 'digitalisimo-elements-installer.zip');
    check(0 === build.status && existsSync(installer) && /INSTALLER PACKAGE CHECK: PASS/.test(build.stderr), `build-packages.sh construye el instalador: ${build.stderr}`);
    check(readdirSync(built).length === 1, 'build-packages.sh con el slug del instalador sólo deja su ZIP, sin versión en el nombre.');
    const directory = packages('con-instalador', all, [['digitalisimo-elements-installer.zip', installer]]);
    const run = manifest(directory);
    check(0 === run.status, `El índice se genera con el instalador en la carpeta: ${run.stderr}`);
    const written = JSON.parse(readFileSync(index(directory), 'utf8'));
    check(9 === Object.keys(written.plugins).length && 1 === Object.keys(written.themes).length && !JSON.stringify(written).includes('installer'), 'Con el instalador, el índice sigue con nueve plugins y el tema, sin el instalador.');
    const verify = (dir, ...args) => node([join(ROOT, 'scripts/verify-release.mjs'), ...args], { DIGITALISIMO_PACKAGE_DIR: dir });
    const ok = verify(directory, '--installer');
    check(0 === ok.status && /Paquetes completos: .*digitalisimo-theme-/.test(ok.stdout) && /Instalador de Elements: digitalisimo-elements-installer\.zip/.test(ok.stdout), `verify-release --installer acepta los diez ZIP y el instalador: ${ok.stderr}`);
    check(0 === verify(directory).status, 'Sin --installer, el instalador presente no cuenta como un undécimo ZIP.');
    const missing = verify(packages('sin-instalador', all), '--installer');
    check(0 !== missing.status && /Falta digitalisimo-elements-installer\.zip/.test(missing.stderr), 'verify-release --installer exige el instalador.');
    // Un instalador de 1 MB o más, o sin su archivo principal, se rechaza.
    const big = join(work, 'grande');
    mkdirSync(join(big, 'digitalisimo-elements-installer'), { recursive: true });
    copyFileSync(join(ROOT, 'digitalisimo-elements-installer/digitalisimo-elements-installer.php'), join(big, 'digitalisimo-elements-installer/digitalisimo-elements-installer.php'));
    writeFileSync(join(big, 'digitalisimo-elements-installer/relleno.bin'), randomBytes(1100 * 1024));
    execFileSync('zip', ['-qr0', join(work, 'grande.zip'), 'digitalisimo-elements-installer'], { cwd: big });
    const heavy = verify(packages('instalador-grande', all, [['digitalisimo-elements-installer.zip', join(work, 'grande.zip')]]), '--installer');
    check(0 !== heavy.status && /debe quedar por debajo de 1 MB/.test(heavy.stderr), 'verify-release rechaza un instalador de 1 MB o más.');
    const empty = join(work, 'vacio');
    mkdirSync(join(empty, 'digitalisimo-elements-installer'), { recursive: true });
    writeFileSync(join(empty, 'digitalisimo-elements-installer/otro.php'), '<?php\n');
    execFileSync('zip', ['-qr', join(work, 'vacio.zip'), 'digitalisimo-elements-installer'], { cwd: empty });
    const hollow = verify(packages('instalador-vacio', all, [['digitalisimo-elements-installer.zip', join(work, 'vacio.zip')]]));
    check(0 !== hollow.status && /debe contener digitalisimo-elements-installer\/digitalisimo-elements-installer\.php/.test(hollow.stderr), 'verify-release rechaza un instalador sin su archivo principal, aunque no se pida.');
    // Sin versión en el nombre, la expresión de assets de verify-release y del índice no lo toma.
    for (const script of ['scripts/verify-release.mjs', 'scripts/release-manifest.mjs']) {
      const pattern = readFileSync(join(ROOT, script), 'utf8').match(/match\((\/\^\(digitalisimo-[^\n]*?\.zip\$\/)\)/)?.[1];
      check(pattern && !new RegExp(pattern.slice(1, -1)).test('digitalisimo-elements-installer.zip') && new RegExp(pattern.slice(1, -1)).test('digitalisimo-elements-4.3.0.185.zip'), `La expresión de assets de ${script} no toma el instalador (${pattern}).`);
    }
  }
  // (g) Versión B de Elements (docs/MARCA_PROPIA.md, «Versión B»): digitalisimo-elements-b-<versión>.zip va en
  // `plugins.digitalisimo-elements.b`; la entrada principal sigue siendo el ZIP de siempre (la única que leen los
  // actualizadores anteriores). Con otra versión que la de Elements, o dos, el índice no se escribe; verify-release la
  // acepta aparte (misma versión, paquete transformado) y sin ella todo sigue igual.
  {
    const elements = version('digitalisimo-elements', 'pro-elements.php');
    const bsrc = join(work, 'b-src');
    for (const [file, body] of [['pro-elements.php', `<?php\n/**\n * Plugin Name: digitalisimo-elements\n * Version: ${elements}\n */\n`], ['marca/indice.php', '<?php return array();\n'], ['motor/elementor.php', '<?php\n']]) {
      mkdirSync(dirname(join(bsrc, 'digitalisimo-elements', file)), { recursive: true });
      writeFileSync(join(bsrc, 'digitalisimo-elements', file), body);
    }
    execFileSync('zip', ['-qr', join(work, 'b.zip'), 'digitalisimo-elements'], { cwd: bsrc });
    const bName = `digitalisimo-elements-b-${elements}.zip`;
    const directory = packages('con-b', all, [[bName, join(work, 'b.zip')]]);
    const run = manifest(directory);
    check(0 === run.status, `El índice se genera con la versión B: ${run.stderr}`);
    const written = JSON.parse(readFileSync(index(directory), 'utf8'));
    const entry = written.plugins['digitalisimo-elements'];
    check(entry.version === elements && entry.file === `digitalisimo-elements-${elements}.zip` && entry.url.endsWith(`/digitalisimo-elements-${elements}.zip`), 'Con la versión B, la entrada principal de Elements sigue siendo el ZIP de siempre.');
    check(entry.b && entry.b.version === elements && entry.b.file === bName && entry.b.url === `https://github.com/${REPOSITORY}/releases/download/${TAG}/${bName}` && 9 === Object.keys(written.plugins).length, 'La versión B va en plugins.digitalisimo-elements.b, con su enlace de la Release.');
    const other = manifest(packages('b-otra-version', all, [['digitalisimo-elements-b-0.0.1.zip', join(work, 'b.zip')]]));
    check(0 !== other.status && /no es la del ZIP de siempre/.test(other.stderr), 'Una versión B con otra versión que la de Elements detiene el índice.');
    const two = manifest(packages('b-dos', all, [[bName, join(work, 'b.zip')], ['digitalisimo-elements-b-9.9.9.zip', join(work, 'b.zip')]]));
    check(0 !== two.status && /Dos ZIP de la versión B/.test(two.stderr), 'Dos ZIP de la versión B detienen el índice.');
    const verifyB = (dir) => node([join(ROOT, 'scripts/verify-release.mjs')], { DIGITALISIMO_PACKAGE_DIR: dir });
    const okB = verifyB(packages('verificar-con-b', all, [[bName, join(work, 'b.zip')]]));
    check(0 === okB.status && new RegExp(`Versión B de Elements: ${bName.replace(/\./g, '\\.')}`).test(okB.stdout), `verify-release acepta la versión B aparte del ZIP de siempre: ${okB.stderr}`);
    const badB = verifyB(packages('verificar-b-otra', all, [['digitalisimo-elements-b-0.0.1.zip', join(work, 'b.zip')]]));
    check(0 !== badB.status && /no es de la versión de Elements/.test(badB.stderr), 'verify-release rechaza una versión B de otra versión.');
    const plain = join(work, 'b-plain.zip');
    copyFileSync(zips.get('digitalisimo-elements'), plain);
    const notB = verifyB(packages('verificar-b-normal', all, [[bName, plain]]));
    check(0 !== notB.status && /debe contener digitalisimo-elements\/marca\/indice\.php/.test(notB.stderr), 'verify-release rechaza como versión B un ZIP que no es el transformado.');
  }
} finally {
  rmSync(work, { recursive: true, force: true });
}
console.log('Índice de la Release: nueve plugins en «plugins», el tema en «themes» con sus requisitos, verify-release exige los diez ZIP y, con --installer, el instalador de Elements (fuera del índice).');
