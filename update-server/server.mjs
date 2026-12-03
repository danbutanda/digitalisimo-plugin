// Servidor de actualizaciones privado de DIGITALÍSIMO (D-0038): sirve el índice de versiones y los archivos de las
// Releases de danbutanda/digitalisimo-plugin SÓLO a los WordPress del hosting. Diseño y despliegue:
// docs/ACTUALIZACIONES-PRIVADAS.md. Lo que sirve, además, va firmado por el CI (digitalisimo-firmas.json): los plugins no
// instalan nada cuyo SHA-256 no esté firmado, así que este servidor decide quién recibe, no qué se instala.
//
// Capas, en este orden:
//  1. IP: la petición debe venir de ALLOWED_IPS (los servidores del hosting). Si no, 404 sin más (ni este servidor se
//     identifica ante terceros).
//  2. Clave por sitio (dominio y ruta de WordPress): cada WordPress se registra solo (POST /v1/register) y envía su
//     clave en cada consulta (Authorization: Bearer + X-Digitalisimo-Site). El registro exige que el dominio esté en la
//     lista del hosting (DOMAINS_FILE) o que la petición venga de AUTO_REGISTER_IPS, y que el WordPress responda el reto.
//     Se guarda el SHA-256 de la clave, nunca la clave. Claves emitidas a mano (MANUAL_KEYS_FILE) y de operador
//     (OPERATORS_FILE) para lo que no puede responder el reto.
//  3. Revocación: REVOKED_FILE (admin.mjs revocar <dominio>) corta un dominio al momento.
//  4. DIGITALÍSIMO Hosting se instala a mano: su ZIP sólo para operadores y dominios de HOSTING_PLUGIN_FILE.
// El token de GitHub (sólo lectura) se usa sólo hacia la API de GitHub y nunca sale en respuestas ni registros.
import { randomBytes } from 'node:crypto';
import { appendFileSync, createReadStream, existsSync, mkdirSync, readFileSync, renameSync, statSync } from 'node:fs';
import http from 'node:http';
import { join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { verifyChallenge } from './lib/challenge.mjs';
import { ASSET_RE, GitHub, GitHubError, TAG_RE } from './lib/github.mjs';
import { clientIp, inRanges, isPublicIp, normalizeIp, parseCidrList, rangesOverlap, rangesWithin } from './lib/net.mjs';
import { DomainFile, hashKey, normalizeSite, OperatorFile, Registry, sameHash, SITE_ID_RE, siteFromHeader } from './lib/sites.mjs';

export const SIGNATURE = 'x-digitalisimo-update-server';
const KEY_RE = /^[A-Za-z0-9_-]{32,128}$/;
const TOKEN_RE = /^[A-Za-z0-9]{32,128}$/;
const HOSTING_ZIP_RE = /^digitalisimo-hosting-[0-9.]+\.zip$/;
const MAX_LOGGED_PATH = 200;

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
    challengeBlockIps: env.CHALLENGE_BLOCK_IPS || '',
    domainsFile: env.DOMAINS_FILE || join(dataDir, 'dominios.txt'),
    revokedFile: env.REVOKED_FILE || join(dataDir, 'revocados.txt'),
    operatorsFile: env.OPERATORS_FILE || join(dataDir, 'operadores.txt'),
    manualKeysFile: env.MANUAL_KEYS_FILE || join(dataDir, 'manuales.txt'),
    hostingPluginFile: env.HOSTING_PLUGIN_FILE || join(dataDir, 'hosting-plugin.txt'),
    logFile: env.LOG_FILE || '',
    logMaxBytes: Number(env.LOG_MAX_BYTES || 20 * 1024 * 1024),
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
  config.challengeBlock = parseCidrList(config.challengeBlockIps || '');
  // Un proxy de confianza es una dirección exacta (el /32 de Traefik), nunca una red: en una red cabe cualquiera.
  const wide = config.trusted.filter((range) => range.bits !== (range.family === 4 ? 32 : 128));
  if (wide.length) throw new Error(`TRUSTED_PROXIES sólo admite direcciones exactas (/32 o /128): ${wide.map((r) => r.text).join(', ')}`);
  // Sin proxies de confianza, una IP privada permitida es justo la que vería el servidor si alguien pone un proxy delante.
  if (!config.trusted.length) {
    const privateOnes = [...(config.allowed || []), ...config.autoRegister].filter((range) => !isPublicIp(range.text.split('/')[0]));
    if (privateOnes.length) throw new Error(`IP privadas en ALLOWED_IPS o AUTO_REGISTER_IPS (${privateOnes.map((r) => r.text).join(', ')}) sin TRUSTED_PROXIES: detrás de un proxy todas las peticiones parecerían venir de ahí; declara el proxy en TRUSTED_PROXIES`);
  }
  if (config.allowed && rangesOverlap(config.allowed, config.trusted)) throw new Error('ALLOWED_IPS y TRUSTED_PROXIES se solapan: con un proxy delante, todas las peticiones parecerían permitidas');
  if (rangesOverlap(config.autoRegister, config.trusted)) throw new Error('AUTO_REGISTER_IPS y TRUSTED_PROXIES se solapan');
  if (config.allowed && !rangesWithin(config.autoRegister, config.allowed)) throw new Error('AUTO_REGISTER_IPS debe estar dentro de ALLOWED_IPS (una IP que no puede consultar tampoco puede registrarse)');
  if (config.testChallengeOrigin && !/^http:\/\/(127\.0\.0\.1|localhost|\[::1\]):\d+\/?$/.test(config.testChallengeOrigin)) throw new Error('TEST_CHALLENGE_ORIGIN sólo admite un origen local de pruebas');
  return config;
}

/** Contador por ventana de tiempo (retos fallidos por IP y por IP y sitio). */
class Counter {
  constructor(windowMs) { this.windowMs = windowMs; this.hits = new Map(); }
  count(key) {
    const entry = this.hits.get(key);
    return entry && Date.now() - entry.start <= this.windowMs ? entry.count : 0;
  }
  add(key) {
    const now = Date.now();
    if (this.hits.size > 10000) for (const [k, v] of this.hits) if (now - v.start > this.windowMs) this.hits.delete(k);
    const entry = this.hits.get(key);
    if (!entry || now - entry.start > this.windowMs) this.hits.set(key, { start: now, count: 1 });
    else entry.count += 1;
  }
}

/** Registro de accesos: salida estándar (o la de las pruebas) y, si se pide, un archivo que rota por tamaño (3 copias). */
function makeLog(config, sink) {
  let size = 0;
  if (config.logFile && existsSync(config.logFile)) size = statSync(config.logFile).size;
  return (entry) => {
    const line = JSON.stringify({ t: new Date().toISOString(), ...entry });
    if (sink) sink(line); else process.stdout.write(line + '\n');
    if (!config.logFile) return;
    try {
      if (size + line.length + 1 > config.logMaxBytes && size > 0) {
        for (let n = 2; n >= 1; n--) if (existsSync(`${config.logFile}.${n}`)) renameSync(`${config.logFile}.${n}`, `${config.logFile}.${n + 1}`);
        renameSync(config.logFile, `${config.logFile}.1`);
        size = 0;
      }
      appendFileSync(config.logFile, line + '\n');
      size += Buffer.byteLength(line) + 1;
    } catch (error) {
      // Un disco lleno no tumba el servidor; el aviso sale por la salida estándar.
      process.stderr.write(`No se pudo escribir el registro: ${error.code || error.message}\n`);
    }
  };
}

export async function createUpdateServer(rawConfig, { log: logSink } = {}) {
  const config = prepareConfig(rawConfig);
  mkdirSync(config.dataDir, { recursive: true, mode: 0o750 });
  const log = makeLog(config, logSink);
  const github = new GitHub({ api: config.githubApi, repo: config.repo, token: config.token, dataDir: config.dataDir, log, latestTtlMs: config.latestTtlMs, listTtlMs: config.listTtlMs });
  const registry = new Registry(join(config.dataDir, 'sitios.json'));
  registry.onError = (error) => log({ ev: 'aviso', r: `no se pudo guardar sitios.json (${error.code || error.message})` });
  const interval = config.reloadInterval ?? 5000;
  const domains = new DomainFile(config.domainsFile, { interval });
  const revoked = new DomainFile(config.revokedFile, { wildcards: false, interval });
  const hostingPlugin = new DomainFile(config.hostingPluginFile || join(config.dataDir, 'hosting-plugin.txt'), { wildcards: false, interval });
  const operators = new OperatorFile(config.operatorsFile || join(config.dataDir, 'operadores.txt'), { interval });
  const manual = new OperatorFile(config.manualKeysFile || join(config.dataDir, 'manuales.txt'), { interval, labelRe: SITE_ID_RE });
  // Sólo cuentan los retos fallidos: por IP (amplio en los servidores del hosting, con decenas de sitios detrás) y por IP y sitio.
  const failures = new Counter(10 * 60 * 1000);
  const deniedIps = new Map();
  let warnedForwarded = false;

  const allowedIp = (ip) => Boolean(ip) && (config.allowed === null || inRanges(ip, config.allowed));
  /** El dominio sigue siendo del hosting: en la lista, o pedido desde un servidor del hosting con registro automático. */
  const hostingDomain = (hostId, ip) => domains.has(hostId) || inRanges(ip, config.autoRegister);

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
    let body;
    try { body = await readJson(req); } catch { entry.r = 'cuerpo'; return send(res, 400, { error: 'cuerpo' }, signed()); }
    const site = normalizeSite(body?.domain, body?.path ?? '');
    const token = String(body?.token || '');
    if (!site || !TOKEN_RE.test(token)) { entry.r = 'datos'; return send(res, 400, { error: 'datos' }, signed()); }
    entry.d = site.id;
    const perIp = inRanges(ip, config.autoRegister) ? (config.registerPerAutoIp ?? 600) : (config.registerPerIp ?? 30);
    if (failures.count(ip) >= perIp || failures.count(`${ip}|${site.id}`) >= (config.registerPerDomain ?? 6)) { entry.r = 'limite'; return send(res, 429, { error: 'limite' }, signed()); }
    const inList = domains.has(site.hostId);
    if (!inList && !inRanges(ip, config.autoRegister)) { entry.r = 'domain'; return deny(res, 'domain'); }
    const ok = await verifyChallenge(site.host, token, { path: site.path, testOrigin: config.testChallengeOrigin, blockIps: config.challengeBlock });
    if (!ok) {
      failures.add(ip); failures.add(`${ip}|${site.id}`);
      entry.r = 'challenge'; return deny(res, 'challenge');
    }
    // Revocado se dice sólo a quien ya demostró controlar el sitio.
    if (revoked.has(site.hostId)) { entry.r = 'revoked'; return deny(res, 'revoked'); }
    const key = randomBytes(32).toString('base64url');
    try {
      registry.issue(site.id, key, { ip, via: inList ? 'lista' : 'ip', helper: helperVersion(req) });
    } catch (error) {
      entry.r = `guardar: ${error.code || 'error'}`;
      return send(res, 500, { error: 'guardar' }, signed());
    }
    entry.r = 'registrado';
    return send(res, 200, { key, domain: site.id }, signed());
  }

  /** Quién consulta: { kind: 'operador' | 'sitio', id, hostId }, o null (ya respondió 403). */
  function authenticate(req, res, ip, entry) {
    const match = String(req.headers.authorization || '').match(/^Bearer\s+(\S+)$/i);
    const key = match ? match[1] : '';
    // Herramienta interna del hosting (operadores.txt): sólo descarga, desde las mismas IP permitidas.
    if (req.headers['x-digitalisimo-operator'] !== undefined) {
      const label = String(req.headers['x-digitalisimo-operator']);
      entry.d = /^[a-z0-9][a-z0-9_-]{0,40}$/.test(label) ? `operador:${label}` : 'operador:?';
      if (KEY_RE.test(key) && operators.check(label, key)) return { kind: 'operador', id: entry.d, hostId: '' };
      entry.r = 'key'; deny(res, 'key'); return null;
    }
    const site = siteFromHeader(req.headers['x-digitalisimo-site']);
    if (site) entry.d = site.id;
    if (!site || !KEY_RE.test(key)) { entry.r = 'key'; deny(res, 'key'); return null;}
    const registered = registry.get(site.id);
    const viaRegistry = Boolean(registered) && sameHash(registered.hash, hashKey(key));
    const viaManual = !viaRegistry && manual.check(site.id, key);
    // Primero la clave: «revocado» o «fuera del hosting» sólo se le dicen a quien tiene una clave válida.
    if (!viaRegistry && !viaManual) { entry.r = 'key'; deny(res, 'key'); return null; }
    if (revoked.has(site.hostId)) { entry.r = 'revoked'; deny(res, 'revoked'); return null; }
    if (viaRegistry && !hostingDomain(site.hostId, ip)) { entry.r = 'domain'; deny(res, 'domain'); return null; }
    if (viaRegistry) registry.touch(site.id, ip, helperVersion(req));
    return { kind: 'sitio', id: site.id, hostId: site.hostId };
  }

  async function serveAsset(req, res, release, name, who, entry) {
    if (HOSTING_ZIP_RE.test(name) && who.kind !== 'operador' && !hostingPlugin.has(who.hostId)) { entry.r = 'hosting'; return deny(res, 'hosting'); }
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

  async function handleGithub(req, res, path, url, who, entry) {
    let match;
    if ((match = path.match(/^\/v1\/gh\/releases\/latest\/download\/([^/]+)$/))) {
      if (!ASSET_RE.test(match[1])) return send(res, 404, { error: 'no' }, signed());
      return serveAsset(req, res, await github.latest(), match[1], who, entry);
    }
    if ((match = path.match(/^\/v1\/gh\/releases\/download\/([^/]+)\/([^/]+)$/))) {
      if (!TAG_RE.test(match[1]) || !ASSET_RE.test(match[2])) return send(res, 404, { error: 'no' }, signed());
      return serveAsset(req, res, await github.byTag(match[1]), match[2], who, entry);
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
    const { ip, ignoredForwarded, invalid } = clientIp(req.socket.remoteAddress, req.headers['x-forwarded-for'], config.trusted);
    let url;
    try { url = new URL(req.url, 'http://localhost'); } catch { url = new URL('http://localhost/'); }
    const path = url.pathname;
    const shown = path === '/v1/gh/api/releases' && url.searchParams.has('per_page') ? `${path}?per_page=${String(url.searchParams.get('per_page')).slice(0, 5)}` : path;
    const entry = { ip: ip || normalizeIp(req.socket.remoteAddress), m: req.method, p: shown.length > MAX_LOGGED_PATH ? shown.slice(0, MAX_LOGGED_PATH - 1) + '…' : shown };
    let quiet = false;
    res.on('finish', () => { if (!quiet) log({ ...entry, st: res.statusCode, ms: Date.now() - started }); });
    if (ignoredForwarded && !warnedForwarded) {
      warnedForwarded = true;
      log({ ev: 'aviso', r: `Llegó X-Forwarded-For desde ${normalizeIp(req.socket.remoteAddress)}, que no está en TRUSTED_PROXIES: si hay un proxy delante, agrégalo; si no, alguien intenta hacerse pasar por otra IP` });
    }
    try {
      // Fuera de la lista de IP (o con un X-Forwarded-For que no es de IP): lo mismo que una dirección que no existe.
      // Se registra sin la ruta y una vez por IP cada 10 minutos (los barridos de internet no llenan el disco).
      if (invalid || !allowedIp(ip) || !['GET', 'HEAD', 'POST'].includes(req.method)) {
        const now = Date.now();
        const last = deniedIps.get(entry.ip) || 0;
        if (now - last < 10 * 60 * 1000) quiet = true;
        else { deniedIps.set(entry.ip, now); if (deniedIps.size > 5000) deniedIps.clear(); }
        delete entry.p;
        entry.r = invalid ? 'xff' : 'ip';
        return send(res, 404, 'Not Found');
      }
      if (path === '/v1/register') return req.method === 'POST' ? await register(req, res, ip, entry) : send(res, 404, { error: 'no' }, signed());
      if (req.method === 'POST') return send(res, 404, { error: 'no' }, signed());
      if (path === '/v1/salud') {
        let latest = null;
        try { latest = (await github.latest()).tag_name; } catch (error) { entry.r = error.message; }
        return send(res, 200, { ok: Boolean(latest), release: latest, sitios: registry.count(), ip }, signed());
      }
      if (path.startsWith('/v1/gh/')) {
        const who = authenticate(req, res, ip, entry);
        if (!who) return;
        return await handleGithub(req, res, path, url, who, entry);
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
      try { registry.flush(); } catch (error) { log({ ev: 'aviso', r: `no se pudo guardar sitios.json al cerrar (${error.code || error.message})` }); }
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
