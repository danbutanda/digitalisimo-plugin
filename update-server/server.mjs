// Servidor de actualizaciones privado de DIGITALÍSIMO (D-0038): sirve el índice de versiones y los ZIP de las Releases
// de danbutanda/digitalisimo-plugin SÓLO a los WordPress del hosting. Diseño y despliegue: docs/ACTUALIZACIONES-PRIVADAS.md.
//
// Capas, en este orden:
//  1. IP: la petición debe venir de ALLOWED_IPS (los servidores del hosting). Si no, 404 sin más (ni este servidor se
//     identifica ante terceros).
//  2. Clave por sitio: cada WordPress se registra solo (POST /v1/register) y recibe una clave atada a su dominio, que
//     envía en cada consulta (Authorization: Bearer + X-Digitalisimo-Site). El registro exige que el dominio esté en la
//     lista del hosting (DOMAINS_FILE) o que la petición venga de AUTO_REGISTER_IPS, y que el WordPress de ese dominio
//     responda el reto. Se guarda el SHA-256 de la clave, nunca la clave.
//  3. Revocación: REVOKED_FILE (admin.mjs revocar <dominio>) corta un dominio al momento.
// El token de GitHub (sólo lectura) se usa sólo hacia la API de GitHub y nunca sale en respuestas ni registros.
import { randomBytes } from 'node:crypto';
import { appendFileSync, createReadStream, mkdirSync, readFileSync } from 'node:fs';
import http from 'node:http';
import { join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { verifyChallenge } from './lib/challenge.mjs';
import { ASSET_RE, GitHub, GitHubError, TAG_RE } from './lib/github.mjs';
import { clientIp, inRanges, normalizeIp, parseCidrList, rangesOverlap, rangesWithin } from './lib/net.mjs';
import { DomainFile, hashKey, normalizeDomain, OperatorFile, Registry, sameHash } from './lib/sites.mjs';

export const SIGNATURE = 'x-digitalisimo-update-server';
const KEY_RE = /^[A-Za-z0-9_-]{32,128}$/;
const TOKEN_RE = /^[A-Za-z0-9]{32,128}$/;

/** Configuración desde el entorno (ver la guía de despliegue). */
export function configFromEnv(env = process.env) {
  const dataDir = resolve(env.DATA_DIR || join(fileURLToPath(new URL('.', import.meta.url)), 'data'));
  let token = env.GITHUB_TOKEN || '';
  if (!token && env.GITHUB_TOKEN_FILE) token = readFileSync(env.GITHUB_TOKEN_FILE, 'utf8').trim();
  return {
    host: env.HOST || '127.0.0.1',
    port: Number(env.PORT || 8790),
    dataDir,
    repo: env.GITHUB_REPO || 'danbutanda/digitalisimo-plugin',
    githubApi: env.GITHUB_API || 'https://api.github.com',
    token,
    allowedIps: env.ALLOWED_IPS || '',
    autoRegisterIps: env.AUTO_REGISTER_IPS || '',
    trustedProxies: env.TRUSTED_PROXIES || '',
    domainsFile: env.DOMAINS_FILE || join(dataDir, 'dominios.txt'),
    revokedFile: env.REVOKED_FILE || join(dataDir, 'revocados.txt'),
    operatorsFile: env.OPERATORS_FILE || join(dataDir, 'operadores.txt'),
    logFile: env.LOG_FILE || '',
    pollSeconds: env.POLL_SECONDS === undefined ? 300 : Number(env.POLL_SECONDS),
    testChallengeOrigin: env.TEST_CHALLENGE_ORIGIN || '',
  };
}

/** Valida la configuración y la convierte; lanza un error con lo que falta. */
export function prepareConfig(raw) {
  const config = { ...raw };
  if (!config.token) throw new Error('Falta GITHUB_TOKEN (o GITHUB_TOKEN_FILE): token de sólo lectura del repositorio');
  if (String(config.allowedIps).trim() === '*') config.allowed = null;
  else {
    config.allowed = parseCidrList(config.allowedIps);
    if (!config.allowed.length) throw new Error('Falta ALLOWED_IPS: las IP de los servidores del hosting (o «*» para no filtrar por IP, no recomendado)');
  }
  config.autoRegister = parseCidrList(config.autoRegisterIps);
  config.trusted = parseCidrList(config.trustedProxies);
  if (config.allowed && rangesOverlap(config.allowed, config.trusted)) throw new Error('ALLOWED_IPS y TRUSTED_PROXIES se solapan: con un proxy delante, todas las peticiones parecerían permitidas');
  if (rangesOverlap(config.autoRegister, config.trusted)) throw new Error('AUTO_REGISTER_IPS y TRUSTED_PROXIES se solapan');
  if (config.allowed && !rangesWithin(config.autoRegister, config.allowed)) throw new Error('AUTO_REGISTER_IPS debe estar dentro de ALLOWED_IPS (una IP que no puede consultar tampoco puede registrarse)');
  if (config.testChallengeOrigin && !/^http:\/\/(127\.0\.0\.1|localhost|\[::1\]):\d+\/?$/.test(config.testChallengeOrigin)) throw new Error('TEST_CHALLENGE_ORIGIN sólo admite un origen local de pruebas');
  return config;
}

/** Límite simple por ventana (registro: por IP y por dominio). */
class Limiter {
  constructor(max, windowMs) { this.max = max; this.windowMs = windowMs; this.hits = new Map(); }
  allow(key, max = this.max) {
    const now = Date.now();
    const entry = this.hits.get(key);
    if (this.hits.size > 10000) for (const [k, v] of this.hits) if (now - v.start > this.windowMs) this.hits.delete(k);
    if (!entry || now - entry.start > this.windowMs) { this.hits.set(key, { start: now, count: 1 }); return true; }
    entry.count += 1;
    return entry.count <= max;
  }
}

export async function createUpdateServer(rawConfig, { log: logSink } = {}) {
  const config = prepareConfig(rawConfig);
  mkdirSync(config.dataDir, { recursive: true, mode: 0o750 });
  const write = logSink || ((line) => {
    process.stdout.write(line + '\n');
    if (config.logFile) appendFileSync(config.logFile, line + '\n');
  });
  const log = (entry) => write(JSON.stringify({ t: new Date().toISOString(), ...entry }));
  const github = new GitHub({ api: config.githubApi, repo: config.repo, token: config.token, dataDir: config.dataDir, log });
  const registry = new Registry(join(config.dataDir, 'sitios.json'));
  const domains = new DomainFile(config.domainsFile, { interval: config.reloadInterval ?? 5000 });
  const revoked = new DomainFile(config.revokedFile, { wildcards: false, interval: config.reloadInterval ?? 5000 });
  const operators = new OperatorFile(config.operatorsFile || join(config.dataDir, 'operadores.txt'), { interval: config.reloadInterval ?? 5000 });
  const ipLimiter = new Limiter(config.registerPerIp ?? 30, 10 * 60 * 1000);
  const domainLimiter = new Limiter(config.registerPerDomain ?? 6, 10 * 60 * 1000);
  let warnedForwarded = false;

  const allowedIp = (ip) => config.allowed === null || inRanges(ip, config.allowed);
  /** El dominio sigue siendo del hosting: en la lista, o pedido desde un servidor del hosting con registro automático. */
  const hostingDomain = (id, ip) => domains.has(id) || inRanges(ip, config.autoRegister);

  function send(res, status, body, headers = {}) {
    const data = typeof body === 'string' || Buffer.isBuffer(body) ? body : JSON.stringify(body);
    res.writeHead(status, { 'Content-Type': typeof body === 'string' ? 'text/plain; charset=utf-8' : 'application/json; charset=utf-8', 'Content-Length': Buffer.byteLength(data), ...headers });
    res.end(res.req.method === 'HEAD' ? undefined : data);
    return Buffer.byteLength(data);
  }
  const signed = (extra = {}) => ({ 'X-Digitalisimo-Update-Server': '1', 'Cache-Control': 'no-store', 'X-Content-Type-Options': 'nosniff', ...extra });
  const deny = (res, reason) => send(res, 403, { error: reason }, signed({ 'X-Digitalisimo-Reason': reason }));

  async function readJson(req, max = 4096) {
    const chunks = [];
    let size = 0;
    for await (const chunk of req) {
      size += chunk.length;
      if (size > max) throw new Error('cuerpo demasiado grande');
      chunks.push(chunk);
    }
    return JSON.parse(Buffer.concat(chunks).toString('utf8') || '{}');
  }

  async function register(req, res, ip, entry) {
    // Un servidor del hosting tiene decenas de sitios detrás de la misma IP: tras publicar, todos se registran a la vez.
    if (!ipLimiter.allow(ip, inRanges(ip, config.autoRegister) ? (config.registerPerAutoIp ?? 600) : undefined)) { entry.r = 'limite-ip'; return send(res, 429, { error: 'limite' }, signed()); }
    let body;
    try { body = await readJson(req); } catch { entry.r = 'cuerpo'; return send(res, 400, { error: 'cuerpo' }, signed()); }
    const domain = normalizeDomain(body?.domain);
    const token = String(body?.token || '');
    if (!domain || !TOKEN_RE.test(token)) { entry.r = 'datos'; return send(res, 400, { error: 'datos' }, signed()); }
    entry.d = domain.id;
    if (!domainLimiter.allow(domain.id)) { entry.r = 'limite-dominio'; return send(res, 429, { error: 'limite' }, signed()); }
    if (revoked.has(domain.id)) { entry.r = 'revoked'; return deny(res, 'revoked'); }
    const inList = domains.has(domain.id);
    if (!inList && !inRanges(ip, config.autoRegister)) { entry.r = 'domain'; return deny(res, 'domain'); }
    const ok = await verifyChallenge(domain.host, token, { testOrigin: config.testChallengeOrigin });
    if (!ok) { entry.r = 'challenge'; return deny(res, 'challenge'); }
    const key = randomBytes(32).toString('base64url');
    registry.issue(domain.id, key, { ip, via: inList ? 'lista' : 'ip', helper: helperVersion(req) });
    entry.r = 'registrado';
    return send(res, 200, { key, domain: domain.id }, signed());
  }

  /** Clave y dominio de la petición; devuelve el id del dominio o null (ya respondió 403). */
  function authenticate(req, res, ip, entry) {
    const match = String(req.headers.authorization || '').match(/^Bearer\s+(\S+)$/i);
    const key = match ? match[1] : '';
    // Herramienta interna del hosting (operadores.txt): sólo descarga, desde las mismas IP permitidas.
    if (req.headers['x-digitalisimo-operator'] !== undefined) {
      const label = String(req.headers['x-digitalisimo-operator']);
      entry.d = /^[a-z0-9][a-z0-9_-]{0,40}$/.test(label) ? `operador:${label}` : 'operador:?';
      if (KEY_RE.test(key) && operators.check(label, key)) return entry.d;
      entry.r = 'key'; deny(res, 'key'); return null;
    }
    const domain = normalizeDomain(req.headers['x-digitalisimo-site']);
    if (domain) entry.d = domain.id;
    if (!domain || !KEY_RE.test(key)) { entry.r = 'key'; deny(res, 'key'); return null; }
    if (revoked.has(domain.id)) { entry.r = 'revoked'; deny(res, 'revoked'); return null; }
    const site = registry.get(domain.id);
    if (!site || !sameHash(site.hash, hashKey(key))) { entry.r = 'key'; deny(res, 'key'); return null; }
    if (!hostingDomain(domain.id, ip)) { entry.r = 'domain'; deny(res, 'domain'); return null; }
    registry.touch(domain.id, ip, helperVersion(req));
    return domain.id;
  }

  async function serveAsset(req, res, release, name, entry) {
    const { file, size } = await github.assetFile(release, name);
    const type = name.endsWith('.json') ? 'application/json' : name.endsWith('.zip') ? 'application/zip' : 'application/octet-stream';
    res.writeHead(200, signed({ 'Content-Type': type, 'Content-Length': size, 'Content-Disposition': `attachment; filename="${name}"` }));
    entry.b = size;
    if (req.method === 'HEAD') return res.end();
    await new Promise((done, fail) => {
      const stream = createReadStream(file);
      stream.on('error', fail);
      res.on('close', done);
      stream.pipe(res);
    });
  }

  async function handleGithub(req, res, path, url, entry) {
    let match;
    if ((match = path.match(/^\/v1\/gh\/releases\/latest\/download\/([^/]+)$/))) {
      if (!ASSET_RE.test(match[1])) return send(res, 404, { error: 'no' }, signed());
      return serveAsset(req, res, await github.latest(), match[1], entry);
    }
    if ((match = path.match(/^\/v1\/gh\/releases\/download\/([^/]+)\/([^/]+)$/))) {
      if (!TAG_RE.test(match[1]) || !ASSET_RE.test(match[2])) return send(res, 404, { error: 'no' }, signed());
      return serveAsset(req, res, await github.byTag(match[1]), match[2], entry);
    }
    if (path === '/v1/gh/api/releases') {
      return (entry.b = send(res, 200, await github.list(url.searchParams.get('per_page')), signed()));
    }
    if (path === '/v1/gh/api/releases/latest') {
      return (entry.b = send(res, 200, github.publicRelease(await github.latest()), signed()));
    }
    return send(res, 404, { error: 'no' }, signed());
  }

  const server = http.createServer(async (req, res) => {
    const started = Date.now();
    const { ip, ignoredForwarded } = clientIp(req.socket.remoteAddress, req.headers['x-forwarded-for'], config.trusted);
    let url;
    try { url = new URL(req.url, 'http://localhost'); } catch { url = new URL('http://localhost/'); }
    const path = url.pathname;
    const entry = { ip, m: req.method, p: path === '/v1/gh/api/releases' && url.searchParams.has('per_page') ? `${path}?per_page=${url.searchParams.get('per_page')}` : path };
    res.on('finish', () => log({ ...entry, st: res.statusCode, ms: Date.now() - started }));
    if (ignoredForwarded && !warnedForwarded) {
      warnedForwarded = true;
      log({ ev: 'aviso', r: `Llegó X-Forwarded-For desde ${normalizeIp(req.socket.remoteAddress)}, que no está en TRUSTED_PROXIES: si hay un proxy delante, agrégalo; si no, alguien intenta hacerse pasar por otra IP` });
    }
    try {
      // Fuera de la lista de IP: lo mismo que una dirección que no existe.
      if (!allowedIp(ip) || !['GET', 'HEAD', 'POST'].includes(req.method)) { entry.r = 'ip'; return send(res, 404, 'Not Found'); }
      if (path === '/v1/register') return req.method === 'POST' ? await register(req, res, ip, entry) : send(res, 404, { error: 'no' }, signed());
      if (req.method === 'POST') return send(res, 404, { error: 'no' }, signed());
      if (path === '/v1/salud') {
        let latest = null;
        try { latest = (await github.latest()).tag_name; } catch (error) { entry.r = error.message; }
        return send(res, 200, { ok: Boolean(latest), release: latest, sitios: registry.count(), ip }, signed());
      }
      if (path.startsWith('/v1/gh/')) {
        if (!authenticate(req, res, ip, entry)) return;
        return await handleGithub(req, res, path, url, entry);
      }
      return send(res, 404, { error: 'no' }, signed());
    } catch (error) {
      entry.r = error instanceof GitHubError ? error.message : 'error interno';
      if (!res.headersSent) return send(res, error instanceof GitHubError && error.status === 404 ? 404 : 502, { error: error instanceof GitHubError && error.status === 404 ? 'no' : 'github' }, signed());
      res.destroy();
    }
  });
  server.requestTimeout = 120000;
  server.headersTimeout = 20000;

  let poll = null;
  if (config.pollSeconds > 0) {
    const tick = () => github.prefetchLatest().catch((error) => log({ ev: 'precarga', r: error.message }));
    tick();
    poll = setInterval(tick, config.pollSeconds * 1000);
    poll.unref?.();
  }

  await new Promise((done) => server.listen(config.port, config.host, done));
  log({ ev: 'inicio', puerto: server.address().port, repo: config.repo, ips: config.allowed ? config.allowed.map((r) => r.text) : '*', auto: config.autoRegister.map((r) => r.text), proxies: config.trusted.map((r) => r.text) });
  return {
    server,
    port: server.address().port,
    registry,
    github,
    async close() {
      if (poll) clearInterval(poll);
      registry.flush();
      await new Promise((done) => server.close(done));
    },
  };
}

function helperVersion(req) {
  const value = String(req.headers['x-digitalisimo-source'] || '');
  return /^[0-9][0-9.]{0,15}$/.test(value) ? value : null;
}

if (process.argv[1] && resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
  createUpdateServer(configFromEnv()).catch((error) => {
    process.stderr.write(`No arrancó el servidor de actualizaciones: ${error.message}\n`);
    process.exit(1);
  });
}
