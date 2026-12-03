// Direcciones IP: rangos CIDR (IPv4 e IPv6), la IP real del cliente detrás de un proxy de confianza y qué
// direcciones son públicas (la comprobación del sitio nunca consulta una red interna).
import { isIP } from 'node:net';

/** «::ffff:1.2.3.4» (IPv4 dentro de IPv6, como la entrega Node en un socket doble) → «1.2.3.4». */
export function normalizeIp(raw) {
  let ip = String(raw || '').trim();
  if (ip.startsWith('[') && ip.endsWith(']')) ip = ip.slice(1, -1);
  const mapped = ip.match(/^::ffff:(\d{1,3}(?:\.\d{1,3}){3})$/i);
  if (mapped) ip = mapped[1];
  return isIP(ip) ? ip.toLowerCase() : '';
}

function v4ToBigInt(ip) {
  return ip.split('.').reduce((acc, part) => (acc << 8n) + BigInt(Number(part)), 0n);
}

function v6ToBigInt(ip) {
  let text = ip;
  // Una IPv4 al final («::ffff:1.2.3.4», «64:ff9b::1.2.3.4») se pasa a dos grupos hexadecimales.
  const tail = text.match(/(\d{1,3}(?:\.\d{1,3}){3})$/);
  if (tail) {
    const n = v4ToBigInt(tail[1]);
    text = text.slice(0, -tail[1].length) + ((n >> 16n) & 0xffffn).toString(16) + ':' + (n & 0xffffn).toString(16);
  }
  const [head, rest] = text.split('::');
  const left = head ? head.split(':') : [];
  const right = rest !== undefined && rest !== '' ? rest.split(':') : [];
  const fill = text.includes('::') ? 8 - left.length - right.length : 0;
  const groups = [...left, ...Array(fill).fill('0'), ...right];
  if (groups.length !== 8) throw new Error(`IPv6 inválida: ${ip}`);
  return groups.reduce((acc, group) => (acc << 16n) + BigInt(parseInt(group || '0', 16)), 0n);
}

/** «199.85.208.102», «199.85.208.0/24», «2001:db8::/32» → { family, base, bits }. Lanza un error si no es válido. */
export function parseCidr(text) {
  const [rawIp, rawBits] = String(text).trim().split('/');
  const ip = normalizeIp(rawIp);
  if (!ip) throw new Error(`Rango IP inválido: ${text}`);
  const family = isIP(ip);
  const max = family === 4 ? 32 : 128;
  const bits = rawBits === undefined ? max : Number(rawBits);
  if (!Number.isInteger(bits) || bits < 0 || bits > max || (rawBits !== undefined && !/^\d+$/.test(rawBits))) throw new Error(`Rango IP inválido: ${text}`);
  const value = family === 4 ? v4ToBigInt(ip) : v6ToBigInt(ip);
  const shift = BigInt(max - bits);
  return { text: `${ip}/${bits}`, family, bits, base: (value >> shift) << shift, shift };
}

/** Lista separada por comas o espacios → rangos. Vacía → []. */
export function parseCidrList(text) {
  return String(text || '').split(/[\s,]+/).filter(Boolean).map(parseCidr);
}

export function inRanges(rawIp, ranges) {
  const ip = normalizeIp(rawIp);
  if (!ip) return false;
  const family = isIP(ip);
  const value = family === 4 ? v4ToBigInt(ip) : v6ToBigInt(ip);
  return ranges.some((range) => range.family === family && (value >> range.shift) << range.shift === range.base);
}

/** ¿Se solapan dos listas de rangos? (una IP permitida no puede ser a la vez un proxy de confianza). */
export function rangesOverlap(a, b) {
  return a.some((x) => b.some((y) => {
    if (x.family !== y.family) return false;
    const wider = x.bits <= y.bits ? x : y;
    const narrower = wider === x ? y : x;
    return (narrower.base >> wider.shift) << wider.shift === wider.base;
  }));
}

/** ¿Cada rango de `inner` cabe entero en alguno de `outer`? (AUTO_REGISTER_IPS debe estar dentro de ALLOWED_IPS). */
export function rangesWithin(inner, outer) {
  return inner.every((x) => outer.some((y) => y.family === x.family && y.bits <= x.bits && (x.base >> y.shift) << y.shift === y.base));
}

/**
 * IP del cliente: la del socket, salvo que el socket sea un proxy de confianza (TRUSTED_PROXIES); entonces se recorre
 * X-Forwarded-For de derecha a izquierda y gana la primera IP que no es de confianza. Un X-Forwarded-For que llega
 * de otro lado se ignora: cualquiera puede escribirlo.
 */
export function clientIp(peer, forwardedFor, trusted) {
  const socketIp = normalizeIp(peer);
  if (!socketIp || !inRanges(socketIp, trusted)) return { ip: socketIp, ignoredForwarded: Boolean(forwardedFor) };
  const raw = String(forwardedFor || '').split(',').map((part) => part.trim()).filter(Boolean);
  const chain = raw.map((part) => normalizeIp(part));
  // Una entrada que no es una IP: el proxy no la escribió así; se rechaza la petición entera.
  if (chain.some((ip) => !ip)) return { ip: '', ignoredForwarded: false, invalid: true };
  for (let index = chain.length - 1; index >= 0; index--) {
    if (!inRanges(chain[index], trusted)) return { ip: chain[index], ignoredForwarded: false };
  }
  return { ip: chain[0] || socketIp, ignoredForwarded: false };
}

const PRIVATE_RANGES = parseCidrList([
  '0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16', '172.16.0.0/12', '192.0.0.0/24',
  '192.0.2.0/24', '192.168.0.0/16', '198.18.0.0/15', '198.51.100.0/24', '203.0.113.0/24', '224.0.0.0/4', '240.0.0.0/4',
  '::/128', '::1/128', '64:ff9b::/96', '100::/64', '2001:db8::/32', 'fc00::/7', 'fe80::/10', 'ff00::/8',
].join(','));

// IPv6 que envuelve o traduce una IPv4 (mapeada, compatible, 6to4, Teredo, NAT64) o de sitio: no se acepta ninguna,
// aunque la IPv4 de dentro sea pública (puede llevar a cualquier red).
const V6_WRAPPERS = parseCidrList('::ffff:0:0/96,::/96,2002::/16,2001::/32,64:ff9b::/96,64:ff9b:1::/48,fec0::/10');

/** Dirección de internet (ni red privada, ni bucle local, ni enlace local, ni documentación, ni multidifusión). */
export function isPublicIp(rawIp) {
  let text = String(rawIp || '').trim().toLowerCase();
  if (text.startsWith('[') && text.endsWith(']')) text = text.slice(1, -1);
  if (isIP(text) === 6) {
    const value = v6ToBigInt(text);
    if (V6_WRAPPERS.some((range) => (value >> range.shift) << range.shift === range.base)) return false;
  }
  const ip = normalizeIp(text);
  if (!ip) return false;
  return !inRanges(ip, PRIVATE_RANGES);
}
