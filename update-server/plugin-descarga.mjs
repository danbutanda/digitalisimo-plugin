// plugin.digitalisimo.net con interruptor de cierre (paso 4 de D-0038). Es el mismo servicio que hoy corre en la
// oficina (~/.local/share/digitalisimo-plugin-descarga/server.mjs, puerto 8771, túnel «Digitalisimo Server») más el
// interruptor DESCARGA_PUBLICA:
//   abierta (por omisión, igual que hoy): «/» y «/tools» → ZIP más reciente de DIGITALÍSIMO Tools; «/elements»,
//     «/backups», «/seo», «/ia-tools», «/migration» o «/migracion», «/tienda» o «/store», «/seguridad» o «/security», «/tema». Lo desconocido y
//     Hosting (privado) → página de la última Release.
//   cerrada: ninguna ruta lleva a GitHub ni a un ZIP; todas redirigen a DESCARGA_CERRADA_URL (https://digitalisimo.mx/).
// Se cambia de abierta a cerrada sólo en el paso 4, cuando el repositorio ya es privado (docs/ACTUALIZACIONES-PRIVADAS.md).
import http from 'node:http';
import { execFile } from 'node:child_process';
import { promisify } from 'node:util';
import { resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const run = promisify(execFile);

const REPO = 'https://github.com/danbutanda/digitalisimo-plugin';
const LATEST = REPO + '/releases/latest';
const DOWNLOAD_PREFIX = REPO + '/releases/download/';
const ALIAS = { '': 'tools', herramientas: 'tools', migracion: 'migration', ia: 'ia-tools', theme: 'tema', tienda: 'store', seguridad: 'security' };
const TTL = 5 * 60 * 1000;
const PRIVATE = new Set(['hosting']);

export function createDescarga({ mode = 'abierta', closedUrl = 'https://digitalisimo.mx/', registryUrl = REPO + '/releases/latest/download/digitalisimo-plugins.json', socks = '127.0.0.1:18080' } = {}) {
  if (mode !== 'abierta' && mode !== 'cerrada') throw new Error('DESCARGA_PUBLICA debe ser «abierta» o «cerrada»');
  if (!/^https:\/\/[^\s]+$/.test(closedUrl)) throw new Error('DESCARGA_CERRADA_URL debe ser https');
  let cache = { at: 0, data: null };

  async function registry() {
    if (cache.data && Date.now() - cache.at < TTL) return cache.data;
    try {
      const response = await fetch(registryUrl, { signal: AbortSignal.timeout(8000) });
      if (response.ok) { cache = { at: Date.now(), data: await response.json() }; return cache.data; }
    } catch {
      // Sin salida directa a GitHub: se intenta por el túnel temporal de abajo.
    }
    if (socks) {
      // Túnel temporal (github-tunel.service, SOCKS por la PC) mientras el router bloquea GitHub desde el servidor.
      try {
        const { stdout } = await run('curl', ['-sfL', '--socks5-hostname', socks, '-m', '15', registryUrl], { timeout: 20000 });
        cache = { at: Date.now(), data: JSON.parse(stdout) };
      } catch {
        // Se queda con el registro anterior (si lo hay).
      }
    }
    return cache.data;
  }

  function pick(data, slug) {
    if (!data) return null;
    if (slug === 'tema') {
      const themes = data.themes ? Object.values(data.themes) : [];
      return themes.length ? themes[0] : null;
    }
    return data.plugins ? data.plugins['digitalisimo-' + slug] || null : null;
  }

  async function target(path) {
    if (mode === 'cerrada') return closedUrl;
    const part = path.replace(/^\/+|\/+$/g, '').toLowerCase().replace(/\.zip$/, '');
    const slug = Object.prototype.hasOwnProperty.call(ALIAS, part) ? ALIAS[part] : part;
    if (!/^[a-z-]{1,30}$/.test(slug)) return LATEST;
    // Hosting es privado de DIGITALÍSIMO (pedido del dueño, 2026-11-27): se instala a mano, nunca por este enlace.
    if (PRIVATE.has(slug)) return LATEST;
    const item = pick(await registry(), slug);
    return item && typeof item.url === 'string' && item.url.startsWith(DOWNLOAD_PREFIX) ? item.url : LATEST;
  }

  return http.createServer(async (req, res) => {
    if (req.method !== 'GET' && req.method !== 'HEAD') {
      res.writeHead(405, { Allow: 'GET, HEAD' });
      return res.end();
    }
    let path = '/';
    try { path = new URL(req.url, 'https://plugin.digitalisimo.net').pathname; } catch { /* «/» */ }
    if (path === '/robots.txt') {
      res.writeHead(200, { 'Content-Type': 'text/plain; charset=utf-8' });
      return res.end('User-agent: *\nDisallow: /\n');
    }
    const to = await target(path);
    res.writeHead(302, { Location: to, 'Cache-Control': 'no-store' });
    res.end();
  });
}

if (process.argv[1] && resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
  const server = createDescarga({ mode: process.env.DESCARGA_PUBLICA || 'abierta', closedUrl: process.env.DESCARGA_CERRADA_URL || 'https://digitalisimo.mx/' });
  server.listen(Number(process.env.PORT || 8771), '127.0.0.1');
}
