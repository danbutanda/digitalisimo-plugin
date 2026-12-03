// Releases de GitHub con un token de SÓLO LECTURA del repositorio (privado o público). El token viaja sólo a la API
// de GitHub: nunca al almacenamiento al que GitHub redirige las descargas, nunca a un sitio, nunca a un registro.
// Los archivos se guardan en disco por su huella (DATA_DIR/cache/sha256/<hex>), se comprueban contra el SHA-256 que
// publica GitHub y se vuelven a comprobar si el archivo cambió en disco; se sirven idénticos byte a byte.
import { createHash } from 'node:crypto';
import { createReadStream, createWriteStream, existsSync, mkdirSync, readdirSync, renameSync, statSync, unlinkSync, utimesSync } from 'node:fs';
import { join } from 'node:path';
import { Readable, Transform } from 'node:stream';
import { pipeline } from 'node:stream/promises';

export const TAG_RE = /^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$/;
export const ASSET_RE = /^[A-Za-z0-9][A-Za-z0-9._-]{0,127}$/;

export class GitHubError extends Error {
  constructor(status, message) {
    super(message);
    this.status = status;
  }
}

const LATEST_TTL = 5 * 60 * 1000;
const STALE_MAX = 24 * 60 * 60 * 1000;
const LIST_SIZE = 100;
const CACHE_DAYS = 30;

export class GitHub {
  constructor({ api = 'https://api.github.com', repo, token, dataDir, log = () => {}, fetchImpl = fetch, latestTtlMs = LATEST_TTL, listTtlMs = LATEST_TTL }) {
    if (!/^[A-Za-z0-9_.-]+\/[A-Za-z0-9_.-]+$/.test(repo || '')) throw new Error('GITHUB_REPO inválido');
    this.api = api.replace(/\/+$/, '');
    this.repo = repo;
    this.token = token || '';
    this.cacheDir = join(dataDir, 'cache', 'sha256');
    this.log = log;
    this.fetch = fetchImpl;
    this.latestTtl = latestTtlMs;
    this.listTtl = listTtlMs;
    this.latestCache = null;
    this.listCache = null;
    this.inflight = new Map();
    /** Archivos ya comprobados en este proceso: ruta → «mtime:tamaño» con que se comprobó. */
    this.verified = new Map();
    /** Huella de un archivo de una Release sin SHA-256 publicado (calculada al bajarlo): «etiqueta/archivo» → hex. */
    this.computed = new Map();
    // Las descargas sólo se aceptan por https (o por http si la propia API es http: las pruebas locales).
    this.insecureOk = this.api.startsWith('http://');
  }

  headers(accept = 'application/vnd.github+json') {
    const headers = { Accept: accept, 'User-Agent': 'digitalisimo-actualizaciones', 'X-GitHub-Api-Version': '2022-11-28' };
    if (this.token) headers.Authorization = `Bearer ${this.token}`;
    return headers;
  }

  async json(path) {
    let response;
    try {
      response = await this.fetch(`${this.api}/repos/${this.repo}${path}`, { headers: this.headers(), redirect: 'follow', signal: AbortSignal.timeout(15000) });
    } catch (error) {
      throw new GitHubError(502, `GitHub no respondió (${error.name})`);
    }
    if (!response.ok) {
      await response.body?.cancel();
      if (response.status === 401) this.log({ ev: 'github', st: 401, r: 'token rechazado: revisa GITHUB_TOKEN (vencido o sin permiso)' });
      throw new GitHubError(response.status === 404 ? 404 : 502, `GitHub respondió ${response.status}`);
    }
    return response.json();
  }

  /**
   * Última Release (5 min en memoria; si GitHub falla, la anterior hasta 24 h). Una Release a medio subir (sin índice, o
   * con un archivo del índice que aún no está) no se toma: se sigue con la anterior.
   */
  async latest() {
    const now = Date.now();
    if (this.latestCache && now - this.latestCache.at < this.latestTtl) return this.latestCache.release;
    try {
      const release = clean(await this.json('/releases/latest'));
      const previous = this.latestCache?.release;
      if (previous && previous.tag_name === release.tag_name) { this.latestCache = { at: now, release }; return release; }
      const missing = await this.missingFiles(release);
      if (missing.length) {
        this.log({ ev: 'release', tag: release.tag_name, r: `incompleta, faltan ${missing.slice(0, 3).join(', ')}` });
        if (previous) { this.latestCache = { at: now, release: previous }; return previous; }
        throw new GitHubError(502, 'La última Release está incompleta');
      }
      this.latestCache = { at: now, release };
      if (previous) this.log({ ev: 'release', tag: release.tag_name });
      return release;
    } catch (error) {
      if (this.latestCache && now - this.latestCache.at < STALE_MAX) return this.latestCache.release;
      throw error;
    }
  }

  /** Archivos que nombra el índice de la Release y que la Release aún no tiene. */
  async missingFiles(release) {
    if (!release.assets.some((asset) => asset.name === 'digitalisimo-plugins.json')) return ['digitalisimo-plugins.json'];
    const { file } = await this.assetFile(release, 'digitalisimo-plugins.json');
    let manifest;
    try { manifest = JSON.parse(await readText(file)); } catch { return ['digitalisimo-plugins.json (ilegible)']; }
    const names = new Set(release.assets.map((asset) => asset.name));
    const wanted = [...Object.values(manifest.plugins || {}), ...Object.values(manifest.themes || {})].map((entry) => entry && entry.file).filter(Boolean);
    return wanted.filter((name) => !names.has(name));
  }

  /** Las últimas 100 Releases (sin borradores), 5 min; si GitHub falla, la lista anterior hasta 24 h. */
  async releases() {
    const now = Date.now();
    if (this.listCache && now - this.listCache.at < this.listTtl) return this.listCache.releases;
    try {
      const raw = await this.json(`/releases?per_page=${LIST_SIZE}`);
      const releases = (Array.isArray(raw) ? raw : []).filter((release) => release && !release.draft).map(clean);
      this.listCache = { at: now, releases };
      return releases;
    } catch (error) {
      if (this.listCache && now - this.listCache.at < STALE_MAX) return this.listCache.releases;
      throw error;
    }
  }

  /** Release de una etiqueta, sólo si está entre las de la lista: una etiqueta desconocida no consulta a GitHub. */
  async byTag(tag) {
    if (!TAG_RE.test(tag)) throw new GitHubError(404, 'Etiqueta inválida');
    const latest = this.latestCache?.release;
    if (latest && latest.tag_name === tag) return latest;
    const release = (await this.releases()).find((item) => item.tag_name === tag);
    if (!release) throw new GitHubError(404, 'Etiqueta inexistente');
    return release;
  }

  /** Lista de Releases como la API (sólo los campos que leen los plugins). */
  async list(perPage) {
    const count = Math.min(Math.max(Number(perPage) || 30, 1), LIST_SIZE);
    return (await this.releases()).slice(0, count).map((release) => publicRelease(this.repo, release));
  }

  publicRelease(release) {
    return publicRelease(this.repo, release);
  }

  /** Archivo en disco del asset `name` de una Release (lo descarga la primera vez). */
  async assetFile(release, name) {
    if (!ASSET_RE.test(name) || name.includes('..')) throw new GitHubError(404, 'Archivo inválido');
    const asset = release.assets.find((item) => item.name === name);
    if (!asset) throw new GitHubError(404, 'La Release no tiene ese archivo');
    const key = `${release.tag_name}/${name}`;
    const known = asset.digest && /^sha256:[a-f0-9]{64}$/.test(asset.digest) ? asset.digest.slice(7) : this.computed.get(key);
    if (known && await this.checkCached(known, asset.size)) return { file: join(this.cacheDir, known), size: asset.size };
    if (!this.inflight.has(key)) {
      const job = this.download(asset, key).finally(() => this.inflight.delete(key));
      this.inflight.set(key, job);
    }
    const hex = await this.inflight.get(key);
    return { file: join(this.cacheDir, hex), size: asset.size };
  }

  /** ¿El archivo de la caché con esa huella existe y sigue siendo ese? (se vuelve a calcular si cambió en disco). */
  async checkCached(hex, size) {
    const file = join(this.cacheDir, hex);
    let stat;
    try { stat = statSync(file); } catch { return false; }
    const stamp = `${stat.mtimeMs}:${stat.size}`;
    if (stat.size === size && this.verified.get(file) === stamp) {
      // Renovar la fecha a lo sumo una vez al día (la usa la limpieza) y recordar la fecha nueva como comprobada.
      if (Date.now() - stat.mtimeMs > 24 * 60 * 60 * 1000) { touch(file); this.verified.set(file, `${statSync(file).mtimeMs}:${stat.size}`); }
      return true;
    }
    if (stat.size === size && await hashFile(file) === hex) {
      touch(file);
      this.verified.set(file, `${statSync(file).mtimeMs}:${stat.size}`);
      return true;
    }
    this.log({ ev: 'cache', f: hex, r: 'no coincide con su SHA-256: se vuelve a bajar' });
    try { unlinkSync(file); } catch { /* ya no existe */ }
    this.verified.delete(file);
    return false;
  }

  /** Baja un archivo, comprueba tamaño y SHA-256 y lo deja en la caché con su huella como nombre; devuelve la huella. */
  async download(asset, key) {
    mkdirSync(this.cacheDir, { recursive: true });
    const started = Date.now();
    let response = await this.fetch(`${this.api}/repos/${this.repo}/releases/assets/${asset.id}`, { headers: this.headers('application/octet-stream'), redirect: 'manual', signal: AbortSignal.timeout(300000) });
    if (response.status >= 300 && response.status < 400) {
      const location = response.headers.get('location') || '';
      await response.body?.cancel();
      let target;
      try { target = new URL(location); } catch { throw new GitHubError(502, 'Redirección inválida de GitHub'); }
      if (target.protocol !== 'https:' && !(this.insecureOk && target.protocol === 'http:')) throw new GitHubError(502, 'Redirección no segura de GitHub');
      // Sin Authorization: el token es sólo para la API.
      response = await this.fetch(target.href, { headers: { 'User-Agent': 'digitalisimo-actualizaciones' }, redirect: 'follow', signal: AbortSignal.timeout(300000) });
    }
    if (!response.ok || !response.body) {
      await response.body?.cancel();
      throw new GitHubError(502, `Descarga de ${asset.name}: GitHub respondió ${response.status}`);
    }
    const temp = join(this.cacheDir, `.${process.pid}.${Date.now()}.${asset.id}.part`);
    const hash = createHash('sha256');
    let size = 0;
    const tap = new Transform({ transform(chunk, _enc, done) { hash.update(chunk); size += chunk.length; done(null, chunk); } });
    try {
      await pipeline(Readable.fromWeb(response.body), tap, createWriteStream(temp, { mode: 0o640 }));
      const digest = hash.digest('hex');
      if (size !== asset.size) throw new GitHubError(502, `${asset.name}: llegaron ${size} bytes y la Release dice ${asset.size}`);
      if (asset.digest && asset.digest !== `sha256:${digest}`) throw new GitHubError(502, `${asset.name}: el SHA-256 no coincide con el de la Release`);
      const file = join(this.cacheDir, digest);
      renameSync(temp, file);
      this.verified.set(file, `${statSync(file).mtimeMs}:${size}`);
      if (!asset.digest) this.computed.set(key, digest);
      this.log({ ev: 'cache', tag: key.split('/')[0], f: asset.name, b: size, sha256: digest, ms: Date.now() - started });
      this.prune();
      return digest;
    } catch (error) {
      try { unlinkSync(temp); } catch { /* ya no existe */ }
      throw error instanceof GitHubError ? error : new GitHubError(502, `Descarga de ${asset.name} interrumpida`);
    }
  }

  /** Borra de la caché lo que nadie pidió en CACHE_DAYS días (cada acierto renueva la fecha del archivo). */
  prune() {
    if (!existsSync(this.cacheDir)) return;
    const limit = Date.now() - CACHE_DAYS * 24 * 60 * 60 * 1000;
    for (const name of readdirSync(this.cacheDir)) {
      const file = join(this.cacheDir, name);
      try { if (statSync(file).mtimeMs < limit) { unlinkSync(file); this.verified.delete(file); } } catch { /* otro proceso ya lo borró */ }
    }
  }

  /** Precarga en disco los archivos de la última Release (la primera actualización de cada sitio no espera a GitHub). */
  async prefetchLatest() {
    const release = await this.latest();
    for (const asset of release.assets) {
      try { await this.assetFile(release, asset.name); } catch (error) { this.log({ ev: 'precarga', f: asset.name, r: error.message }); }
    }
    return release;
  }
}

function touch(file) {
  const now = new Date();
  try { utimesSync(file, now, now); } catch { /* sólo sirve para la limpieza */ }
}

async function hashFile(file) {
  const hash = createHash('sha256');
  for await (const chunk of createReadStream(file)) hash.update(chunk);
  return hash.digest('hex');
}

async function readText(file) {
  const chunks = [];
  for await (const chunk of createReadStream(file)) chunks.push(chunk);
  return Buffer.concat(chunks).toString('utf8');
}

/** Sólo lo necesario de una Release de la API (sin URL internas ni datos del usuario que la subió). */
function clean(raw) {
  if (!raw || typeof raw !== 'object' || !TAG_RE.test(String(raw.tag_name || ''))) throw new GitHubError(502, 'Release ilegible');
  return {
    tag_name: raw.tag_name,
    name: typeof raw.name === 'string' ? raw.name : raw.tag_name,
    body: typeof raw.body === 'string' ? raw.body : '',
    draft: Boolean(raw.draft),
    prerelease: Boolean(raw.prerelease),
    published_at: raw.published_at || null,
    assets: (Array.isArray(raw.assets) ? raw.assets : [])
      .filter((asset) => asset && ASSET_RE.test(String(asset.name || '')) && Number.isInteger(asset.id) && Number.isInteger(asset.size))
      .map((asset) => ({ id: asset.id, name: asset.name, size: asset.size, digest: typeof asset.digest === 'string' ? asset.digest : null })),
  };
}

/** Forma pública de una Release, como la da la API de GitHub: las direcciones son las de github.com (los plugins
 * las aceptan por su lista blanca y el actualizador del sitio las desvía después a este servidor). */
function publicRelease(repo, release) {
  return {
    tag_name: release.tag_name,
    name: release.name,
    body: release.body,
    draft: false,
    prerelease: release.prerelease,
    published_at: release.published_at,
    html_url: `https://github.com/${repo}/releases/tag/${release.tag_name}`,
    assets: release.assets.map((asset) => ({ name: asset.name, size: asset.size, browser_download_url: `https://github.com/${repo}/releases/download/${release.tag_name}/${asset.name}` })),
  };
}
