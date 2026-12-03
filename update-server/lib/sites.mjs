// Sitios del hosting: la lista de dominios (la escribe la conversación SERVIDOR o un temporizador desde Webuzo), los
// revocados (los escribe admin.mjs) y el registro de claves (lo escribe sólo este servidor; guarda el SHA-256 de cada
// clave, nunca la clave).
import { createHash, timingSafeEqual } from 'node:crypto';
import { existsSync, mkdirSync, readFileSync, renameSync, statSync, writeFileSync } from 'node:fs';
import { dirname } from 'node:path';
import { isIP } from 'node:net';

const HOST_RE = /^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{0,62}$/;

/**
 * Dominio que envía un sitio → { host, id }. `host` es el nombre tal cual (para la comprobación), `id` la identidad
 * de la clave: sin «www.», porque `www.cliente.mx` y `cliente.mx` son el mismo sitio. null si no es un dominio.
 */
export function normalizeDomain(raw) {
  const host = String(raw || '').trim().toLowerCase().replace(/\.$/, '');
  if (!host || isIP(host) || !HOST_RE.test(host) || host === 'localhost' || host.endsWith('.localhost')) return null;
  return { host, id: host.startsWith('www.') ? host.slice(4) : host };
}

/** Archivo de texto con un dominio por línea (# comentarios). Se vuelve a leer cuando cambia (máximo cada 5 s). */
export class DomainFile {
  constructor(path, { wildcards = true, interval = 5000 } = {}) {
    this.path = path;
    this.wildcards = wildcards;
    this.interval = interval;
    this.checked = 0;
    this.mtime = -1;
    this.exact = new Set();
    this.suffixes = [];
  }

  reload(force = false) {
    const now = Date.now();
    if (!force && now - this.checked < this.interval) return;
    this.checked = now;
    let mtime = 0;
    try { mtime = statSync(this.path).mtimeMs; } catch { mtime = 0; }
    if (mtime === this.mtime && !force) return;
    this.mtime = mtime;
    this.exact = new Set();
    this.suffixes = [];
    if (!mtime) return;
    for (const line of readFileSync(this.path, 'utf8').split(/\r?\n/)) {
      const entry = line.replace(/#.*/, '').trim().toLowerCase();
      if (!entry) continue;
      if (this.wildcards && entry.startsWith('*.')) {
        const base = normalizeDomain(entry.slice(2));
        if (base) this.suffixes.push('.' + base.host);
        continue;
      }
      const domain = normalizeDomain(entry);
      if (domain) this.exact.add(domain.id);
    }
  }

  has(id) {
    this.reload();
    if (this.exact.has(id)) return true;
    return this.suffixes.some((suffix) => id.endsWith(suffix));
  }

  /** Dominios exactos de la lista (sin comodines), para el informe. */
  list() {
    this.reload(true);
    return [...this.exact].sort();
  }
}

export function hashKey(key) {
  return createHash('sha256').update(String(key)).digest('hex');
}

/** Comparación de huellas en tiempo constante. */
export function sameHash(a, b) {
  const x = Buffer.from(String(a), 'utf8');
  const y = Buffer.from(String(b), 'utf8');
  return x.length === y.length && timingSafeEqual(x, y);
}

/** Registro de claves: { version, sites: { [id]: { hash, created, ip, via, seen, seen_ip, helper } } }. */
export class Registry {
  constructor(path) {
    this.path = path;
    this.data = { version: 1, sites: {} };
    this.timer = null;
    if (existsSync(path)) {
      const parsed = JSON.parse(readFileSync(path, 'utf8'));
      if (parsed && typeof parsed === 'object' && parsed.sites && typeof parsed.sites === 'object') this.data = { version: 1, sites: parsed.sites };
    }
  }

  get(id) {
    return Object.prototype.hasOwnProperty.call(this.data.sites, id) ? this.data.sites[id] : null;
  }

  count() {
    return Object.keys(this.data.sites).length;
  }

  /** Clave nueva para un dominio (la anterior deja de valer). Se guarda en el acto. */
  issue(id, key, info) {
    this.data.sites[id] = { hash: hashKey(key), created: new Date().toISOString(), ip: info.ip, via: info.via, seen: null, seen_ip: null, helper: info.helper || null };
    this.flush();
  }

  /** Último acceso: se guarda con retraso (no un archivo por petición). */
  touch(id, ip, helper) {
    const site = this.get(id);
    if (!site) return;
    site.seen = new Date().toISOString();
    site.seen_ip = ip;
    if (helper) site.helper = helper;
    if (!this.timer) {
      this.timer = setTimeout(() => { this.timer = null; this.flush(); }, 2000);
      this.timer.unref?.();
    }
  }

  flush() {
    if (this.timer) { clearTimeout(this.timer); this.timer = null; }
    mkdirSync(dirname(this.path), { recursive: true });
    const temp = `${this.path}.${process.pid}.tmp`;
    writeFileSync(temp, JSON.stringify(this.data, null, 2) + '\n', { mode: 0o600 });
    renameSync(temp, this.path);
  }
}

/** Revocar o restaurar un dominio en el archivo de revocados (lo usa admin.mjs; el servidor sólo lo lee). */
export function setRevoked(path, raw, revoked) {
  const domain = normalizeDomain(raw);
  if (!domain) throw new Error(`Dominio inválido: ${raw}`);
  const lines = existsSync(path) ? readFileSync(path, 'utf8').split(/\r?\n/) : [];
  const kept = lines.filter((line) => {
    if (!line.trim()) return false;
    const entry = normalizeDomain(line.replace(/#.*/, '').trim());
    return !entry || entry.id !== domain.id;
  });
  if (revoked) kept.push(domain.id);
  mkdirSync(dirname(path), { recursive: true });
  writeFileSync(path, kept.length ? kept.join('\n') + '\n' : '');
  return domain.id;
}

/**
 * Claves de operador (una por herramienta interna del hosting, p. ej. el filtro de Softaculous que instala los plugins
 * en cada WordPress nuevo): archivo con «<etiqueta> <sha256 de la clave>» por línea. Sólo descargan; no tienen dominio.
 * Se vuelve a leer cuando cambia; borrar la línea revoca la clave.
 */
export class OperatorFile {
  constructor(path, { interval = 5000 } = {}) {
    this.path = path;
    this.interval = interval;
    this.checked = 0;
    this.mtime = -1;
    this.keys = new Map();
  }

  reload() {
    const now = Date.now();
    if (now - this.checked < this.interval) return;
    this.checked = now;
    let mtime = 0;
    try { mtime = statSync(this.path).mtimeMs; } catch { mtime = 0; }
    if (mtime === this.mtime) return;
    this.mtime = mtime;
    this.keys = new Map();
    if (!mtime) return;
    for (const line of readFileSync(this.path, 'utf8').split(/\r?\n/)) {
      const match = line.replace(/#.*/, '').trim().match(/^([a-z0-9][a-z0-9_-]{0,40})\s+([a-f0-9]{64})$/);
      if (match) this.keys.set(match[1], match[2]);
    }
  }

  check(label, key) {
    this.reload();
    const hash = this.keys.get(String(label));
    return Boolean(hash) && sameHash(hash, hashKey(key));
  }
}

/** Crea (o reemplaza) la clave de un operador; devuelve la clave, que no se guarda en ningún lado. */
export function issueOperator(path, label, key) {
  if (!/^[a-z0-9][a-z0-9_-]{0,40}$/.test(label)) throw new Error('Etiqueta inválida: minúsculas, números, - y _');
  const lines = existsSync(path) ? readFileSync(path, 'utf8').split(/\r?\n/) : [];
  const kept = lines.filter((line) => line.trim() && line.replace(/#.*/, '').trim().split(/\s+/)[0] !== label);
  kept.push(`${label} ${hashKey(key)}`);
  mkdirSync(dirname(path), { recursive: true });
  writeFileSync(path, kept.join('\n') + '\n', { mode: 0o600 });
  return key;
}
