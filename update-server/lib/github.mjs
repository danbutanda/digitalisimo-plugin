// Releases de GitHub con un token de SÓLO LECTURA del repositorio (privado o público). El token viaja sólo a la API
// de GitHub: nunca al almacenamiento al que GitHub redirige las descargas, nunca a un sitio, nunca a un registro.
// Los ZIP se guardan en disco (DATA_DIR/cache/<etiqueta>/<archivo>) y se sirven desde ahí, idénticos byte a byte.
import { createHash } from 'node:crypto';
import { createWriteStream, existsSync, mkdirSync, readdirSync, renameSync, rmSync, statSync, unlinkSync } from 'node:fs';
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
const TAG_TTL = 60 * 60 * 1000;
const MISS_TTL = 2 * 60 * 1000;
const KEEP_TAGS = 6;

export class GitHub {
  constructor({ api = 'https://api.github.com', repo, token, dataDir, log = () => {}, fetchImpl = fetch }) {
    if (!/^[A-Za-z0-9_.-]+\/[A-Za-z0-9_.-]+$/.test(repo || '')) throw new Error('GITHUB_REPO inválido');
    this.api = api.replace(/\/+$/, '');
    this.repo = repo;
    this.token = token || '';
    this.cacheDir = join(dataDir, 'cache');
    this.log = log;
    this.fetch = fetchImpl;
    this.latestCache = null;
    this.tags = new Map();
    this.lists = new Map();
    this.inflight = new Map();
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

  /** Última Release (5 min en memoria; si GitHub falla, la anterior hasta 24 h). */
  async latest() {
    const now = Date.now();
    if (this.latestCache && now - this.latestCache.at < LATEST_TTL) return this.latestCache.release;
    try {
      const release = clean(await this.json('/releases/latest'));
      const previous = this.latestCache?.release?.tag_name;
      this.latestCache = { at: now, release };
      this.tags.set(release.tag_name, { at: now, release });
      if (previous && previous !== release.tag_name) this.log({ ev: 'release', tag: release.tag_name });
      return release;
    } catch (error) {
      if (this.latestCache && now - this.latestCache.at < STALE_MAX) return this.latestCache.release;
      throw error;
    }
  }

  /** Release de una etiqueta (1 h; una que no existe se recuerda 2 min). */
  async byTag(tag) {
    if (!TAG_RE.test(tag)) throw new GitHubError(404, 'Etiqueta inválida');
    const now = Date.now();
    const cached = this.tags.get(tag);
    if (cached && now - cached.at < (cached.release ? TAG_TTL : MISS_TTL)) {
      if (!cached.release) throw new GitHubError(404, 'Etiqueta inexistente');
      return cached.release;
    }
    try {
      const release = clean(await this.json(`/releases/tags/${encodeURIComponent(tag)}`));
      this.tags.set(tag, { at: now, release });
      return release;
    } catch (error) {
      if (error.status === 404) this.tags.set(tag, { at: now, release: null });
      else if (cached?.release) return cached.release;
      throw error;
    }
  }

  /** Lista de Releases como la API (sólo los campos que leen los plugins), 5 min. */
  async list(perPage) {
    const count = Math.min(Math.max(Number(perPage) || 30, 1), 100);
    const now = Date.now();
    const cached = this.lists.get(count);
    if (cached && now - cached.at < LATEST_TTL) return cached.body;
    try {
      const raw = await this.json(`/releases?per_page=${count}`);
      const body = (Array.isArray(raw) ? raw : []).filter((release) => release && !release.draft).map((release) => publicRelease(this.repo, clean(release)));
      this.lists.set(count, { at: now, body });
      return body;
    } catch (error) {
      if (cached && now - cached.at < STALE_MAX) return cached.body;
      throw error;
    }
  }

  publicRelease(release) {
    return publicRelease(this.repo, release);
  }

  /** Archivo en disco del asset `name` de una Release (lo descarga la primera vez). */
  async assetFile(release, name) {
    if (!ASSET_RE.test(name) || name.includes('..')) throw new GitHubError(404, 'Archivo inválido');
    const asset = release.assets.find((item) => item.name === name);
    if (!asset) throw new GitHubError(404, 'La Release no tiene ese archivo');
    const dir = join(this.cacheDir, release.tag_name);
    const file = join(dir, name);
    if (existsSync(file) && statSync(file).size === asset.size) return { file, size: asset.size };
    const key = `${release.tag_name}/${name}`;
    if (!this.inflight.has(key)) {
      const job = this.download(asset, dir, file).finally(() => this.inflight.delete(key));
      this.inflight.set(key, job);
    }
    await this.inflight.get(key);
    return { file, size: asset.size };
  }

  async download(asset, dir, file) {
    mkdirSync(dir, { recursive: true });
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
    const temp = `${file}.${process.pid}.${Date.now()}.part`;
    const hash = createHash('sha256');
    let size = 0;
    const tap = new Transform({ transform(chunk, _enc, done) { hash.update(chunk); size += chunk.length; done(null, chunk); } });
    try {
      await pipeline(Readable.fromWeb(response.body), tap, createWriteStream(temp, { mode: 0o640 }));
      const digest = hash.digest('hex');
      if (size !== asset.size) throw new GitHubError(502, `${asset.name}: llegaron ${size} bytes y la Release dice ${asset.size}`);
      if (asset.digest && asset.digest !== `sha256:${digest}`) throw new GitHubError(502, `${asset.name}: el SHA-256 no coincide con el de la Release`);
      renameSync(temp, file);
      this.log({ ev: 'cache', tag: dir.split(/[\\/]/).pop(), f: asset.name, b: size, sha256: digest, ms: Date.now() - started });
    } catch (error) {
      try { unlinkSync(temp); } catch { /* ya no existe */ }
      throw error instanceof GitHubError ? error : new GitHubError(502, `Descarga de ${asset.name} interrumpida`);
    }
    this.prune();
  }

  /** Conserva en disco las últimas KEEP_TAGS etiquetas (y siempre la última Release). */
  prune() {
    if (!existsSync(this.cacheDir)) return;
    const keep = this.latestCache?.release?.tag_name;
    const dirs = readdirSync(this.cacheDir, { withFileTypes: true }).filter((entry) => entry.isDirectory())
      .map((entry) => ({ name: entry.name, mtime: statSync(join(this.cacheDir, entry.name)).mtimeMs }))
      .sort((a, b) => b.mtime - a.mtime);
    for (const dir of dirs.slice(KEEP_TAGS)) {
      if (dir.name !== keep) rmSync(join(this.cacheDir, dir.name), { recursive: true, force: true });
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
