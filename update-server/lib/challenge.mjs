// Comprobación de que quien pide la clave controla el WordPress del sitio: el servidor pide
// https://<dominio><ruta>/?digitalisimo_update_challenge=<N> y el sitio, sólo mientras su registro está pendiente,
// responde HMAC-SHA256(N, token) con el token que envió al registrarse.
// Nunca se conecta a una red interna ni a sí mismo: el nombre se resuelve aquí una vez por salto, todas sus direcciones
// deben estar permitidas (públicas y fuera de CHALLENGE_BLOCK_IPS) y la conexión va a esa misma dirección (sin segunda
// resolución). Las redirecciones sólo valen dentro del mismo dominio (o su www) y conservando el reto. Todo el reto
// tiene un tiempo total.
import { createHmac, randomBytes, timingSafeEqual } from 'node:crypto';
import { lookup as dnsLookup } from 'node:dns/promises';
import http from 'node:http';
import https from 'node:https';
import { inRanges, isPublicIp, parseCidrList } from './net.mjs';

export const QUERY = 'digitalisimo_update_challenge';
const MAX_BODY = 1024;
const MAX_REDIRECTS = 3;

export function expectedAnswer(nonce, token) {
  return createHmac('sha256', String(token)).update(String(nonce)).digest('hex');
}

/** ¿`next` es el mismo sitio que `host`? (igual, o la variante con o sin «www.»). */
function sameSite(host, next) {
  const bare = (name) => (name.startsWith('www.') ? name.slice(4) : name);
  return bare(host) === bare(next);
}

/** Una petición GET (sin seguir redirecciones) a `url`; devuelve { status, location, body }. */
function get(url, { testOrigin, timeout, signal, resolveAddress, ports }) {
  return new Promise((resolve, reject) => {
    const target = new URL(url);
    const options = { method: 'GET', headers: { 'User-Agent': 'digitalisimo-actualizaciones', Accept: 'text/plain' }, timeout, signal };
    const onResponse = (response) => {
      const chunks = [];
      let size = 0;
      let done = false;
      const finish = (body) => { if (!done) { done = true; resolve({ status: response.statusCode, location: response.headers.location || '', body }); } };
      response.on('data', (chunk) => {
        size += chunk.length;
        if (size > MAX_BODY) { finish(''); response.destroy(); return; }
        chunks.push(chunk);
      });
      response.on('end', () => finish(Buffer.concat(chunks).toString('utf8')));
      response.on('error', (error) => { if (!done) reject(error); });
    };
    const send = (request) => {
      request.on('timeout', () => request.destroy(new Error('tiempo agotado')));
      request.on('error', reject);
      request.end();
    };
    if (testOrigin) {
      // Pruebas de integración del servidor: todo va al origen local de prueba, con el dominio en Host.
      const origin = new URL(testOrigin);
      send(http.request({ ...options, host: origin.hostname, port: origin.port, path: target.pathname + target.search, headers: { ...options.headers, Host: target.host } }, onResponse));
      return;
    }
    resolveAddress(target.hostname).then((address) => {
      const scheme = target.protocol === 'https:' ? 'https' : 'http';
      send((scheme === 'https' ? https : http).request({
        ...options,
        host: target.hostname,
        port: target.port || ports[scheme],
        path: target.pathname + target.search,
        servername: target.hostname,
        headers: { ...options.headers, Host: target.host },
        // La conexión va a la dirección ya comprobada.
        lookup: (_name, opts, callback) => (opts && opts.all ? callback(null, [{ address: address.address, family: address.family }]) : callback(null, address.address, address.family)),
      }, onResponse));
    }, reject);
  });
}

/**
 * ¿Responde el WordPress de `host` (en `path`, '' o '/blog') al reto con el token? Prueba https y, si la conexión falla
 * (no si responde otra cosa), http. Opciones de prueba: `lookup`, `allowAddress`, `ports`.
 */
export async function verifyChallenge(host, token, { path = '', testOrigin = '', timeout = 8000, totalMs = 15000, blockIps = '', lookup, allowAddress, ports = { https: 443, http: 80 } } = {}) {
  const nonce = randomBytes(32).toString('hex');
  const expected = Buffer.from(expectedAnswer(nonce, token));
  const blocked = typeof blockIps === 'string' ? parseCidrList(blockIps) : blockIps;
  const allowed = (ip) => (allowAddress ? allowAddress(ip) : isPublicIp(ip)) && !inRanges(ip, blocked);
  const resolveAll = lookup || ((name) => dnsLookup(name, { all: true, verbatim: true }));
  const resolveAddress = async (name) => {
    const addresses = await resolveAll(name);
    if (!addresses.length) throw new Error('sin dirección');
    // Todas deben estar permitidas: un nombre con una sola dirección interna ya es sospechoso.
    if (addresses.some((entry) => !allowed(entry.address))) throw new Error('dirección no permitida');
    return addresses[0];
  };
  const controller = new AbortController();
  const timer = setTimeout(() => controller.abort(), totalMs);
  timer.unref?.();
  const attempt = async (scheme) => {
    let url = `${scheme}://${host}${path}/?${QUERY}=${nonce}`;
    for (let hop = 0; hop <= MAX_REDIRECTS; hop++) {
      const response = await get(url, { testOrigin, timeout, signal: controller.signal, resolveAddress, ports });
      if (response.status >= 300 && response.status < 400 && response.location) {
        const next = new URL(response.location, url);
        if (next.protocol !== 'https:' && next.protocol !== 'http:') return false;
        // Sólo dentro del mismo sitio (o su www) y conservando el reto (WordPress redirige a su dirección canónica con la consulta).
        if (!sameSite(host, next.hostname) || next.searchParams.get(QUERY) !== nonce) return false;
        url = next.href;
        continue;
      }
      if (response.status !== 200) return false;
      const answer = Buffer.from(response.body.trim());
      return answer.length === expected.length && timingSafeEqual(answer, expected);
    }
    return false;
  };
  try {
    try {
      return await attempt('https');
    } catch (error) {
      if (controller.signal.aborted || /no permitida|sin dirección/.test(error.message)) return false;
      return await attempt('http');
    }
  } catch {
    return false;
  } finally {
    clearTimeout(timer);
    controller.abort();
  }
}
