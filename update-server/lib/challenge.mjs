// Comprobación de que quien pide la clave controla el WordPress del dominio: el servidor pide
// https://<dominio>/?digitalisimo_update_challenge=<N> y el sitio, sólo mientras su registro está pendiente, responde
// HMAC-SHA256(N, token) con el token que envió al registrarse. Nunca se conecta a una red interna: el nombre se
// resuelve aquí, se rechaza toda dirección no pública y la conexión va a esa misma dirección (sin segunda resolución).
import { createHmac, randomBytes, timingSafeEqual } from 'node:crypto';
import { lookup } from 'node:dns/promises';
import http from 'node:http';
import https from 'node:https';
import { isPublicIp } from './net.mjs';

export const QUERY = 'digitalisimo_update_challenge';
const MAX_BODY = 1024;
const MAX_REDIRECTS = 3;

export function expectedAnswer(nonce, token) {
  return createHmac('sha256', String(token)).update(String(nonce)).digest('hex');
}

async function publicAddress(host) {
  const addresses = await lookup(host, { all: true, verbatim: true });
  if (!addresses.length) throw new Error('sin dirección');
  // Todas deben ser públicas: un nombre con una sola dirección interna ya es sospechoso.
  if (addresses.some((entry) => !isPublicIp(entry.address))) throw new Error('dirección no pública');
  return addresses[0];
}

/** Una petición GET (sin seguir redirecciones) a `url`; devuelve { status, location, body }. */
function get(url, { testOrigin, timeout }) {
  return new Promise((resolve, reject) => {
    const target = new URL(url);
    const options = { method: 'GET', headers: { 'User-Agent': 'digitalisimo-actualizaciones', Accept: 'text/plain' }, timeout };
    let client;
    const start = (address) => {
      client = (target.protocol === 'https:' ? https : http).request({
        ...options,
        host: target.hostname,
        port: target.port || undefined,
        path: target.pathname + target.search,
        servername: target.hostname,
        // La conexión va a la dirección ya comprobada.
        lookup: (_name, opts, callback) => (opts && opts.all ? callback(null, [{ address: address.address, family: address.family }]) : callback(null, address.address, address.family)),
      }, onResponse);
      client.on('timeout', () => client.destroy(new Error('tiempo agotado')));
      client.on('error', reject);
      client.end();
    };
    const onResponse = (response) => {
      const chunks = [];
      let size = 0;
      response.on('data', (chunk) => {
        size += chunk.length;
        if (size > MAX_BODY) { response.destroy(); return; }
        chunks.push(chunk);
      });
      response.on('end', () => resolve({ status: response.statusCode, location: response.headers.location || '', body: Buffer.concat(chunks).toString('utf8') }));
      response.on('error', reject);
      response.on('close', () => { if (size > MAX_BODY) resolve({ status: response.statusCode, location: '', body: '' }); });
    };
    if (testOrigin) {
      // Pruebas: todo va al origen local de prueba, con el dominio en Host.
      const origin = new URL(testOrigin);
      client = http.request({ ...options, host: origin.hostname, port: origin.port, path: target.pathname + target.search, headers: { ...options.headers, Host: target.host } }, onResponse);
      client.on('timeout', () => client.destroy(new Error('tiempo agotado')));
      client.on('error', reject);
      client.end();
      return;
    }
    publicAddress(target.hostname).then(start, reject);
  });
}

/**
 * ¿Responde `host` al reto con el token? Prueba https y, si la conexión falla (no si responde otra cosa), http.
 * Sigue hasta 3 redirecciones, cada una con la misma comprobación de dirección pública.
 */
export async function verifyChallenge(host, token, { testOrigin = '', timeout = 8000 } = {}) {
  const nonce = randomBytes(32).toString('hex');
  const expected = Buffer.from(expectedAnswer(nonce, token));
  const attempt = async (scheme) => {
    let url = `${scheme}://${host}/?${QUERY}=${nonce}`;
    for (let hop = 0; hop <= MAX_REDIRECTS; hop++) {
      const response = await get(url, { testOrigin, timeout });
      if (response.status >= 300 && response.status < 400 && response.location) {
        const next = new URL(response.location, url);
        if (next.protocol !== 'https:' && next.protocol !== 'http:') return false;
        // La redirección debe conservar el reto (WordPress redirige a la versión canónica del dominio con la consulta).
        if (next.searchParams.get(QUERY) !== nonce) return false;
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
    return await attempt('https');
  } catch {
    try { return await attempt('http'); } catch { return false; }
  }
}
