// Administración del servidor de actualizaciones (la usa la conversación SERVIDOR en el servidor donde corre).
//   node admin.mjs lista                 sitios registrados: dominio, alta, último acceso, IP y versión del actualizador
//   node admin.mjs informe [días]        dominios de la lista del hosting que aún no se registraron o que no consultan
//                                        desde hace más de [días] (2 por omisión): es la comprobación del paso 2
//   node admin.mjs revocar <dominio>     corta ese dominio al momento (también su registro nuevo)
//   node admin.mjs restaurar <dominio>   lo vuelve a permitir (el sitio se registra solo de nuevo si hace falta)
//   node admin.mjs emitir <dominio[/ruta]> clave a mano para un sitio que no puede responder el reto (DNS aún fuera,
//                                        autenticación básica): va en su wp-config.php como DIGITALISIMO_UPDATES_KEY
//   node admin.mjs operador <etiqueta>   clave para una herramienta interna (p. ej. el filtro de Softaculous): se
//                                        muestra UNA vez; repetir la orden la reemplaza; borrar su línea la revoca
// Usa las mismas variables que el servidor (DATA_DIR, DOMAINS_FILE, REVOKED_FILE). No muestra claves: no las guarda.
import { existsSync, readFileSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { configFromEnv } from './server.mjs';
import { randomBytes } from 'node:crypto';
import { DomainFile, issueManual, issueOperator, setRevoked } from './lib/sites.mjs';

export function readSites(dataDir) {
  const file = join(dataDir, 'sitios.json');
  if (!existsSync(file)) return {};
  const data = JSON.parse(readFileSync(file, 'utf8'));
  return data && data.sites && typeof data.sites === 'object' ? data.sites : {};
}

/** Paso 2: qué dominios del hosting faltan por registrarse, cuáles están callados y cuáles están revocados. */
export function report({ dataDir, domainsFile, revokedFile }, days = 2, now = Date.now()) {
  const sites = readSites(dataDir);
  const expected = new DomainFile(domainsFile).list();
  const revoked = new DomainFile(revokedFile, { wildcards: false }).list();
  const limit = now - days * 24 * 60 * 60 * 1000;
  // Un sitio en subcarpeta («cliente.mx/blog») cuenta para su dominio.
  const hostOf = (id) => id.split('/')[0];
  const hosts = new Set(Object.keys(sites).map(hostOf));
  const missing = expected.filter((domain) => !hosts.has(domain) && !revoked.includes(domain));
  const silent = Object.entries(sites).filter(([id, site]) => !revoked.includes(hostOf(id)) && (!site.seen || Date.parse(site.seen) < limit)).map(([id]) => id).sort();
  const extra = Object.keys(sites).filter((id) => !expected.includes(hostOf(id))).sort();
  return { expected: expected.length, registered: Object.keys(sites).length, missing, silent, revoked, extra };
}

function main(argv) {
  const config = configFromEnv();
  const [command, value] = argv;
  if (command === 'lista') {
    const sites = readSites(config.dataDir);
    const rows = Object.entries(sites).sort(([a], [b]) => a.localeCompare(b));
    if (!rows.length) { console.log('Ningún sitio registrado todavía.'); return 0; }
    for (const [domain, site] of rows) console.log([domain, `alta ${site.created || '—'} (${site.via || '—'})`, `último ${site.seen || 'nunca'}`, site.seen_ip || site.ip || '—', `actualizador ${site.helper || '—'}`].join(' · '));
    return 0;
  }
  if (command === 'informe') {
    const result = report(config, value ? Number(value) : 2);
    console.log(`Lista del hosting: ${result.expected} dominios · registrados: ${result.registered}`);
    console.log(`Sin registrarse (siguen leyendo GitHub o no tienen la versión con el actualizador nuevo): ${result.missing.length ? result.missing.join(', ') : 'ninguno'}`);
    console.log(`Registrados que no consultan desde hace ${value || 2} días: ${result.silent.length ? result.silent.join(', ') : 'ninguno'}`);
    console.log(`Registrados fuera de la lista (registro automático por IP): ${result.extra.length ? result.extra.join(', ') : 'ninguno'}`);
    console.log(`Revocados: ${result.revoked.length ? result.revoked.join(', ') : 'ninguno'}`);
    return result.missing.length || result.silent.length ? 3 : 0;
  }
  if (command === 'revocar' || command === 'restaurar') {
    if (!value) { console.error(`Uso: node admin.mjs ${command} <dominio>`); return 2; }
    const id = setRevoked(config.revokedFile, value, command === 'revocar');
    console.log(command === 'revocar' ? `Revocado ${id}: deja de recibir actualizaciones en unos segundos.` : `Restaurado ${id}.`);
    return 0;
  }
  if (command === 'emitir') {
    if (!value) { console.error('Uso: node admin.mjs emitir <dominio[/ruta]>'); return 2; }
    const key = issueManual(config.manualKeysFile, value, randomBytes(32).toString('base64url'));
    console.log(`Clave manual de «${value}» (guárdala ahora: no se vuelve a mostrar). En el wp-config.php de ese sitio:\n  define( 'DIGITALISIMO_UPDATES_KEY', '${key}' );\nBorrar su línea de manuales.txt la revoca.`);
    return 0;
  }
  if (command === 'operador') {
    if (!value) { console.error('Uso: node admin.mjs operador <etiqueta>'); return 2; }
    const key = issueOperator(config.operatorsFile, value, randomBytes(32).toString('base64url'));
    console.log(`Clave del operador «${value}» (guárdala ahora: no se vuelve a mostrar):\n${key}\nÚsala con las cabeceras «Authorization: Bearer <clave>» y «X-Digitalisimo-Operator: ${value}».`);
    return 0;
  }
  console.error('Uso: node admin.mjs lista | informe [días] | revocar <dominio> | restaurar <dominio> | emitir <dominio[/ruta]> | operador <etiqueta>');
  return 2;
}

if (process.argv[1] && resolve(process.argv[1]) === fileURLToPath(import.meta.url)) process.exit(main(process.argv.slice(2)));
