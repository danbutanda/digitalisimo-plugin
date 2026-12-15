// Versión B de DIGITALÍSIMO Elements (docs/MARCA_PROPIA.md, «Fase 4»): la Release publica el paquete transformado
// (MARCA_PAQUETE=1 bash scripts/build-packages.sh), que ya no es una copia del árbol del repositorio: el núcleo va en
// motor/, lo no PHP que dice «elementor» se publica transformado y renombrado, y sus originales van en
// marca/originales.php. tests/validate-suite.mjs lo comprueba con esto en lugar de comparar elementor/ con el manifiesto:
//
//   - cada archivo del ZIP es idéntico al del repositorio (elementor/ → motor/), o es uno de los que el empaquetado cambia
//     a propósito (publicado con otro nombre o transformado según marca/indice.php, documento o JSON pasado a .php con
//     el mismo contenido, lo que el servidor lee con la palabra enmascarada, fuentes corregidas del mismo tamaño,
//     archivos generados de marca/);
//   - cada archivo del repositorio que va en el paquete está en el ZIP o en el índice (nada se pierde);
//   - cada original de marca/originales.php es byte a byte el del repositorio (con la marca apagada el sitio sirve esos);
//   - marca/arbol.php es la huella del ZIP terminado (scripts/marca-arbol.mjs --zip).
import { execFileSync } from 'node:child_process';
import { createHash } from 'node:crypto';
import { existsSync, mkdtempSync, readdirSync, readFileSync, rmSync, statSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, relative } from 'node:path';
import { inflateRawSync } from 'node:zlib';

const GUARD = '<?php __halt_compiler();\n';
// Lo que el servidor lee por su ruta y el empaquetado publica con la palabra enmascarada (SERVER_READ de
// scripts/marca-empaquetar.mjs).
const SERVER_READ = [/^motor\/assets\/shapes\/.*\.svg$/, /\.twig$/, /^motor\/modules\/mcp\/static-resources\//, /^modules\/digitalisimo-sales\/(templates|data)\//];
// Generados por el empaquetado (no existen en el repositorio).
const GENERATED = new Set(['marca/indice.php', 'marca/paquete.php', 'marca/originales.php', 'marca/arbol.php', 'marca/reglas.php', 'marca/vocabulario.php', 'motor/digitalisimo-core.php']);
// Del repositorio que el paquete B no lleva con su nombre: el manifiesto (sale como motor/digitalisimo-core.php), las
// reglas y el vocabulario (marca/*.php), y el espejo del prototipo de la fase 0 que marca-empaquetar.mjs borra.
const NOT_SHIPPED = [/^motor\/digitalisimo-core\.json$/, /^marca\/(reglas|vocabulario)\.json$/, /^marca\/(motor|assets|modules)\//, /^bdthemes-element-pack\//, /(^|\/)\.DS_Store$/];

/** Desenmascara lo que el servidor lee (mask() de scripts/marca-empaquetar.mjs), salvo Twig, que se compara por tamaño de contenido. */
function unmask(text) {
  return text.replace(/\u200d/g, '').replace(/&#(101|69);(lementor)/gi, (m, c, rest) => String.fromCharCode(Number(c)) + rest).replace(/\\u00(65|45)(lementor)/gi, (m, c, rest) => String.fromCharCode(parseInt(c, 16)) + rest);
}

function walk(dir, base = dir, out = []) {
  for (const name of readdirSync(dir)) {
    const path = join(dir, name);
    if (statSync(path).isDirectory()) walk(path, base, out);
    else out.push(relative(base, path).split('\\').join('/'));
  }
  return out;
}

/**
 * @param {{ zip: string, dir: string, folder?: string }} options  ZIP de Elements, carpeta del repositorio y carpeta del ZIP.
 * @returns {string} resumen para la consola; lanza un Error con lo que no cuadra.
 */
export function checkElementsVersionB({ zip, dir, folder = dir }) {
  const repoPath = (rel) => join(dir, rel.startsWith('motor/') ? `elementor/${rel.slice(6)}` : rel);
  const tmp = mkdtempSync(join(tmpdir(), 'digi-elements-b-'));
  try {
    execFileSync('unzip', ['-q', zip, '-d', tmp]);
    const root = join(tmp, folder);
    if (existsSync(join(root, 'elementor'))) throw new Error('Versión B: el ZIP de Elements todavía lleva la carpeta elementor/ (debe ir como motor/).');
    for (const required of GENERATED) if (!existsSync(join(root, required))) throw new Error(`Versión B: falta ${required} en el ZIP de Elements.`);
    if (!/return 'b';/.test(readFileSync(join(root, 'marca/paquete.php'), 'utf8'))) throw new Error("Versión B: marca/paquete.php debe decir «b» (si no, el sitio usa elementor/ aunque el núcleo esté en motor/).");
    if (!readFileSync(join(root, 'marca/originales.php'), 'latin1').startsWith('<?php exit;')) throw new Error('Versión B: marca/originales.php debe empezar con «<?php exit;» (pedido por URL no devuelve nada).');
    // Índice: ruta original → ruta publicada (null: no se publica). Las claves y los valores son literales PHP entre comillas simples.
    const index = new Map();
    const lit = "'((?:[^'\\\\]|\\\\.)*)'";
    const unq = (s) => s.replace(/\\(['\\])/g, '$1');
    for (const m of readFileSync(join(root, 'marca/indice.php'), 'utf8').matchAll(new RegExp(`${lit}=>(?:${lit}|null)`, 'g'))) index.set(unq(m[1]), m[2] === undefined ? null : unq(m[2]));
    if (index.size < 100) throw new Error(`Versión B: marca/indice.php trae sólo ${index.size} entradas.`);
    const published = new Set([...index.values()].filter((v) => typeof v === 'string'));
    // 1. Cada archivo del ZIP.
    const zipped = walk(root);
    // 1b. Cada nombre publicado del índice está en el ZIP: Package::deploy() y verify() lo buscan con ese nombre.
    const zippedNames = new Set(zipped);
    const missing = [...published].filter((rel) => !zippedNames.has(rel));
    if (missing.length) throw new Error(`Versión B: ${missing.length} archivos publicados según marca/indice.php no están en el ZIP (el despliegue de los originales fallaría): ${missing.slice(0, 5).join(', ')}`);
    const problems = [];
    let identical = 0, changed = 0;
    for (const rel of zipped) {
      if (GENERATED.has(rel) || published.has(rel)) { changed++; continue; }
      const body = readFileSync(join(root, rel));
      const source = repoPath(rel);
      if (existsSync(source) && body.equals(readFileSync(source))) { identical++; continue; }
      // Documento o JSON pasado a .php por build-packages.sh (docs_to_php, json_to_php): la guarda y el mismo contenido.
      const doc = rel.match(/^(.*\.(?:md|markdown|txt|json))\.php$/i);
      // Un documento que el empaquetado publicó con otro nombre (marca/indice.php) no puede cambiar de nombre después: el
      // índice apuntaría a un archivo que no está y el despliegue de los originales fallaría en cada sitio («la copia
      // quedó incompleta»). Lo comprueba también el punto 1b.
      if (doc && published.has(doc[1])) {
        problems.push(`${rel}: ${doc[1]} está publicado en marca/indice.php y pasó a .php después del empaquetado`);
        continue;
      }
      if (doc && existsSync(repoPath(doc[1]))) {
        const original = readFileSync(repoPath(doc[1]));
        const text = body.toString('utf8');
        if (text.startsWith(GUARD) && (body.subarray(Buffer.byteLength(GUARD)).equals(original) || (SERVER_READ.some((re) => re.test(doc[1])) && unmask(text.slice(GUARD.length)) === original.toString('utf8')))) { changed++; continue; }
        problems.push(`${rel} no es «<?php __halt_compiler();» y ${doc[1]} del repositorio`);
        continue;
      }
      if (existsSync(source) && SERVER_READ.some((re) => re.test(rel))) {
        const original = readFileSync(source, 'utf8');
        // Twig: las cadenas con la palabra se parten y los comentarios con ella se quitan; se acepta si sin la palabra
        // ni sus partes queda lo mismo.
        const loose = (t) => unmask(t).replace(/\('([^']*)' ~ '([^']*)'\)/g, "'$1$2'").replace(/\{#[\s\S]*?#\}/g, '');
        if (unmask(body.toString('utf8')) === original || (/\.twig$/.test(rel) && loose(body.toString('utf8')) === loose(original))) { changed++; continue; }
        problems.push(`${rel} (lo lee el servidor) no es el del repositorio con la palabra enmascarada`);
        continue;
      }
      // Fuentes con la palabra sólo en nombres de glifos: se corrigen en su lugar con una palabra del mismo largo.
      if (existsSync(source) && /^motor\/.*\.(ttf|otf|eot)$/i.test(rel) && body.length === statSync(source).size) { changed++; continue; }
      problems.push(existsSync(source) ? `${rel} es distinto del repositorio y no está en marca/indice.php` : `${rel} no existe en el repositorio ni lo genera el empaquetado`);
    }
    // 2. Cada archivo del repositorio que va en el paquete.
    const zippedSet = new Set(zipped);
    for (const rel of walk(dir).map((r) => (r.startsWith('elementor/') ? `motor/${r.slice(10)}` : r))) {
      if (NOT_SHIPPED.some((re) => re.test(rel)) || index.has(rel) || zippedSet.has(rel) || zippedSet.has(`${rel}.php`)) continue;
      problems.push(`${rel} del repositorio no está en el ZIP ni en marca/indice.php`);
    }
    // 3. Los originales que el sitio sirve con la marca apagada son los del repositorio.
    const originals = readFileSync(join(root, 'marca/originales.php'));
    const headerEnd = originals.indexOf(10);
    const listEnd = originals.indexOf(10, headerEnd + 1);
    const entries = JSON.parse(originals.subarray(headerEnd + 1, listEnd).toString('utf8'));
    const dataStart = listEnd + 1;
    for (const [rel, offset, zlen, len, sha] of entries) {
      const source = repoPath(rel);
      if (!existsSync(source)) { problems.push(`original ${rel} sin archivo en el repositorio`); continue; }
      const repo = readFileSync(source);
      const data = inflateRawSync(originals.subarray(dataStart + offset, dataStart + offset + zlen));
      if (repo.length !== len || data.length !== len || createHash('sha256').update(repo).digest('hex') !== sha || !data.equals(repo)) problems.push(`original ${rel} distinto del repositorio`);
      if (!index.has(rel)) problems.push(`original ${rel} sin entrada en marca/indice.php`);
    }
    if (problems.length) throw new Error(`Versión B: el ZIP de Elements no cuadra con el repositorio (${problems.length}): ${problems.slice(0, 8).join(' · ')}`);
    // 4. Huella del ZIP terminado.
    execFileSync(process.execPath, ['scripts/marca-arbol.mjs', '--zip', zip], { stdio: ['ignore', 'pipe', 'pipe'] });
    return `${zipped.length} archivos (${identical} idénticos al repositorio, ${changed} transformados o generados), ${entries.length} originales iguales al repositorio, marca/arbol.php al día`;
  } finally {
    rmSync(tmp, { recursive: true, force: true });
  }
}
