// Ensayo de punta a punta de las entradas normalizadas del MCP de DIGITALÍSIMO Elements (`Input_Normalize`), contra el
// Playground que levantó elements-mcp-normalize.sh: JSON-RPC real contra /wp-json/elementor/mcp con una contraseña de
// aplicación y la sonda (?digi_nz=…) para leer la `_elementor_data` de la base. Caso real (2026-12-07 a 09, un Asistente
// armando una portada de noticias con elementos atómicos):
//   S1  build-composition con style en texto (el JSON roto del caso real: "id": {"css"}) y 4 tarjetas: se construye
//       y cada configuration-id queda con su estilo                       (antes: «input[style] … object», nada)
//   I1  e-image con src {id, url} (id de la biblioteca): se guarda el id    (antes: image: invalid_value)
//   L1  link {url} en el e-heading y en el contenedor: se guarda destination (antes: could not be resolved)
//   S2  style en texto ambiguo (4 raíces): error con la forma correcta y nada aplicado
//   S3  bloques «configuration-id { … }» en texto: se aplican
//   L2  link en un widget que no lo acepta (e-divider): el aviso dice que va en el contenedor
//   D1  manage-elements duplicate: new_element_id e id_map con los ids que quedaron en la página
//   I2  manage-elements update de e-image con src {id, url}: ok y se guarda el id; style como objeto: ok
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
  const res = await request('GET', `/?digi_nz=${step}&token=${token}${extra}`);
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
    const res = await this.rpc('initialize', { protocolVersion: '2025-06-18', capabilities: {}, clientInfo: { name: 'digi-normalize-e2e', version: '1.0.0' } });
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

const flat = (nodes) => (nodes || []).filter(Boolean).flatMap((n) => [n, ...flat(n.elements)]);
const byId = (tree, id) => flat(tree).find((n) => n.id === id);
const tree = async (id) => (await probe('tree', `&id=${id}`)).tree || [];
const hasStyle = (node) => !!node && Object.keys(node.styles || {}).length > 0;
let mcp;
let wp = '';

async function main() {
  const ping = await probe('ping');
  wp = ping.wp;
  log(`== WordPress ${ping.wp} · PHP ${ping.php} · arreglo ${ping.fix}`);
  await probe('users');
  const att = (await probe('attachment')).id;
  mcp = new Client();
  await mcp.init();
  await mcp.tools();

  const created = await mcp.call('create-page', { title: 'Ensayo portada' });
  const page = Number(created.data.post_id || created.data.id || 0);
  check('0', !created.isError && page > 0, 'create-page crea la página', created.text.slice(0, 300));

  log('== L1 · I1 · S1: el caso real (cada uno en su llamada)');
  let xml = '';
  const config = {};
  for (let c = 1; c <= 4; c++) {
    xml += `<e-flexbox configuration-id="nod-card-${c}"><e-image configuration-id="nod-img-${c}"></e-image><e-paragraph configuration-id="nod-meta-${c}"></e-paragraph><e-heading configuration-id="nod-title-${c}"></e-heading></e-flexbox>`;
    config[`nod-meta-${c}`] = { paragraph: `Sección ${c}` };
    config[`nod-title-${c}`] = { title: `Nota ${c}`, link: { url: `http://${host}/nota-${c}/` } };
  }
  config['nod-card-2'] = { link: { url: `http://${host}/nota-2/`, target: '_blank' } };
  config['nod-title-2'] = { title: 'Nota 2' };
  const built = await mcp.call('build-composition', { post_id: page, mode: 'append', xml_structure: xml, element_config: config });
  const roots = built.data.root_element_ids || [];
  let t = await tree(page);
  const heads = flat(t).filter((n) => n.widgetType === 'e-heading');
  const linked = heads.filter((n) => JSON.stringify(n.settings?.link || {}).includes('/nota-'));
  check('L1.1', !built.isError && roots.length === 4 && heads.length === 4 && linked.length === 3 && JSON.stringify(linked[0].settings.link).includes('destination'), 'link {url} en e-heading (4 tarjetas): se construye y se guarda como destination', `${built.text.slice(0, 300)} · ${heads.map((n) => JSON.stringify(n.settings?.link || null)).join(' | ').slice(0, 400)}`);
  const card2 = byId(t, roots[1]);
  const l2 = JSON.stringify(card2?.settings?.link || {});
  check('L1.2', l2.includes('/nota-2/') && l2.includes('"isTargetBlank":{"$$type":"boolean","value":true}'), 'link {url, target: _blank} en el contenedor de la tarjeta: destination e isTargetBlank', l2.slice(0, 400));

  const pic = await mcp.call('build-composition', { post_id: page, mode: 'append', xml_structure: '<e-flexbox configuration-id="fotos"><e-image configuration-id="foto"></e-image></e-flexbox>', element_config: { foto: { image: { src: { id: att, url: `http://${host}/wp-content/uploads/ensayo.jpg` }, size: 'full' } } } });
  t = await tree(page);
  const foto = byId(t, (pic.data.root_element_ids || [])[0])?.elements?.[0];
  const fsrc = JSON.stringify(foto?.settings?.image || {});
  check('I1', !pic.isError && fsrc.includes(`"value":${att}`) && !fsrc.includes('ensayo.jpg'), 'e-image con src {id, url}: se construye y se guarda el id de la biblioteca, no la url', `${pic.text.slice(0, 300)} · ${fsrc.slice(0, 300)}`);

  const style = '{"sty-card-1":{"overflow: hidden; border-radius: 10px; background-color: #FFFFFF; box-shadow: 0px 4px 14px 0px rgba(0,0,0,0.18); display: flex; flex-direction: column; gap: 10px;"},"sty-img-1":"width: 100%; height: auto; aspect-ratio: 16/9; object-fit: cover;","sty-meta-1":"font-weight: 600; font-size: 13px; color: #D83832;"}';
  const styled = await mcp.call('build-composition', { post_id: page, mode: 'append', xml_structure: xml.replaceAll('nod-', 'sty-'), style });
  const sroots = styled.data.root_element_ids || [];
  check('S1.1', !styled.isError && sroots.length === 4, 'build-composition con style en texto (el JSON roto del caso real, 16 ids en 4 raíces) construye las 4 tarjetas', styled.text.slice(0, 600));
  t = await tree(page);
  const card1 = byId(t, sroots[0]);
  const st1 = JSON.stringify(card1?.styles || {});
  check('S1.2', hasStyle(card1) && st1.includes('border-radius') && /"size":10\b/.test(st1) && st1.includes('#FFFFFF'), 'la primera tarjeta quedó con su estilo (border-radius 10, fondo blanco)', st1.slice(0, 600));
  const img1 = card1 && card1.elements[0];
  check('S1.3', hasStyle(img1), 'su imagen quedó con su estilo', JSON.stringify(img1 || {}).slice(0, 400));

  log('== S2 · S3 · L2');
  const before = flat(t).length;
  const amb = await mcp.call('build-composition', { post_id: page, mode: 'append', xml_structure: xml.replaceAll('nod-', 'amb-'), style: 'padding: 16px; border-radius: 10px;' });
  t = await tree(page);
  check('S2', amb.isError && amb.text.includes('hay 4 elementos raíz') && amb.text.includes('No se aplicó nada') && flat(t).length === before, 'style en texto ambiguo: error con la forma correcta y nada aplicado', amb.text.slice(0, 400));
  const blocks = await mcp.call('build-composition', { post_id: page, mode: 'append', xml_structure: '<e-flexbox configuration-id="caja"><e-divider configuration-id="raya"></e-divider><e-heading configuration-id="tit"></e-heading></e-flexbox>', style: '#caja { padding: 24px; } tit { font-size: 30px; &:hover { color: #D83832; } }', element_config: { raya: { link: { destination: `http://${host}/x/` } } } });
  t = await tree(page);
  const caja = byId(t, (blocks.data.root_element_ids || [])[0]);
  check('S3', !blocks.isError && hasStyle(caja) && hasStyle(caja?.elements?.[1]) && !hasStyle(caja?.elements?.[0]), 'bloques «configuration-id { … }» en texto: cada uno a su elemento', `${blocks.text.slice(0, 300)} · ${JSON.stringify(caja || {}).slice(0, 300)}`);
  const warn = (blocks.data.warnings || []).join(' ');
  check('L2', /"link".*e-divider/.test(warn) && warn.includes('e-div-block') && warn.includes('No pongas link en el contenedor y en sus hijos'), 'link en e-divider (no lo acepta): el aviso dice que va en el contenedor', warn.slice(0, 600));

  log('== D1 · I2: manage-elements');
  const dup = await mcp.call('manage-elements', { post_id: page, operations: [{ action: 'duplicate', element_id: roots[0] }, { action: 'duplicate', element_id: roots[3] }] });
  t = await tree(page);
  const r0 = (dup.data.results || [])[0] || {};
  const r1 = (dup.data.results || [])[1] || {};
  const rootIds = t.map((n) => n.id);
  check('D1.1', !dup.isError && r0.new_element_id && r1.new_element_id && rootIds[rootIds.indexOf(roots[0]) + 1] === r0.new_element_id && rootIds[rootIds.indexOf(roots[3]) + 1] === r1.new_element_id, 'duplicate devuelve new_element_id: la copia que quedó junto a su original', `${dup.text.slice(0, 500)} · ${rootIds.join(',')}`);
  const orig = byId(t, roots[0]);
  const copy = byId(t, r0.new_element_id);
  const want = {};
  flat([orig]).forEach((n, i) => { want[n.id] = flat([copy])[i]?.id; });
  check('D1.2', copy && JSON.stringify(r0.id_map) === JSON.stringify(want) && Object.keys(want).length === 4, 'id_map empareja los 4 ids de la tarjeta con los de su copia', `${JSON.stringify(r0.id_map)} · ${JSON.stringify(want)}`);
  const copyImg = (copy || orig)?.elements?.[0]?.id;
  const upd = await mcp.call('manage-elements', { post_id: page, operations: [{ action: 'update', element_id: copyImg, settings: { image: { src: { id: att, url: `http://${host}/wp-content/uploads/ensayo-300x200.jpg` }, size: 'medium' } }, style: { borderRadius: '6px' } }] });
  t = await tree(page);
  const after = JSON.stringify(byId(t, copyImg)?.settings?.image || {});
  check('I2', !upd.isError && (upd.data.status || '') === 'ok' && after.includes(`"value":${att}`) && after.includes('medium') && !after.includes('ensayo-300x200') && JSON.stringify(upd.data.results?.[0]?.warnings || []).includes('quitó la url') && JSON.stringify(byId(t, copyImg)?.styles || {}).includes('6'), 'manage-elements: e-image con src {id, url} y style en objeto: ok, se guardó el id y el estilo', `${upd.text.slice(0, 400)} · ${after.slice(0, 300)}`);
}

try {
  await main();
} catch (e) {
  check('excepcion', false, 'el ensayo terminó con una excepción', e.stack || String(e));
}
writeFileSync(`${dir}/result.json`, JSON.stringify({ wp, checks: results.length, failures, failed: results.filter((x) => !x.ok).map((x) => x.id), results }, null, 1));
log(failures ? `== ${failures} fallas de ${results.length}` : `== todo bien (${results.length})`);
process.exit(failures ? 1 : 0);
