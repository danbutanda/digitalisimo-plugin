/*
 * Consulta WHOIS de DIGITALÍSIMO Hosting (Digitalisimo_Hosting_Whois).
 * - POST a digitalisimo-hosting/v1/whois con el dominio; el resultado se pinta en la misma página. Si se lanza otra
 *   consulta antes de que termine, la vieja se descarta. ?dominio=ejemplo.com hace la consulta al cargar.
 * - Tres respuestas distintas: registrado o sin registrar, «no pudimos consultar» (con «Intentar de nuevo») y
 *   «todavía no podemos consultar esa extensión». Sin una respuesta del servidor nunca se dice que está libre.
 * - Registrar u otras extensiones: abre ahí mismo el buscador de dominios (el <template> que deja el servidor si hay algo
 *   que vender) con el nombre puesto. Transferir: enlace al producto de transferencia.
 * - Todo lo que viene del visitante o de un registro se pinta con textContent (nunca como HTML).
 */
(() => {
  const c = window.digitalisimoWhois || {};
  const ROOT = '[data-digitalisimo-whois]';
  const el = (tag, cls, text) => { const e = document.createElement(tag); if (cls) e.className = `digitalisimo-whois__${cls}`; if (text !== undefined && text !== null) e.textContent = String(text); return e; };
  const web = (u) => { try { const x = new URL(u, window.location.href); return /^https?:$/.test(x.protocol) ? x.href : ''; } catch (e) { return ''; } };

  // ── Contraste: texto sobre el acento, grises y estados con 4.5:1 sobre los colores reales del sitio ─────────────
  const rgb = (s) => { const m = String(s || '').match(/rgba?\(([^)]+)\)/); if (!m) return null; const p = m[1].split(/[\s,/]+/).filter(Boolean).map(Number); return p.length >= 3 ? { r: p[0], g: p[1], b: p[2], a: p.length > 3 ? p[3] : 1 } : null; };
  const hex = (h) => ({ r: parseInt(h.slice(1, 3), 16), g: parseInt(h.slice(3, 5), 16), b: parseInt(h.slice(5, 7), 16), a: 1 });
  const lum = (x) => { const f = (v) => { const s = v / 255; return s <= 0.03928 ? s / 12.92 : Math.pow((s + 0.055) / 1.055, 2.4); }; return 0.2126 * f(x.r) + 0.7152 * f(x.g) + 0.0722 * f(x.b); };
  const ratio = (a, b) => { const x = lum(a); const y = lum(b); return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05); };
  const bgOf = (node) => { for (let n = node; n && n.nodeType === 1; n = n.parentElement) { const col = rgb(getComputedStyle(n).backgroundColor); if (col && col.a > 0.5) return col; } return { r: 255, g: 255, b: 255, a: 1 }; };
  /** ¿Hay una imagen o un degradado detrás? Entonces el color liso que se alcanza a leer no es el fondo real. */
  const overImage = (node) => { for (let n = node; n && n.nodeType === 1; n = n.parentElement) if (getComputedStyle(n).backgroundImage !== 'none') return true; return false; };
  const best = (bg, list) => list.find((h) => ratio(hex(h), bg) >= 4.5) || (lum(bg) > 0.18 ? '#000000' : '#ffffff');
  function tune(root) {
    const button = root.querySelector('.digitalisimo-whois__submit');
    const acc = button ? rgb(getComputedStyle(button).backgroundColor) : null;
    if (acc) root.style.setProperty('--dhw-on-accent', ratio(acc, hex('#111111')) >= ratio(acc, hex('#ffffff')) ? '#111111' : '#ffffff');
    const own = rgb(getComputedStyle(root).color);
    let bg = bgOf(root);
    const seen = own ? ratio(own, bg) : 21;
    // Con una imagen detrás, o si el texto casi no se vería (menos de 2:1: hay un vídeo u otra capa), el fondo real es otro:
    // el texto del sitio no se toca y los tonos secundarios se eligen para el fondo que ese texto supone.
    const unknown = overImage(root) || seen < 2;
    if (unknown && own) bg = hex(lum(own) > 0.4 ? '#111111' : '#ffffff');
    const light = lum(bg) > 0.18;
    // El color de texto del sitio se respeta; sólo si no llega a 4.5:1 (el gris de fábrica del kit da 4.29) se oscurece.
    if (seen < 4.5 && !unknown) root.style.setProperty('--dhw-text', best(bg, light ? ['#595959', '#404040'] : ['#d9d9d9']));
    root.style.setProperty('--dhw-muted', best(bg, light ? ['#595959', '#404040'] : ['#b3b3b3', '#d9d9d9']));
    root.style.setProperty('--dhw-ok', best(bg, light ? ['#1a7f37', '#0f5a26'] : ['#4ade80', '#86efac']));
    root.style.setProperty('--dhw-warn', best(bg, light ? ['#9a5b00', '#6b3f00'] : ['#fbbf24', '#fde68a']));
    root.style.setProperty('--dhw-no', best(bg, light ? ['#b42318', '#8a1a12'] : ['#f87171', '#fca5a5']));
  }

  // ── Resultado ───────────────────────────────────────────────────────────────────────────────────────────────
  const KNOWN = ['registered', 'available', 'error', 'unsupported'];
  function fact(dl, name, value, note, cls) {
    const box = el('div', 'fact');
    box.appendChild(el('dt', 'name', name));
    const dd = el('dd', 'value');
    if (Array.isArray(value)) { const ul = el('ul', 'list'); value.forEach((v) => ul.appendChild(el('li', null, v))); dd.appendChild(ul); } else dd.appendChild(el('span', null, value));
    if (note) dd.appendChild(el('span', `note${cls ? ` is-${cls}` : ''}`, note));
    box.appendChild(dd);
    dl.appendChild(box);
  }
  function button(text, cls, run) { const b = el('button', cls, text); b.type = 'button'; b.addEventListener('click', run); return b; }
  function link(text, href, cls) { const a = el('a', cls, text); a.href = href; return a; }

  /** El buscador de dominios de siempre, debajo del resultado y con el nombre puesto. */
  function openFinder(box, domain) {
    const tpl = document.getElementById('digitalisimo-whois-finder');
    const old = box.querySelector('[data-digitalisimo-finder]');
    if (old) { old.scrollIntoView({ block: 'start' }); return; }
    if (!tpl || !tpl.content) return;
    const finder = document.importNode(tpl.content, true).querySelector('[data-digitalisimo-finder]');
    if (!finder) return;
    const input = finder.querySelector('input[name="dominio"]');
    if (input) input.value = domain;
    box.appendChild(finder);
    finder.dispatchEvent(new CustomEvent('digitalisimo-finder:mount', { bubbles: true }));
    finder.scrollIntoView({ block: 'start' });
    if (input) input.focus({ preventScroll: true });
  }

  let cards = 0;
  function render(root, d) {
    const out = root.querySelector('.digitalisimo-whois__results');
    out.textContent = '';
    const card = el('section', 'card');
    card.classList.add(`is-${KNOWN.includes(d.status) ? d.status : 'error'}`);
    const title = el('h3', 'domain', d.display || d.domain);
    title.id = `dhw-domain-${++cards}`;
    card.setAttribute('aria-labelledby', title.id);
    card.tabIndex = -1; // para llevarle el foco; no agrega una parada al Tab
    card.appendChild(title);
    if (d.display && d.display !== d.domain) card.appendChild(el('p', 'ascii', d.domain));
    card.appendChild(el('p', 'headline', d.headline));
    if (d.message) card.appendChild(el('p', 'message', d.message));

    if (d.status === 'registered') {
      const dl = el('dl', 'facts');
      const none = 'El registro no lo informa';
      if (!d.partial) {
        if (d.expires) fact(dl, 'Vence', d.expires.text, d.expires.days_text, d.expires.state); else fact(dl, 'Vence', none);
        fact(dl, 'Registrador', d.registrar || none);
        fact(dl, 'Fecha de alta', d.created ? d.created.text : none);
        fact(dl, 'Última modificación', d.updated ? d.updated.text : none);
      }
      fact(dl, 'Servidores DNS', d.nameservers && d.nameservers.length ? d.nameservers : 'No tiene o el registro no los informa');
      if (d.dnssec) fact(dl, 'DNSSEC', d.dnssec.title, d.dnssec.text);
      card.appendChild(dl);
      if (d.states && d.states.length) {
        card.appendChild(el('h4', 'subtitle', 'Estado del dominio'));
        const ul = el('ul', 'states');
        d.states.forEach((s) => { const li = el('li', 'state'); li.appendChild(el('strong', null, s.title)); li.appendChild(el('span', null, s.text)); ul.appendChild(li); });
        card.appendChild(ul);
      }
    }

    const o = d.offers || {};
    const actions = el('div', 'actions');
    if (d.retry) actions.appendChild(button('Intentar de nuevo', 'action', () => lookup(root, d.domain, true)));
    if (o.register) actions.appendChild(button('Registrar este dominio', 'action', () => openFinder(out, d.domain)));
    const transfer = o.transfer ? web(o.transfer.url) : '';
    if (transfer) {
      card.appendChild(el('p', 'offer', `¿Es tuyo? Puedes pasarlo con nosotros${o.transfer.price_text ? ` por ${o.transfer.price_text}` : ''}.`));
      actions.appendChild(link('Transferir mi dominio', transfer, 'action'));
    }
    if (o.others) actions.appendChild(button('Ver otras extensiones', transfer ? 'action-alt' : 'action', () => openFinder(out, d.domain)));
    const registry = d.registry_url ? web(d.registry_url) : '';
    if (registry) { const a = link('Consultarlo en el sitio del registro', registry, d.retry ? 'action-alt' : 'action'); a.target = '_blank'; a.rel = 'noopener nofollow'; actions.appendChild(a); }
    if (actions.childNodes.length) card.appendChild(actions);

    if (d.technical && d.technical.length) {
      const det = el('details', 'tech');
      det.appendChild(el('summary', 'tech-title', 'Detalle técnico'));
      const dl = el('dl', 'tech-list');
      d.technical.forEach((t) => { dl.appendChild(el('dt', null, t.label)); dl.appendChild(el('dd', null, t.value)); });
      det.appendChild(dl);
      card.appendChild(det);
    }
    if (d.status === 'registered') card.appendChild(el('p', 'privacy', 'Por privacidad no mostramos los datos del titular.'));
    out.appendChild(card);
    return card;
  }

  // ── Consulta ────────────────────────────────────────────────────────────────────────────────────────────────
  /** byHand: la pidió el visitante (no ?dominio= al cargar): el foco pasa al resultado, o al cuadro si no lo hay. */
  async function lookup(root, q, byHand) {
    const status = root.querySelector('.digitalisimo-whois__status');
    const out = root.querySelector('.digitalisimo-whois__results');
    const submit = root.querySelector('.digitalisimo-whois__submit');
    const value = String(q || '').trim();
    const input = root.querySelector('.digitalisimo-whois__input');
    const typed = input.value;
    const go = (target) => { if (byHand && input.value === typed) target.focus(); }; // a quien siguió escribiendo no se le quita
    if (!value) { status.classList.remove('is-spoken'); status.textContent = 'Escribe el dominio completo, por ejemplo ejemplo.com.'; return; }
    status.classList.remove('is-spoken');
    const seq = (root._seq = (root._seq || 0) + 1);
    status.textContent = 'Consultando…';
    out.setAttribute('aria-busy', 'true');
    if (submit) submit.disabled = true;
    try {
      const r = await fetch(c.endpoint || '/wp-json/digitalisimo-hosting/v1/whois', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Digitalisimo-Whois': '1' }, body: JSON.stringify({ q: value, nonce: c.nonce || '' }) });
      const d = await r.json().catch(() => null);
      if (seq !== root._seq) return;
      if (!r.ok || !d || !d.status) { out.textContent = ''; status.textContent = (d && typeof d.message === 'string' && d.message) || 'No pudimos consultar en este momento. Intenta de nuevo.'; go(input); return; }
      const card = render(root, d);
      // El resultado ya lo dice en grande: el aviso queda sólo para el lector de pantalla.
      status.classList.add('is-spoken');
      status.textContent = `${d.display || d.domain}: ${d.headline}.`;
      go(card);
    } catch (e) {
      if (seq === root._seq) { out.textContent = ''; status.textContent = 'No pudimos consultar en este momento. Revisa tu conexión e intenta de nuevo.'; go(input); }
    } finally {
      if (seq === root._seq) { out.setAttribute('aria-busy', 'false'); if (submit) submit.disabled = false; }
    }
  }

  document.addEventListener('submit', (event) => {
    const form = event.target;
    const root = form && form.closest && form.closest(ROOT);
    if (!root || !form.classList.contains('digitalisimo-whois__form')) return;
    event.preventDefault();
    event.stopImmediatePropagation();
    lookup(root, form.querySelector('input[name="dominio"]').value, true);
  }, true);

  const init = () => {
    let linked = '';
    try { linked = new URL(window.location.href).searchParams.get('dominio') || ''; } catch (e) { linked = ''; }
    document.querySelectorAll(ROOT).forEach((root, n) => {
      tune(root);
      const i = root.querySelector('input[name="dominio"]');
      if (!i) return;
      if (!i.value.trim() && linked) i.value = linked.slice(0, 253); // el elemento atómico no lo rellena en el servidor
      if (n === 0 && linked && i.value.trim()) lookup(root, i.value);
    });
  };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
