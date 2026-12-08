// Ensayo de punta a punta de la lectura de cambios pendientes de DIGITALÍSIMO Elements (`Pending_Read`), contra el
// Playground que levantó elements-mcp-pending-read.sh: JSON-RPC real contra /wp-json/elementor/mcp con una contraseña
// de aplicación y la sonda (?digi_pr=…) para leer el estado de la base. Caso real de un Asistente (2026-12-08): sobre
// una página publicada, build-composition devolvió root_element_ids, manage-elements movió uno dentro de otro
// contenedor (ok) y get-page-structure con esos ids dio «Element not found in this document.».
//   P1  publicada: build-composition (append) deja el cambio en el autoguardado y da sus root_element_ids
//   P2  get-page-structure encuentra esos ids, con pending_changes                (antes: element_not_found)
//   P3  manage-elements los mueve dentro del contenedor y get-page-structure lo ve (antes: element_not_found)
//   P4  la version de build-composition es la del autoguardado donde quedó el cambio (antes: la de la entrada)
//   P5  publish-document publica el cambio y get-page-structure lo lee de la entrada, sin pending_changes
//   P6  control: en un borrador todo se escribe en la entrada y se lee igual (sin pending_changes)
// Escribe <dir>/result.txt y <dir>/result.json; sale 1 si algo falla. Uso: node run.mjs <puerto> <host> <dir>
import http from 'node:http';
import { appendFileSync, readFileSync, writeFileSync } from 'node:fs';

const [port, host, dir] = process.argv.slice(2);
const token = readFileSync(`${dir}/probe/token.txt`, 'utf8').trim();
const secrets = () => JSON.parse(readFileSync(`${dir}/probe/secrets.json`, 'utf8'));
const results = [];
let failures = 0;
const log = (line) => { appendFileSync(`${dir}/result.txt`, `${line}\n`); console.log(line); };
const check = (id, ok, what, detail = '') => {
  results.push({ id, what, ok: !!ok, detail: ok ? '' : String(detail).slice(0, 1200) });
  if (ok) log(`ok · ${id} · ${what}`);
  else { failures++; log(`FALLA · ${id} · ${what}${detail ? ` · ${String(detail).slice(0, 1200)}` : ''}`); }
  return !!ok;
};

function request(method, path, { headers = {}, body } = {}) {
  return new Promise((resolve, reject) => {
    const data = body === undefined ? undefined : JSON.stringify(body);
    const all = { Host: host, ...headers };
    if (data !== undefined) { all['Content-Type'] = 'application/json'; all['Content-Length'] = Buffer.byteLength(data); }
    const req = http.request({ host: '127.0.0.1', port: Number(port), method, path, headers: all, timeout: 600_000 }, (res) => {
      const chunks = [];
      res.on('data', (c) => chunks.push(c));
      res.on('end', () => {
        const text = Buffer.concat(chunks).toString('utf8');
        let json = null;
        try { json = JSON.parse(text); } catch { /* no JSON */ }
        resolve({ status: res.statusCode, headers: res.headers, text, json });
      });
    });
    req.on('error', reject);
    req.on('timeout', () => req.destroy(new Error(`tiempo agotado en ${method} ${path}`)));
    if (data !== undefined) req.write(data);
    req.end();
  });
}
const probe = async (step, extra = '') => {
  const res = await request('GET', `/?digi_pr=${step}&token=${token}${extra}`);
  if (res.status !== 200 || !res.json) throw new Error(`sonda ${step}: HTTP ${res.status} ${res.text.slice(0, 300)}`);
  return res.json;
};
const auth = () => `Basic ${Buffer.from(`admin:${secrets()['password:admin']}`).toString('base64')}`;

class Client {
  constructor() { this.id = 0; this.session = ''; this.names = {}; }
  post(payload) {
    const headers = { Authorization: auth(), Accept: 'application/json, text/event-stream', 'MCP-Protocol-Version': '2025-06-18' };
    if (this.session) headers['Mcp-Session-Id'] = this.session;
    return request('POST', `/?rest_route=${encodeURIComponent('/elementor/mcp')}`, { headers, body: payload });
  }
  async rpc(method, params = {}) {
    const res = await this.post({ jsonrpc: '2.0', id: ++this.id, method, params });
    if (!res.json) throw new Error(`${method}: respuesta no JSON (HTTP ${res.status}) ${res.text.slice(0, 300)}`);
    return res;
  }
  async init() {
    const res = await this.rpc('initialize', { protocolVersion: '2025-06-18', capabilities: {}, clientInfo: { name: 'digi-pending-read-e2e', version: '1.0.0' } });
    this.session = res.headers['mcp-session-id'] || '';
    await this.post({ jsonrpc: '2.0', method: 'notifications/initialized' });
  }
  async tools() {
    const res = await this.rpc('tools/list', {});
    const tools = res.json?.result?.tools || [];
    for (const t of tools) this.names[t.name.replace(/^elementor[-/]/, '')] = t.name;
    return tools;
  }
  async call(slug, args) {
    const res = await this.rpc('tools/call', { name: this.names[slug] || `elementor-${slug}`, arguments: args });
    const result = res.json?.result;
    const error = res.json?.error;
    const text = (result?.content || []).map((c) => c.text || '').join('\n');
    let data = result?.structuredContent;
    if (!data && text) { try { data = JSON.parse(text); } catch { data = null; } }
    return { isError: !!(result?.isError || error), text: error ? JSON.stringify(error) : text, data: data || {} };
  }
}

const ids = (nodes) => (nodes || []).flatMap((n) => [n.id, ...ids(n.elements)]);
let mcp;
let wp = '';

/** Una página con un contenedor (`Caja`); `publish` la publica. Devuelve el id de la página y el del contenedor. */
async function page(tag, publish) {
  const created = await mcp.call('create-page', { title: `Ensayo ${tag}` });
  const id = Number(created.data.post_id || created.data.id || 0);
  check(`${tag}.0`, !created.isError && id > 0, 'create-page crea la página', created.text.slice(0, 300));
  const box = await mcp.call('build-composition', { post_id: id, mode: 'append', xml_structure: '<e-flexbox configuration-id="Caja"></e-flexbox>' });
  const caja = (box.data.root_element_ids || [])[0];
  check(`${tag}.1`, !box.isError && caja, 'build-composition crea el contenedor', box.text.slice(0, 300));
  if (publish) {
    const pub = await mcp.call('publish-document', { post_id: id });
    const s = await probe('state', `&id=${id}`);
    check(`${tag}.2`, !pub.isError && s.status === 'publish' && s.ids.includes(caja), 'publish-document la publica con el contenedor', `${pub.text.slice(0, 200)} · ${JSON.stringify(s)}`);
  }
  return { id, caja };
}

/** build-composition (dos raíces nuevas), manage-elements (mueve la primera dentro del contenedor) y las lecturas. */
async function scenario(tag, { id, caja }, published) {
  // Dos llamadas, una raíz cada una (dos raíces en un solo XML se envuelven en un e-div-block).
  const first = await mcp.call('build-composition', { post_id: id, mode: 'append', xml_structure: '<e-heading configuration-id="Uno"></e-heading>', element_config: { Uno: { title: `Título ${tag}` } } });
  const built = await mcp.call('build-composition', { post_id: id, mode: 'append', xml_structure: '<e-paragraph configuration-id="Dos"></e-paragraph>', element_config: { Dos: { paragraph: `Texto ${tag}` } } });
  const a = (first.data.root_element_ids || [])[0];
  const b = (built.data.root_element_ids || [])[0];
  let s = await probe('state', `&id=${id}`);
  check(`${tag}.3`, !first.isError && !built.isError && a && b, 'build-composition devuelve el root_element_id de cada raíz', `${first.text.slice(0, 200)} · ${built.text.slice(0, 200)}`);
  if (published) {
    check(`${tag}.4`, s.autosave > 0 && s.auto_ids.includes(a) && !s.ids.includes(a), 'en la publicada el cambio queda en el autoguardado, no en la entrada', JSON.stringify(s));
    check(`${tag}.5`, built.data.version === s.auto_gmt, `la version de build-composition es la del autoguardado (${s.auto_gmt}), no la de la entrada (${s.modified})`, `dio ${built.data.version}`);
  } else {
    check(`${tag}.4`, s.ids.includes(a) && s.ids.includes(b), 'en el borrador el cambio queda en la entrada', JSON.stringify(s));
    check(`${tag}.5`, built.data.version === s.modified, 'la version de build-composition es la de la entrada', `dio ${built.data.version} · ${JSON.stringify(s)}`);
  }
  for (const [what, el, n] of [['el primero', a, 'a'], ['el segundo', b, 'b']]) {
    const r = await mcp.call('get-page-structure', { post_id: id, element_id: el });
    check(`${tag}.6${n}`, !r.isError && (r.data.elements || [])[0]?.id === el, `get-page-structure encuentra ${what} id que devolvió build-composition`, r.text.slice(0, 300));
    check(`${tag}.7${n}`, published ? r.data.pending_changes === true : r.data.pending_changes === undefined, published ? 'y avisa pending_changes' : 'sin pending_changes', r.text.slice(0, 300));
  }
  const moved = await mcp.call('manage-elements', { post_id: id, operations: [{ action: 'move', element_id: a, new_parent_id: caja }] });
  check(`${tag}.8`, !moved.isError && (moved.data.status || 'ok') !== 'error', 'manage-elements mueve el primero dentro del contenedor', moved.text.slice(0, 300));
  s = await probe('state', `&id=${id}`);
  // manage-elements da el post_modified_gmt del autoguardado que tenía en memoria (el de antes de su guardado): no es el de la entrada.
  if (published) check(`${tag}.9`, moved.data.version && moved.data.version !== s.modified, 'manage-elements da una version del autoguardado, no la de la entrada', `dio ${moved.data.version} · ${JSON.stringify(s)}`);
  const inA = await mcp.call('get-page-structure', { post_id: id, element_id: a });
  check(`${tag}.10`, !inA.isError && (inA.data.elements || [])[0]?.id === a, 'get-page-structure encuentra el id movido (el caso real)', inA.text.slice(0, 300));
  const inBox = await mcp.call('get-page-structure', { post_id: id, element_id: caja });
  check(`${tag}.11`, !inBox.isError && ids(inBox.data.elements).includes(a), 'el contenedor muestra el elemento movido adentro', inBox.text.slice(0, 300));
  return { a, b };
}

async function main() {
  const ping = await probe('ping');
  wp = ping.wp;
  log(`== WordPress ${ping.wp} · PHP ${ping.php} · Abilities API ${ping.abilities}`);
  await probe('users');
  mcp = new Client();
  await mcp.init();
  await mcp.tools();

  log('== P publicada: build-composition, manage-elements y get-page-structure');
  const pub = await page('P', true);
  const { a, b } = await scenario('P', pub, true);
  log('== P publicar');
  const done = await mcp.call('publish-document', { post_id: pub.id });
  const s = await probe('state', `&id=${pub.id}`);
  check('P.12', !done.isError && s.ids.includes(a) && s.ids.includes(b), 'publish-document publica lo pendiente', `${done.text.slice(0, 200)} · ${JSON.stringify(s)}`);
  const after = await mcp.call('get-page-structure', { post_id: pub.id, element_id: a });
  check('P.13', !after.isError && (after.data.elements || [])[0]?.id === a && after.data.pending_changes === undefined, 'después de publicar se lee de la entrada, sin pending_changes', after.text.slice(0, 300));

  log('== B control: borrador');
  const draft = await page('B', false);
  await scenario('B', draft, false);
}

try {
  await main();
} catch (e) {
  check('excepcion', false, 'el ensayo terminó con una excepción', e.stack || String(e));
}
writeFileSync(`${dir}/result.json`, JSON.stringify({ wp, checks: results.length, failures, failed: results.filter((x) => !x.ok).map((x) => x.id), results }, null, 1));
log(failures ? `== ${failures} fallas de ${results.length}` : `== todo bien (${results.length})`);
process.exit(failures ? 1 : 0);
