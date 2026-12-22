// Segunda mitad de seo-faq-service.sh: pide por HTTP las páginas que creó la sonda y lee el JSON-LD que publican.
// Uso: node front.mjs <http://host:puerto> <carpeta de resultados>
import { readFileSync, writeFileSync } from 'node:fs';

const [base, out] = process.argv.slice(2);
const probe = JSON.parse(readFileSync(`${out}/result.json`, 'utf8'));
const checks = [];
const check = (ok, what) => { checks.push({ ok: Boolean(ok), what }); };
const plain = (html) => html.replace(/<(script|style)\b[\s\S]*?<\/\1>/gi, ' ').replace(/<[^>]+>/g, ' ')
  .replace(/&amp;/g, '&').replace(/&#0?38;/g, '&').replace(/&nbsp;|&#160;/g, ' ').replace(/&quot;/g, '"').replace(/&#0?39;|&#8217;/g, "'")
  .replace(/\s+/g, ' ').trim().toLowerCase();
const squeeze = (text) => plain(text).replace(/\s+/g, '');
const types = (node) => [].concat(node?.['@type'] ?? []);

async function page(id) {
  const response = await fetch(`${base}/?${id.kind === 'post' ? 'p' : 'page_id'}=${id.id}`, { redirect: 'follow' });
  const html = await response.text();
  const blocks = [...html.matchAll(/<script\b([^>]*)>([\s\S]*?)<\/script>/gi)].filter((m) => /application\/ld\+json/i.test(m[1]));
  const graphs = blocks.map((m) => { try { return JSON.parse(m[2]); } catch { return null; } });
  const own = blocks.findIndex((m) => /digitalisimo-schema-graph/.test(m[1]));
  const body = html.replace(/^[\s\S]*?<body\b[^>]*>/i, '');
  return { status: response.status, html, body, blocks, graph: own >= 0 ? graphs[own]?.['@graph'] ?? [] : [], visible: squeeze(body) };
}

/** Google · FAQPage: mainEntity con Question; cada una con name y acceptedAnswer (Answer con text); todo visible. */
function faqErrors(graph, visible) {
  const pages = graph.filter((n) => types(n).includes('FAQPage'));
  if (pages.length !== 1) return [`hay ${pages.length} nodos FAQPage`];
  const main = pages[0].mainEntity;
  if (!Array.isArray(main) || !main.length) return ['FAQPage.mainEntity no es una lista de preguntas'];
  const errors = [];
  main.forEach((q, i) => {
    if (types(q).join() !== 'Question') errors.push(`mainEntity[${i}] no es Question`);
    if (typeof q.name !== 'string' || !q.name.trim()) errors.push(`pregunta ${i + 1} sin name`);
    const text = q.acceptedAnswer?.text;
    if (types(q.acceptedAnswer).join() !== 'Answer' || typeof text !== 'string' || !text.trim()) { errors.push(`pregunta ${i + 1} sin acceptedAnswer.text`); return; }
    if (!visible.includes(squeeze(q.name))) errors.push(`la pregunta ${i + 1} no se ve en la página`);
    if (!visible.includes(squeeze(text))) errors.push(`la respuesta ${i + 1} no se ve en la página`);
  });
  return errors;
}

function serviceErrors(graph) {
  const byId = new Map(graph.filter((n) => n['@id']).map((n) => [n['@id'], n]));
  const services = graph.filter((n) => types(n).includes('Service'));
  if (services.length !== 1) return [`hay ${services.length} nodos Service`];
  const s = services[0];
  const errors = [];
  if (typeof s.name !== 'string' || !s.name.trim()) errors.push('Service sin name');
  const provider = byId.get(s.provider?.['@id']);
  if (!provider || !provider.name) errors.push('Service.provider no resuelve a la organización del sitio');
  const webpage = byId.get(s.mainEntityOfPage?.['@id']);
  if (!webpage || !types(webpage).includes('WebPage')) errors.push('Service.mainEntityOfPage no resuelve al WebPage');
  return errors;
}

function duplicates(graph) {
  const seen = new Set(); const twice = [];
  for (const node of graph) { if (!node['@id']) continue; if (seen.has(node['@id'])) twice.push(node['@id']); seen.add(node['@id']); }
  return twice;
}
const questions = Object.keys(probe.faq);

for (const failed of probe.failed ?? []) check(false, `sonda: ${failed}`);
check((probe.checks ?? 0) > 0, `la sonda corrió (${probe.checks} comprobaciones dentro de WordPress, ${probe.wp})`);
if (probe.has_text) check((probe.checks ?? 0) >= 25, `la sonda hizo todas sus comprobaciones del texto guardado (${probe.checks})`);

// F1–F3: página de servicio con el acordeón clásico y con el anidado.
for (const [key, label, expected] of [['service', 'acordeón clásico', questions], ['nested', 'acordeón anidado', questions.slice(0, 2)]]) {
  const p = await page({ id: probe.pages[key] });
  check(p.status === 200 && p.blocks.length === 1 && p.graph.length > 0, `F1 ${label}: la página publica un solo bloque JSON-LD, el propio (${p.blocks.length})`);
  const kinds = p.graph.map((n) => types(n).join('+'));
  check(kinds.includes('WebPage+FAQPage') && kinds.includes('Service'), `F1 ${label}: Service y FAQPage en el mismo @graph: ${kinds.join(', ')}`);
  check(faqErrors(p.graph, p.visible).length === 0, `F2 ${label}: FAQPage cumple lo obligatorio de Google: ${faqErrors(p.graph, p.visible).join('; ')}`);
  check(serviceErrors(p.graph).length === 0, `F2 ${label}: Service completo y unido a la página: ${serviceErrors(p.graph).join('; ')}`);
  const names = (p.graph.find((n) => types(n).includes('FAQPage'))?.mainEntity ?? []).map((q) => (q.name ?? '').trim());
  check(JSON.stringify(names) === JSON.stringify(expected), `F3 ${label}: las preguntas son las del acordeón, una vez cada una: ${names.join(' | ')}`);
  check(duplicates(p.graph).length === 0 && p.graph.filter((n) => types(n).includes('WebPage')).length === 1, `F3 ${label}: sin nodos repetidos`);
  if (key === 'service') writeFileSync(`${out}/service-graph.json`, JSON.stringify(p.graph, null, 1));
}

// F4: sin el esquema de preguntas del acordeón no se inventa nada, aunque el acordeón esté en la página.
const silent = await page({ id: probe.pages.silent });
const silentPage = silent.graph.find((n) => types(n).includes('WebPage'));
check(silent.visible.includes(squeeze(questions[0])) && !silent.graph.some((n) => types(n).includes('FAQPage')) && silent.graph.some((n) => types(n).includes('Service')) && /#service$/.test(silentPage?.mainEntity?.['@id'] ?? ''), 'F4: con el esquema del acordeón apagado, sólo Service (ninguna pregunta deducida del texto)');

// F5: una página sin tipo elegido sigue como antes: WebPage + FAQPage, sin Service.
const auto = await page({ id: probe.pages.auto });
check(auto.blocks.length === 1 && auto.graph.some((n) => types(n).join('+') === 'WebPage+FAQPage') && !auto.graph.some((n) => types(n).includes('Service')) && faqErrors(auto.graph, auto.visible).length === 0, `F5: página automática con preguntas, como antes: ${faqErrors(auto.graph, auto.visible).join('; ')}`);

// F6: una entrada del blog conserva su artículo como entidad principal (alcance: sólo Service).
const post = await page({ id: probe.pages.post, kind: 'post' });
const postPage = post.graph.find((n) => types(n).includes('WebPage'));
check(post.blocks.length === 1 && post.graph.some((n) => types(n).includes('BlogPosting')) && !post.graph.some((n) => types(n).includes('FAQPage')) && /#blogposting$/.test(postPage?.mainEntity?.['@id'] ?? ''), `F6: una entrada con preguntas no cambia: ${post.graph.map((n) => types(n).join('+')).join(', ')}`);

const failed = checks.filter((c) => !c.ok);
writeFileSync(`${out}/front.json`, JSON.stringify({ checks: checks.length, failures: failed.length, failed: failed.map((c) => c.what), published_via: probe.published_via ?? null, analyze_ms: probe.analyze_ms ?? null }, null, 1));
for (const c of failed) console.log(`FALLA  ${c.what}`);
console.log(failed.length ? `\n${failed.length} de ${checks.length} comprobaciones fallan.` : `Service + FAQPage y texto guardado: ${checks.length} comprobaciones correctas en el front y ${probe.checks} dentro de WordPress (${probe.wp}; publicado por ${probe.published_via ?? '—'}; analyze-post ${probe.analyze_ms ?? '—'} ms).`);
process.exit(failed.length ? 1 : 0);
