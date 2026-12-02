// Peticiones HTTP de tools-hide-login-late.sh contra el servidor de Playground (ver el .sh). Sale 1 con alguna falla.
import http from 'node:http';
import { readFileSync } from 'node:fs';
const [port, run] = process.argv.slice(2);
const base = `http://127.0.0.1:${port}`;
const user = readFileSync(`${run}/x/user.txt`, 'utf8').trim();
const setup = JSON.parse(readFileSync(`${run}/x/setup.json`, 'utf8'));
let bad = 0;
const check = (ok, what, detail = '') => { console.log(`${ok ? 'ok   ' : 'FALLA'} · ${what}${ok ? '' : ` → ${String(detail).slice(0, 600)}`}`); if (!ok) bad++; };
let jar = {};
function request(method, path, { body, cookies = true } = {}) {
  return new Promise((resolve, reject) => {
    const headers = { Host: `127.0.0.1:${port}` };
    const cookie = Object.entries(jar).map(([k, v]) => `${k}=${v}`).join('; ');
    if (cookies && cookie) headers.Cookie = cookie;
    if (body !== undefined) { headers['Content-Type'] = 'application/x-www-form-urlencoded'; headers['Content-Length'] = Buffer.byteLength(body); }
    const req = http.request({ host: '127.0.0.1', port: Number(port), method, path, headers, timeout: 600_000 }, (res) => {
      const chunks = [];
      res.on('data', (c) => chunks.push(c));
      res.on('end', () => {
        for (const line of [].concat(res.headers['set-cookie'] || [])) {
          const [pair, ...attrs] = line.split(';');
          const at = pair.indexOf('=');
          const name = pair.slice(0, at).trim();
          const value = pair.slice(at + 1).trim();
          const expired = attrs.some((a) => /^\s*max-age=0/i.test(a)) || attrs.some((a) => /^\s*expires=/i.test(a) && Date.parse(a.split('=').slice(1).join('=')) < Date.now());
          if (cookies) { if (expired || value === '' || value === '+') delete jar[name]; else jar[name] = value; }
        }
        resolve({ status: res.statusCode, headers: res.headers, text: Buffer.concat(chunks).toString('utf8') });
      });
    });
    req.on('error', reject);
    req.on('timeout', () => req.destroy(new Error(`tiempo agotado: ${method} ${path}`)));
    if (body !== undefined) req.write(body);
    req.end();
  });
}
const where = (r) => `${r.status} ${r.headers.location || ''}`;
const probe = async () => JSON.parse((await request('GET', '/?digi_probe=1', { cookies: false })).text);
const login = (pwd) => request('POST', '/entrar/', { body: `log=${encodeURIComponent(user)}&pwd=${encodeURIComponent(pwd)}&wp-submit=Acceder&testcookie=1&redirect_to=${encodeURIComponent(`${base}/wp-admin/`)}` });
const dashboard = (r) => r.status === 200 && /id="wpadminbar"|id="adminmenu"/.test(r.text);

check(setup.user_meta.length === 2, 'antes de entrar, las metas de la cuenta están en los dos espacios de la caché (como en el .lat)', JSON.stringify(setup));
let p = await probe();
check(p.early === false && p.now === true, 'antes: WordPress carga los plugins sin WP_REDIS_PREFIX (llega después de wp-settings.php)', JSON.stringify({ early: p.early, now: p.now }));

// 1 · Lo de siempre de «Ocultar acceso».
let r = await request('GET', '/wp-login.php', { cookies: false });
check(r.status === 404, 'wp-login.php responde 404', where(r));
r = await request('GET', '/wp-admin/', { cookies: false });
check(r.status === 302 && r.headers.location === `${base}/`, '/wp-admin sin sesión va a la portada', where(r));
r = await request('GET', '/entrar');
check([301, 302].includes(r.status) && r.headers.location === `${base}/entrar/`, '/entrar va a /entrar/ (una sola URL)', where(r));
jar.wordpress_test_cookie = 'WP%20Cookie%20check';
r = await request('GET', '/entrar/');
check(r.status === 200 && /name="log"/.test(r.text) && /name="pwd"/.test(r.text), '/entrar/ muestra el formulario', where(r));
r = await request('POST', '/entrar/', { body: `log=${encodeURIComponent(user)}&pwd=equivocada&wp-submit=Acceder&testcookie=1` });
check(r.status === 200 && /login_error/.test(r.text) && !Object.keys(jar).some((k) => k.startsWith('wordpress_logged_in_')), 'con la contraseña equivocada no entra y lo dice', where(r));

// 2 · Entrar y abrir el escritorio (el fallo del .lat: 302 a /entrar/?…&reauth=1).
r = await login('clave-de-prueba-123');
check(r.status === 302 && r.headers.location === `${base}/wp-admin/` && Object.keys(jar).some((k) => k.startsWith('wordpress_logged_in_')), 'entra por /entrar/ (302 al escritorio, con su cookie)', where(r));
r = await request('GET', '/wp-admin/');
check(dashboard(r), '/wp-admin/ abre el escritorio, sin pedir otra vez la contraseña (reauth)', where(r));

// 3 · Esa carga del escritorio movió las constantes; la siguiente ya arranca con ellas.
p = await probe();
const req = "require_once ABSPATH . 'wp-settings.php';";
const mark = '/* DIGITALÍSIMO: constantes de la caché de objetos, antes de que arranque WordPress */';
const cfg = p.config;
const after = cfg.slice(cfg.indexOf(req));
check(cfg.includes(mark) && cfg.indexOf(mark) < cfg.indexOf(req) && !/define\(/.test(after) && cfg.indexOf("define( 'WP_REDIS_PREFIX', 'lat-prueba:' );") < cfg.indexOf(req), 'wp-config.php: las constantes quedaron antes del require de wp-settings.php', cfg);
check(p.backups.length === 1 && /^wp-config-antes-de-mover-la-cache-/.test(p.backups[0]), 'copia de wp-config.php antes del cambio', JSON.stringify(p.backups));
check(p.early === true, 'ahora WordPress carga los plugins con WP_REDIS_PREFIX', JSON.stringify({ early: p.early }));
check(['moved', 'done'].includes(p.late?.state), 'el registro dice que se movieron', JSON.stringify(p.late));
r = await request('GET', '/wp-admin/');
check(dashboard(r), '/wp-admin/ sigue abriendo con la misma sesión después del cambio', where(r));
p = await probe();
check(p.late?.state === 'done' && !p.flushed, 'la carga siguiente termina («done») y nunca hubo un vaciado global', JSON.stringify({ late: p.late, flushed: p.flushed }));
check(!p.groups.some((g) => g.startsWith('(sin prefijo)')), 'en el espacio sin prefijo nunca se borró por grupo (puede ser de otros sitios)', JSON.stringify(p.groups));
const html = r.text;

// 4 · Salir, otra vez sin sesión, volver a entrar, contraseña olvidada.
const logout = ((html.match(/href=['"]([^'"]*action=logout[^'"]*)['"]/) || [])[1] || '').replace(/&#0?38;|&amp;/g, '&');
check(Boolean(logout) && logout.includes('/entrar/') && !logout.includes('wp-login.php'), 'el enlace de salir usa la ruta privada', logout || html.slice(0, 400));
if (logout) {
  const url = new URL(logout);
  r = await request('GET', url.pathname + url.search);
  check(r.status === 302 && /\/entrar\/\?loggedout=true/.test(r.headers.location || ''), 'salir lleva a /entrar/?loggedout=true', where(r));
}
r = await request('GET', '/wp-admin/');
check(r.status === 302 && r.headers.location === `${base}/`, 'tras salir, /wp-admin vuelve a la portada', where(r));
jar.wordpress_test_cookie = 'WP%20Cookie%20check';
r = await login('clave-de-prueba-123');
check(r.status === 302 && r.headers.location === `${base}/wp-admin/`, 'vuelve a entrar', where(r));
r = await request('GET', '/wp-admin/');
check(dashboard(r), 'y el escritorio abre', where(r));
r = await request('GET', '/entrar/?action=lostpassword', { cookies: false });
check(r.status === 200 && /name="user_login"/.test(r.text), '«¿Olvidaste tu contraseña?» responde en la ruta privada', where(r));
process.exit(bad ? 1 : 0);
