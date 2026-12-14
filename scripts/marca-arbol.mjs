// Marca propia (docs/MARCA_PROPIA.md): `marca/arbol.php`, la huella del árbol publicado del paquete transformado
// (versión B) que «Salud del sitio» compara con lo instalado (`Package::tree_ok()`): la lista de rutas, su número y el
// sha256 de las líneas `<sha256>  <ruta>` (mismo algoritmo que scripts/elementor-core-tree.py), sin el propio arbol.php.
//
// La escribe scripts/marca-empaquetar.mjs sobre la copia transformada y, otra vez, scripts/build-packages.sh sobre el
// ZIP terminado: después de empaquetar, los documentos y los JSON pasan a `.php` (docs_to_php, json_to_php) y las rutas
// cambian; una huella de antes de eso deja a cada sitio con la versión B en «crítico».
//
// Uso:
//   node scripts/marca-arbol.mjs --escribir <carpeta del plugin>   escribe <carpeta>/marca/arbol.php
//   node scripts/marca-arbol.mjs --zip <archivo.zip>                comprueba que el arbol.php del ZIP es el de su
//                                                                   contenido (sale 1 si no, con las rutas que sobran o faltan)
import { readFileSync, writeFileSync, readdirSync, statSync, mkdtempSync, rmSync, existsSync } from 'node:fs';
import { join, relative } from 'node:path';
import { tmpdir } from 'node:os';
import { createHash } from 'node:crypto';
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';

export const ARBOL = 'marca/arbol.php';

const walk = (d, out = []) => { for (const n of readdirSync(d)) { const p = join(d, n); statSync(p).isDirectory() ? walk(p, out) : out.push(p); } return out; };
const phpValue = (v) => {
  if (typeof v === 'number') return String(v);
  if (typeof v === 'string') return `'${v.replace(/\\/g, '\\\\').replace(/'/g, "\\'")}'`;
  if (Array.isArray(v)) return `array(${v.map(phpValue).join(',')})`;
  return `array(${Object.entries(v).map(([k, x]) => `${phpValue(k)}=>${phpValue(x)}`).join(',')})`;
};

/** La huella del árbol de `dir` (sin arbol.php): `{ files, tree_sha256, paths }`. */
export function treeOf(dir) {
  const paths = walk(dir).map((f) => relative(dir, f).split('\\').join('/')).filter((r) => r !== ARBOL).sort();
  const list = paths.map((r) => `${createHash('sha256').update(readFileSync(join(dir, r))).digest('hex')}  ${r}\n`);
  return { files: list.length, tree_sha256: createHash('sha256').update(list.join('')).digest('hex'), paths };
}

/** El texto de arbol.php para esa huella. */
export const arbolPhp = (tree) => `<?php\n// Generado por scripts/marca-empaquetar.mjs.\nreturn ${phpValue(tree)};\n`;

/** Escribe `<dir>/marca/arbol.php` y devuelve la huella. */
export function writeTree(dir) {
  const tree = treeOf(dir);
  writeFileSync(join(dir, ARBOL), arbolPhp(tree));
  return tree;
}

/** Comprueba el arbol.php de un ZIP de la versión B contra su contenido: lista de problemas (vacía si está bien). */
export function checkZip(zip) {
  const tmp = mkdtempSync(join(tmpdir(), 'digi-arbol-'));
  try {
    execFileSync('unzip', ['-q', zip, '-d', tmp]);
    const top = readdirSync(tmp);
    if (top.length !== 1) return [`el ZIP debe tener una sola carpeta en la raíz (tiene ${top.length})`];
    const dir = join(tmp, top[0]);
    if (!existsSync(join(dir, ARBOL))) return [`el ZIP no lleva ${ARBOL}`];
    const have = readFileSync(join(dir, ARBOL), 'utf8');
    const tree = treeOf(dir);
    if (have === arbolPhp(tree)) return [];
    const listed = new Set([...((have.match(/'paths'=>array\(([\s\S]*)\)\)/) || [])[1] || '').matchAll(/'((?:[^'\\]|\\.)*)'/g)].map((m) => m[1].replace(/\\(['\\])/g, '$1')));
    const real = new Set(tree.paths);
    const missing = [...listed].filter((p) => !real.has(p));
    const extra = [...real].filter((p) => !listed.has(p));
    return [`${ARBOL} no es la huella del contenido del ZIP (${listed.size} rutas en arbol.php, ${real.size} en el ZIP)`]
      .concat(missing.length ? [`faltan en el ZIP ${missing.length}: ${missing.slice(0, 8).join(', ')}`] : [])
      .concat(extra.length ? [`no están en arbol.php ${extra.length}: ${extra.slice(0, 8).join(', ')}`] : [])
      .concat(!missing.length && !extra.length ? ['las mismas rutas con otro contenido (o otra huella)'] : []);
  } finally {
    rmSync(tmp, { recursive: true, force: true });
  }
}

if (process.argv[1] && fileURLToPath(import.meta.url) === process.argv[1]) {
  const [mode, target] = process.argv.slice(2);
  if ('--escribir' === mode && target) {
    const tree = writeTree(target);
    console.log(`${ARBOL} escrito: ${tree.files} archivos, ${tree.tree_sha256.slice(0, 12)}.`);
  } else if ('--zip' === mode && target) {
    const problems = checkZip(target);
    if (problems.length) {
      console.log(`FALLA ${target.split('/').pop()}: ${problems.join(' · ')}`);
      process.exit(1);
    }
    console.log(`${ARBOL} de ${target.split('/').pop()} coincide con su contenido.`);
  } else {
    console.log('Uso: node scripts/marca-arbol.mjs --escribir <carpeta> | --zip <archivo.zip>');
    process.exit(2);
  }
}
