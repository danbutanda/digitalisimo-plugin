// Comparación visual del front entre dos corridas de brand-zero-trace.sh (fase 3 de docs/MARCA_PROPIA.md): «antes»
// (paquete de siempre) y «después» (paquete transformado, con la marca apagada o encendida).
// - DOM calculado (visual-<página>.json): mismos elementos en el mismo orden, con la misma caja (±1 px) y los mismos
//   estilos calculados; los nombres de clase se comparan normalizados (elementor-x y dg-x cuentan igual).
// - Píxeles (visual-<página>.png): en Chrome, con un lienzo; deja diff-<página>.png con lo distinto en rojo.
// Uso: node compare.cjs <dir-antes> <dir-despues> [<dir-salida>]   (PUPPETEER_PATH, CHROME). Sale 1 si algo difiere
// fuera de la tolerancia (0,1 % de píxeles: el contador de la plantilla de venta cambia con el reloj).
const fs = require('fs');
const path = require('path');
const [a, b, outDir = b] = process.argv.slice(2);
const puppeteer = require(path.join(process.env.PUPPETEER_PATH || '', 'puppeteer-core'));
const slugs = fs.readdirSync(a).filter((f) => /^visual-.*\.json$/.test(f) && f !== 'visual-fuera.json').map((f) => f.slice(7, -5));
const report = {};
let bad = 0;
(async () => {
  const browser = await puppeteer.launch({ executablePath: process.env.CHROME || '/usr/bin/google-chrome', headless: 'new', args: ['--no-sandbox'] });
  const page = await browser.newPage();
  for (const slug of slugs) {
    const r = { dom: {}, pixeles: {} };
    const da = JSON.parse(fs.readFileSync(`${a}/visual-${slug}.json`, 'utf8'));
    const db = fs.existsSync(`${b}/visual-${slug}.json`) ? JSON.parse(fs.readFileSync(`${b}/visual-${slug}.json`, 'utf8')) : [];
    const diffs = [];
    for (let i = 0; i < Math.max(da.length, db.length); i++) {
      const x = da[i];
      const y = db[i];
      if (!x || !y) { diffs.push({ i, falta: x ? 'después' : 'antes', el: (x || y).t + '.' + (x || y).c }); continue; }
      const d = [];
      if (x.t !== y.t || x.c !== y.c) d.push(`etiqueta ${x.t}.${x.c} ≠ ${y.t}.${y.c}`);
      if (x.r.some((v, k) => Math.abs(v - y.r[k]) > 1)) d.push(`caja ${x.r.join(',')} ≠ ${y.r.join(',')}`);
      for (const k of new Set([...Object.keys(x.s), ...Object.keys(y.s)])) if (x.s[k] !== y.s[k]) d.push(`${k}: ${x.s[k]} ≠ ${y.s[k]}`);
      if (d.length) diffs.push({ i, el: `${x.t}.${x.c}`.slice(0, 100), d: d.slice(0, 6) });
    }
    r.dom = { elementos: [da.length, db.length], distintos: diffs.length, ejemplos: diffs.slice(0, 15) };
    const pa = `${a}/visual-${slug}.png`;
    const pb = `${b}/visual-${slug}.png`;
    if (fs.existsSync(pa) && fs.existsSync(pb)) {
      const res = await page.evaluate(async (ua, ub) => {
        const load = (u) => new Promise((ok, ko) => { const i = new Image(); i.onload = () => ok(i); i.onerror = ko; i.src = u; });
        const [ia, ib] = await Promise.all([load(ua), load(ub)]);
        const w = Math.max(ia.width, ib.width);
        const h = Math.max(ia.height, ib.height);
        const ctx = (img) => { const c = document.createElement('canvas'); c.width = w; c.height = h; const x = c.getContext('2d'); x.fillStyle = '#fff'; x.fillRect(0, 0, w, h); x.drawImage(img, 0, 0); return x.getImageData(0, 0, w, h); };
        const A = ctx(ia);
        const B = ctx(ib);
        const c = document.createElement('canvas'); c.width = w; c.height = h; const o = c.getContext('2d'); o.drawImage(ib, 0, 0); o.fillStyle = 'rgba(255,255,255,0.75)'; o.fillRect(0, 0, w, h);
        const D = o.getImageData(0, 0, w, h);
        let n = 0;
        for (let p = 0; p < A.data.length; p += 4) {
          if (Math.abs(A.data[p] - B.data[p]) + Math.abs(A.data[p + 1] - B.data[p + 1]) + Math.abs(A.data[p + 2] - B.data[p + 2]) > 24) { n++; D.data[p] = 255; D.data[p + 1] = 0; D.data[p + 2] = 0; D.data[p + 3] = 255; }
        }
        o.putImageData(D, 0, 0);
        return { tamaño: [[ia.width, ia.height], [ib.width, ib.height]], distintos: n, total: w * h, diff: c.toDataURL('image/png') };
      }, 'data:image/png;base64,' + fs.readFileSync(pa).toString('base64'), 'data:image/png;base64,' + fs.readFileSync(pb).toString('base64'));
      fs.writeFileSync(`${outDir}/diff-${slug}.png`, Buffer.from(res.diff.split(',')[1], 'base64'));
      r.pixeles = { tamaño: res.tamaño, distintos: res.distintos, porcentaje: +(100 * res.distintos / res.total).toFixed(4) };
    }
    const ok = r.dom.distintos === 0 && (r.pixeles.porcentaje ?? 0) <= 0.1;
    if (!ok) bad++;
    report[slug] = r;
    console.log(`${ok ? 'ok   ' : 'DIFIERE'} · ${slug}: DOM ${r.dom.elementos.join(' → ')} elementos, ${r.dom.distintos} distintos; píxeles ${r.pixeles.distintos ?? '?'} distintos (${r.pixeles.porcentaje ?? '?'} %)`);
    for (const e of r.dom.ejemplos.slice(0, 6)) console.log(`    ${JSON.stringify(e).slice(0, 400)}`);
  }
  await browser.close();
  fs.writeFileSync(`${outDir}/comparacion.json`, JSON.stringify(report, null, 1));
  process.exit(bad ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(2); });
