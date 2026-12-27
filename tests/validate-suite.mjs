import { execFileSync } from 'node:child_process';
import { existsSync, readFileSync, readdirSync, statSync } from 'node:fs';
import { join } from 'node:path';
import { checkElementsVersionB } from './lib/elements-version-b.mjs';

const packageDir = process.env.DIGITALISIMO_PACKAGE_DIR || '.';

const modules = [
  { dir: 'digitalisimo-seo', file: 'digitalisimo-integrations.php', zip: 'digitalisimo-seo-1.0.287.zip', version: '1.0.287' },
  { dir: 'digitalisimo-ia-tools', folder: 'digitalisimo.chatbot', file: 'digitalisimo-chatbot.php', zip: 'digitalisimo-ia-tools-1.0.111.zip', version: '1.0.111' },
  { dir: 'digitalisimo-hosting', file: 'digitalisimo-hosting.php', zip: 'digitalisimo-hosting-1.0.47.zip', version: '1.0.47' },
  { dir: 'digitalisimo-backups', file: 'digitalisimo-backups.php', zip: 'digitalisimo-backups-1.0.94.zip', version: '1.0.94' },
];
const toolsModule = { dir: 'digitalisimo-tools', file: 'digitalisimo-tools.php', zip: 'digitalisimo-tools-1.0.64.zip', version: '1.0.64' };
const elementsModule = { dir: 'digitalisimo-elements', file: 'pro-elements.php', zip: 'digitalisimo-elements-4.3.0.237.zip', version: '4.3.0.237' };
const migrationModule = { dir: 'digitalisimo-migration', file: 'digitalisimo-migration.php', zip: 'digitalisimo-migration-1.0.52.zip', version: '1.0.52' };
// DIGITALÍSIMO Tienda: extensiones de la tienda en un solo plugin con módulos, todos apagados de fábrica (docs/TIENDA.md).
// Público como los demás: en los catálogos y en «Instalar todos» cuando WooCommerce está activo.
const storeModule = { dir: 'digitalisimo-store', file: 'digitalisimo-store.php', zip: 'digitalisimo-store-1.0.6.zip', version: '1.0.6' };
// DIGITALÍSIMO Seguridad: protección del sitio con buenos valores de fábrica, por módulos (docs/SEGURIDAD.md). Público y
// sin requisitos: en los catálogos y en «Instalar todos».
const securityModule = { dir: 'digitalisimo-security', file: 'digitalisimo-security.php', zip: 'digitalisimo-security-1.0.1.zip', version: '1.0.1' };
const themeModule = { dir: 'digitalisimo-theme', file: 'style.css', zip: 'digitalisimo-theme-1.0.6.zip', version: '1.0.6' };
const webpModule = readFileSync('digitalisimo-tools/modules/class-media-webp.php', 'utf8');
const toolsMenu = readFileSync('digitalisimo-tools/modules/elementor-network-templates/class-network-admin.php', 'utf8');
const toolsBootstrap = readFileSync('digitalisimo-tools/modules/elementor-network-templates/class-module.php', 'utf8');
if (!webpModule.includes('type="button" id="digitalisimo-webp-start"') || !webpModule.includes("admin_url( 'admin-ajax.php' )") || !webpModule.includes('self::site_ids( $network, $site_id )') || !webpModule.includes('$site_id !== get_current_blog_id()')) throw new Error('WebP debe conservar la pantalla y limitar el trabajo al sitio seleccionado.');
if (!webpModule.includes("wp_update_post( $change, true )") || !webpModule.includes('update_attached_file( $attachment_id, $saved[\'path\'] )') || !webpModule.includes('wp_generate_attachment_metadata( $attachment_id, $saved[\'path\'] )') || !webpModule.includes('wp_update_attachment_metadata( $attachment_id, $metadata )') || !webpModule.includes('wp_unique_filename') || !webpModule.includes('self::clear_errors( $network, $site_id )') || webpModule.includes("array( 'key' => self::META_DONE, 'compare' => 'NOT EXISTS' )")) throw new Error('WebP debe actualizar el adjunto real y volver a procesar los JPG/PNG marcados por versiones anteriores.');
if (!webpModule.includes("add_filter( 'display_media_states'") || !webpModule.includes("add_filter( 'wp_prepare_attachment_for_js'") || !webpModule.includes('self::META_DONE, true') || !webpModule.includes('wp_normalize_path( $file ) === wp_normalize_path( $optimized_file )') || !webpModule.includes("'image/webp' === get_post_mime_type")) throw new Error('La etiqueta de optimización debe identificar sólo adjuntos WebP convertidos por Tools.');
if (!toolsMenu.includes('self::network_context() ? network_admin_url') || !toolsMenu.includes('self::context_field()') || !toolsBootstrap.includes('Network_Admin::init(); if ( ! is_multisite() ) return;')) throw new Error('Tools debe conservar el contexto y ofrecer WebP en WordPress individual.');
for (const directory of ['digitalisimo-seo', 'digitalisimo-ia-tools', 'digitalisimo-hosting', 'digitalisimo-store', 'digitalisimo-security']) if (!readFileSync(join(directory, 'includes/class-digitalisimo-updater.php'), 'utf8').includes('digitalisimo_context')) throw new Error(`El actualizador de ${directory} debe conservar el contexto de origen.`);
const phpFiles = [];
function walk(dir) {
  for (const entry of readdirSync(dir)) {
    const filename = join(dir, entry);
    if (statSync(filename).isDirectory()) walk(filename);
    else if (filename.endsWith('.php')) phpFiles.push(filename);
  }
}

for (const module of modules) {
  const main = join(module.dir, module.file);
	const zip = join(packageDir, module.zip);
  if (!existsSync(main) || !existsSync(zip)) throw new Error(`Falta ${main} o ${zip}`);
  const source = readFileSync(main, 'utf8');
  if (!source.includes(`Version: ${module.version}`)) throw new Error(`Versión incorrecta en ${main}`);
  if (!source.includes(`Update URI: https://github.com/danbutanda/digitalisimo-plugin/${module.zip.replace(/-[0-9.]+\.zip$/, '')}`)) throw new Error(`Falta Update URI en ${main}`);
	const zipListing = execFileSync('unzip', ['-Z1', zip], { encoding: 'utf8' });
	if (!zipListing.includes(`${module.folder ?? module.dir}/${module.file}`)) throw new Error(`El ZIP ${zip} no conserva su archivo principal`);
	if (zipListing.includes('.DS_Store')) throw new Error(`El ZIP ${zip} contiene archivos de sistema`);
  if (module.dir === 'digitalisimo-seo' && ['class-performance-manager.php', 'class-performance-hero.php', 'class-performance-font-inline.php', 'class-performance-css-audit.php', 'class-asset-diagnostics.php', 'class-performance-measurements.php'].some((file) => !zipListing.includes(`includes/performance/${file}`))) throw new Error('El ZIP SEO no contiene el módulo de rendimiento.');
  if (module.dir === 'digitalisimo-seo' && !zipListing.includes('assets/js/performance-css-audit.js')) throw new Error('El ZIP SEO no contiene la auditoría CSS del navegador.');
  if (module.dir === 'digitalisimo-seo' && !zipListing.includes('includes/class-tools-update-bridge.php')) throw new Error('El ZIP SEO no contiene el puente de actualización de Tools.');
  walk(module.dir);
}
{
  const main = join(toolsModule.dir, toolsModule.file);
  const zip = join(packageDir, toolsModule.zip);
  if (!existsSync(main) || !existsSync(zip)) throw new Error(`Falta ${main} o ${zip}`);
  const source = readFileSync(main, 'utf8');
  if (!source.includes(`Version: ${toolsModule.version}`)) throw new Error(`Versión incorrecta en ${main}`);
  if (!source.includes('Update URI: https://github.com/danbutanda/digitalisimo-plugin/digitalisimo-tools')) throw new Error('Falta Update URI en DIGITALÍSIMO Tools');
  const listing = execFileSync('unzip', ['-Z1', zip], { encoding: 'utf8' });
  if (!listing.includes(`${toolsModule.dir}/${toolsModule.file}`) || listing.includes('.DS_Store')) throw new Error('El paquete de DIGITALÍSIMO Tools no tiene una estructura válida');
  if (!readFileSync(join(toolsModule.dir, 'modules/elementor-network-templates/class-network-admin.php'), 'utf8').includes("'Herramientas', $capability, self::PAGE")) throw new Error('El submenú de DIGITALÍSIMO Tools debe mostrarse como Herramientas.');
  for (const required of ['class-registry.php', 'class-sync.php', 'class-dependency-resolver.php', 'class-elementor-adapter.php', 'class-network-admin.php', 'assets/media-badges.js', 'assets/media-badges.css', 'modules/php-snippets/class-store.php', 'modules/php-snippets/class-stream.php', 'modules/php-snippets/class-guard.php', 'modules/php-snippets/class-runner.php', 'modules/php-snippets/class-tester.php', 'modules/php-snippets/class-import.php', 'modules/php-snippets/class-admin.php', 'assets/js/php-snippets.js', 'includes/class-theme-updates.php', 'includes/class-theme-catalog.php']) if (!listing.includes(required)) throw new Error(`Falta ${required} en DIGITALÍSIMO Tools`);
  // Actualizaciones y sección «Tema» de DIGITALÍSIMO Tools: las cubre aunque el tema no esté cargado.
  for (const required of ['includes/class-theme-updates.php', 'includes/class-theme-catalog.php']) if (!source.includes(`'${required}'`)) throw new Error(`digitalisimo-tools.php debe cargar ${required}`);
  if (listing.includes('modules/elementor-slider/') || listing.includes('assets/slider-optimizado.css') || source.includes('modules/elementor-slider/class-module.php')) throw new Error('El slider ya no debe formar parte de DIGITALÍSIMO Tools.');
}

const declarations = new Map();
{
  const main = join(elementsModule.dir, elementsModule.file);
  const zip = join(packageDir, elementsModule.zip);
  if (!existsSync(main) || !existsSync(zip)) throw new Error(`Falta ${main} o ${zip}`);
  const source = readFileSync(main, 'utf8');
  if (!source.includes(`Version: ${elementsModule.version}`) || source.includes('Requires Plugins: elementor') || !source.includes('Update URI: https://github.com/danbutanda/digitalisimo-plugin/digitalisimo-elements')) throw new Error('DIGITALÍSIMO Elements trae su propio núcleo de Elementor (no lo exige) y tiene su actualizador propio.');
  const listing = execFileSync('unzip', ['-Z1', zip], { encoding: 'utf8' });
  // Núcleo de Elementor incluido (carpeta elementor/, sin tocar) junto al núcleo derivado de Pro (carpeta core/).
  const manifest = JSON.parse(readFileSync(join(elementsModule.dir, 'elementor/digitalisimo-core.json'), 'utf8'));
  if (!readFileSync(join(elementsModule.dir, 'elementor/elementor.php'), 'utf8').includes(`define( 'ELEMENTOR_VERSION', '${manifest.version}' );`)) throw new Error('El manifiesto del núcleo incluido no coincide con su versión de Elementor.');
  // Ningún archivo ajeno en el núcleo incluido: ni en la carpeta (huella) ni en el ZIP (número de archivos).
  const tree = JSON.parse(execFileSync('python3', ['scripts/elementor-core-tree.py', join(elementsModule.dir, 'elementor')], { encoding: 'utf8' }));
  if (tree.files !== manifest.files || tree.tree_sha256 !== manifest.tree_sha256) throw new Error(`digitalisimo-elements/elementor no coincide con su manifiesto (${tree.files} archivos frente a ${manifest.files}).`);
  // Versión B (docs/MARCA_PROPIA.md, «Fase 4»): la Release publica el paquete transformado (MARCA_PAQUETE=1). Con
  // MARCA_PAQUETE=1 el ZIP tiene que ser el transformado y sin ella el de siempre: ninguno pasa por el otro.
  const versionB = process.env.MARCA_PAQUETE === '1';
  const transformed = listing.split('\n').includes(`${elementsModule.dir}/marca/indice.php`);
  if (versionB !== transformed) throw new Error(versionB ? 'MARCA_PAQUETE=1: el ZIP de Elements debe ser el paquete transformado de la versión B (motor/ y marca/indice.php).' : 'El ZIP de Elements es el paquete transformado (versión B): valídalo con MARCA_PAQUETE=1.');
  const coreDir = versionB ? 'motor' : 'elementor';
  // En la versión B lo del núcleo va en motor/ y los idiomas PHP como dg-<idioma>.l10n.php.
  const shipped = (path) => (versionB ? path.replace(/^elementor\//, 'motor/').replace(/^motor\/languages\/elementor-/, 'motor/languages/dg-') : path);
  if (versionB) console.log(`Versión B de Elements: ${checkElementsVersionB({ zip, dir: elementsModule.dir })}.`);
  const zippedCore = listing.split('\n').filter((entry) => entry.startsWith(`${elementsModule.dir}/${coreDir}/`) && !entry.endsWith('/') && entry !== `${elementsModule.dir}/elementor/digitalisimo-core.json` && entry !== `${elementsModule.dir}/elementor/digitalisimo-core.json.php`);
  if (!versionB && zippedCore.length !== manifest.files) throw new Error(`El ZIP de Elements lleva ${zippedCore.length} archivos del núcleo incluido y su manifiesto ${manifest.files}.`);
  // Cero rastro (2026-12-09): los documentos del núcleo (readme.txt, changelog.txt, license.txt…) van en el ZIP como
  // <nombre>.php que pedidos por URL no devuelven nada (mismo número de archivos); sólo quedan las guías del MCP que su
  // PHP lee como .md, y el .htaccess de la carpeta niega .md y .txt en Apache.
  // En la versión B el readme.txt y el changelog.txt del núcleo no se publican (sólo quedan en marca/originales.php).
  const coreDocs = zippedCore.filter((entry) => /\.(md|markdown|txt)$/i.test(entry) && !entry.startsWith(`${elementsModule.dir}/${coreDir}/modules/mcp/static-resources/`));
  if (coreDocs.length) throw new Error(`El ZIP de Elements sirve documentos del núcleo por URL: ${coreDocs.slice(0, 5).join(', ')}.`);
  for (const doc of versionB ? ['license.txt'] : ['readme.txt', 'changelog.txt', 'license.txt']) if (!zippedCore.includes(`${elementsModule.dir}/${coreDir}/${doc}.php`)) throw new Error(`El ZIP de Elements no lleva ${coreDir}/${doc}.php.`);
  // Cero rastro (fase 2): los JSON propios que sólo lee PHP van como <nombre>.json.php con `<?php __halt_compiler();` en la
  // primera línea y el mismo contenido (scripts/build-packages.sh, json_to_php); el .json no se sirve por URL. En la
  // versión B salen como PHP generado (motor/digitalisimo-core.php, marca/reglas.php, marca/vocabulario.php), que
  // comprueba checkElementsVersionB().
  for (const own of versionB ? [] : ['elementor/digitalisimo-core.json', 'marca/reglas.json', 'marca/vocabulario.json']) {
    if (listing.split('\n').includes(`${elementsModule.dir}/${own}`)) throw new Error(`El ZIP de Elements sirve ${own} por URL (debe ir como ${own}.php).`);
    if (!listing.split('\n').includes(`${elementsModule.dir}/${own}.php`)) throw new Error(`El ZIP de Elements no lleva ${own}.php.`);
    const text = execFileSync('unzip', ['-p', zip, `${elementsModule.dir}/${own}.php`], { encoding: 'utf8', maxBuffer: 64 * 1024 * 1024 });
    if (!text.startsWith('<?php __halt_compiler();\n') || text.slice('<?php __halt_compiler();\n'.length) !== readFileSync(join(elementsModule.dir, own), 'utf8')) throw new Error(`${own}.php del ZIP de Elements no es «<?php __halt_compiler();» y el ${own} del repositorio.`);
  }
  const salesJson = listing.split('\n').filter((entry) => entry.startsWith(`${elementsModule.dir}/modules/digitalisimo-sales/templates/`) && /\.json(\.php)?$/.test(entry));
  if (!salesJson.length || salesJson.some((entry) => entry.endsWith('.json'))) throw new Error(`Las plantillas del kit de ventas deben ir como .json.php en el ZIP de Elements: ${salesJson.filter((e) => e.endsWith('.json')).slice(0, 3).join(', ') || 'no hay ninguna'}.`);
  const htaccess = listing.split('\n').includes(`${elementsModule.dir}/.htaccess`) ? execFileSync('unzip', ['-p', zip, `${elementsModule.dir}/.htaccess`], { encoding: 'utf8' }) : '';
  // Con mod_alias y nunca `Require`, `Order` ni `Deny`: con «AllowOverride FileInfo» (o «Limit Options FileInfo», la del
  // paquete wordpress de Ubuntu) daban 500 a todo lo de la carpeta; ni `RewriteEngine`, que anulaba aquí las reglas de
  // reescritura del .htaccess de la raíz (tests/playground/elements-htaccess.sh, revisiones del 2026-12-10).
  const htRules = htaccess.split('\n').filter((l) => l.trim() && !l.trim().startsWith('#')).join('\n');
  if (!/<IfModule mod_alias\.c>\s*RedirectMatch 403 "\(\?i\)\\\.\(txt\|md\|markdown\)\$"\s*<\/IfModule>/.test(htRules) || /\b(Require|Order|Deny|Allow|Rewrite\w*)\b/.test(htRules)) throw new Error('El ZIP de Elements debe llevar su .htaccess que niega .md y .txt con mod_alias (RedirectMatch 403), sin Require, Order, Deny ni Rewrite.');
  for (const required of ['digitalisimo-core.php', 'digitalisimo-identity.php', 'assets/digitalisimo/identity.css', 'modules/digitalisimo-conditions/class-visitor-content.php', 'elementor/elementor.php', 'elementor/includes/plugin.php', 'elementor/vendor/autoload_packages.php', 'elementor/vendor/autoload.php', 'elementor/languages/elementor-es_MX.l10n.php', 'elementor/languages/elementor-es_ES.l10n.php', 'core/compatibility/compatibility.php', 'modules/digitalisimo-theme/class-module.php', 'modules/digitalisimo-theme/class-hello-header-footer.php']) if (!listing.includes(`${elementsModule.dir}/${shipped(required)}`)) throw new Error(`Falta ${shipped(required)} en DIGITALÍSIMO Elements`);
  // La marca propia del constructor (núcleo incluido) se aplica en tiempo de ejecución: el núcleo no se edita.
  if (!source.includes('Digitalisimo_Elements_Identity::init();') || /Description:[^\n]*Elementor/.test(source)) throw new Error('DIGITALÍSIMO Elements debe cargar su identidad propia y no nombrar el núcleo en su descripción.');
  if (!source.includes("Digitalisimo_Elements_Core::load();") || source.indexOf("Digitalisimo_Elements_Core::load();") > source.indexOf("require_once __DIR__ . '/digitalisimo-compat.php';")) throw new Error('El núcleo incluido debe cargarse antes que el resto de DIGITALÍSIMO Elements.');
  for (const required of ['pro-elements.php', 'plugin.php', 'license.txt.php', 'COPYING', 'digitalisimo-updater.php', 'digitalisimo-compat.php', 'digitalisimo-brand.php', 'vendor/autoload.php', 'vendor/composer/ClassLoader.php', 'vendor/composer/autoload_real.php', 'assets/digitalisimo/logo-negro.webp', 'assets/digitalisimo/logo-blanco.webp', 'assets/digitalisimo/icono.png', 'modules/digitalisimo-slider/class-module.php', 'modules/digitalisimo-slider/class-widget.php', 'assets/css/slider-optimizado.css', 'assets/js/slider-optimizado.js', 'modules/digitalisimo-widgets/class-registry.php', 'modules/digitalisimo-widgets/class-animated-link.php', 'assets/css/animated-link.css', 'modules/digitalisimo-widgets/class-fancy-list.php', 'assets/css/fancy-list.css', 'modules/digitalisimo-widgets/class-document-viewer.php', 'assets/css/document-viewer.css', 'modules/digitalisimo-widgets/class-carousel-engine.php', 'modules/digitalisimo-widgets/class-widget-alias.php', 'modules/digitalisimo-widgets/class-logos.php', 'assets/css/logos.css', 'modules/digitalisimo-widgets/class-brand-carousel.php', 'assets/css/carousel-engine.css', 'assets/js/carousel-engine.js', 'modules/digitalisimo-widgets/class-logo-carousel.php', 'modules/digitalisimo-widgets/class-tooltip.php', 'modules/digitalisimo-widgets/class-badge.php', 'modules/digitalisimo-widgets/class-export-skip.php', 'modules/digitalisimo-widgets/class-shortcode-guard.php', 'modules/digitalisimo-widgets/class-text-relief.php', 'modules/digitalisimo-widgets/assets/css/text-relief.css', 'modules/digitalisimo-widgets/assets/js/text-relief.js', 'modules/digitalisimo-widgets/assets/css/tooltip.css', 'modules/digitalisimo-widgets/assets/js/tooltip.js', 'modules/digitalisimo-widgets/assets/css/badge.css', 'modules/digitalisimo-f7b/assets/css/nested-slider-counter.css', 'modules/digitalisimo-f7b/assets/js/nested-slider-counter.js', 'modules/digitalisimo-front/class-facades.php', 'modules/digitalisimo-front/class-facade-images.php', 'modules/digitalisimo-front/assets/facade.js', 'modules/digitalisimo-front/assets/facade.css', 'modules/digitalisimo-convert/class-module.php', 'modules/digitalisimo-convert/class-translator.php', 'modules/digitalisimo-convert/maps/blockquote.php', 'modules/digitalisimo-widgets/class-blockquote.php', 'assets/css/blockquote.css', 'modules/digitalisimo-carousel/class-module.php', 'modules/digitalisimo-carousel/class-engine.php', 'modules/digitalisimo-carousel/class-base-widget.php', 'modules/digitalisimo-carousel/trait-nested-controls.php', 'modules/digitalisimo-carousel/assets/css/carousel.css', 'modules/digitalisimo-carousel/assets/js/carousel.js', 'modules/digitalisimo-carousel/assets/css/carousel-3d.css', 'modules/digitalisimo-carousel/assets/js/carousel-3d.js', 'modules/digitalisimo-carousel/assets/css/carousel-lazy.css', 'modules/digitalisimo-carousel/assets/js/carousel-lazy.js', 'modules/digitalisimo-carousel/widgets/class-nested-carousel.php', 'modules/digitalisimo-carousel/widgets/class-media-carousel.php', 'modules/digitalisimo-carousel/widgets/class-testimonial-carousel.php', 'modules/digitalisimo-carousel/widgets/class-reviews.php', 'modules/digitalisimo-carousel/widgets/class-slides.php', 'modules/digitalisimo-carousel/assets/js/nested-carousel-editor.js', 'modules/digitalisimo-convert/maps/_carousel-classes.php', 'modules/digitalisimo-convert/maps/nested-carousel.php', 'modules/digitalisimo-convert/maps/media-carousel.php', 'modules/digitalisimo-convert/maps/testimonial-carousel.php', 'modules/digitalisimo-convert/maps/reviews.php', 'modules/digitalisimo-convert/maps/slides.php', 'modules/digitalisimo-import/kits/class-pro-convert.php', 'modules/digitalisimo-content/class-module.php', 'modules/digitalisimo-content/class-cards.php', 'modules/digitalisimo-content/widgets/class-animated-headline.php', 'modules/digitalisimo-content/widgets/class-call-to-action.php', 'modules/digitalisimo-content/widgets/class-code-highlight.php', 'modules/digitalisimo-content/widgets/class-countdown.php', 'modules/digitalisimo-content/widgets/class-flip-box.php', 'modules/digitalisimo-content/widgets/class-gallery.php', 'modules/digitalisimo-content/widgets/class-hotspot.php', 'modules/digitalisimo-content/widgets/class-lottie.php', 'modules/digitalisimo-content/widgets/class-price-list.php', 'modules/digitalisimo-content/widgets/class-price-table.php', 'modules/digitalisimo-content/widgets/class-progress-tracker.php', 'modules/digitalisimo-content/widgets/class-share-buttons.php', 'modules/digitalisimo-content/widgets/class-table-of-contents.php', 'modules/digitalisimo-content/widgets/class-video-playlist.php', 'modules/digitalisimo-content/assets/css/animated-headline.css', 'modules/digitalisimo-content/assets/css/call-to-action.css', 'modules/digitalisimo-content/assets/css/code-highlight.css', 'modules/digitalisimo-content/assets/css/countdown.css', 'modules/digitalisimo-content/assets/css/flip-box.css', 'modules/digitalisimo-content/assets/css/gallery.css', 'modules/digitalisimo-content/assets/css/hotspot.css', 'modules/digitalisimo-content/assets/css/lottie.css', 'modules/digitalisimo-content/assets/css/price-list.css', 'modules/digitalisimo-content/assets/css/price-table.css', 'modules/digitalisimo-content/assets/css/progress-tracker.css', 'modules/digitalisimo-content/assets/css/share-buttons.css', 'modules/digitalisimo-content/assets/css/table-of-contents.css', 'modules/digitalisimo-content/assets/css/video-playlist.css', 'modules/digitalisimo-content/assets/js/animated-headline.js', 'modules/digitalisimo-content/assets/js/code-highlight.js', 'modules/digitalisimo-content/assets/js/countdown.js', 'modules/digitalisimo-content/assets/js/flip-box-editor.js', 'modules/digitalisimo-content/assets/js/gallery.js', 'modules/digitalisimo-content/assets/js/hotspot.js', 'modules/digitalisimo-content/assets/js/lottie.js', 'modules/digitalisimo-content/assets/js/progress-tracker.js', 'modules/digitalisimo-content/assets/js/share-buttons.js', 'modules/digitalisimo-content/assets/js/table-of-contents.js', 'modules/digitalisimo-content/assets/js/video-playlist.js', 'modules/digitalisimo-content/assets/lottie/default.json', 'modules/digitalisimo-convert/maps/animated-headline.php', 'modules/digitalisimo-convert/maps/code-highlight.php', 'modules/digitalisimo-convert/maps/table-of-contents.php', 'modules/digitalisimo-convert/maps/share-buttons.php', 'modules/digitalisimo-convert/maps/call-to-action.php', 'modules/digitalisimo-convert/maps/flip-box.php', 'modules/digitalisimo-convert/maps/price-list.php', 'modules/digitalisimo-convert/maps/price-table.php', 'modules/digitalisimo-convert/maps/gallery.php', 'modules/digitalisimo-convert/maps/hotspot.php', 'modules/digitalisimo-convert/maps/lottie.php', 'modules/digitalisimo-convert/maps/video-playlist.php', 'modules/digitalisimo-convert/maps/countdown.php', 'modules/digitalisimo-convert/maps/progress-tracker.php', 'modules/digitalisimo-loop/assets/css/loop-carousel.css', 'modules/digitalisimo-loop/assets/css/loop.css', 'modules/digitalisimo-loop/assets/css/loop-grid.css', 'modules/digitalisimo-loop/assets/css/portfolio.css', 'modules/digitalisimo-loop/assets/css/posts-cards.css', 'modules/digitalisimo-loop/assets/css/posts.css', 'modules/digitalisimo-loop/assets/css/taxonomy-filter.css', 'modules/digitalisimo-loop/assets/js/loop-grid.js', 'modules/digitalisimo-loop/assets/js/loop.js', 'modules/digitalisimo-loop/assets/js/portfolio.js', 'modules/digitalisimo-loop/assets/js/taxonomy-filter-editor.js', 'modules/digitalisimo-loop/assets/js/taxonomy-filter.js', 'modules/digitalisimo-loop/class-archive-skin-base.php', 'modules/digitalisimo-loop/class-archive-skin-cards.php', 'modules/digitalisimo-loop/class-archive-skin-classic.php', 'modules/digitalisimo-loop/class-archive-skin-full-content.php', 'modules/digitalisimo-loop/class-loop-base.php', 'modules/digitalisimo-loop/class-loop-skin.php', 'modules/digitalisimo-loop/class-loop-skin-post.php', 'modules/digitalisimo-loop/class-loop-skin-post-taxonomy.php', 'modules/digitalisimo-loop/class-loop-skin-product.php', 'modules/digitalisimo-loop/class-loop-skin-product-taxonomy.php', 'modules/digitalisimo-loop/class-loop-skin-taxonomy.php', 'modules/digitalisimo-loop/class-module.php', 'modules/digitalisimo-loop/class-posts-base.php', 'modules/digitalisimo-loop/class-skin-base.php', 'modules/digitalisimo-loop/class-skin-cards.php', 'modules/digitalisimo-loop/class-skin-classic.php', 'modules/digitalisimo-loop/class-skin-content-base.php', 'modules/digitalisimo-loop/class-skin-full-content.php', 'modules/digitalisimo-loop/widgets/class-archive-posts.php', 'modules/digitalisimo-loop/widgets/class-loop-carousel.php', 'modules/digitalisimo-loop/widgets/class-loop-grid.php', 'modules/digitalisimo-loop/widgets/class-portfolio.php', 'modules/digitalisimo-loop/widgets/class-posts.php', 'modules/digitalisimo-loop/widgets/class-taxonomy-filter.php', 'modules/digitalisimo-convert/maps/_loop-pagination.php', 'modules/digitalisimo-convert/maps/_posts.php', 'modules/digitalisimo-convert/maps/posts.php', 'modules/digitalisimo-convert/maps/archive-posts.php', 'modules/digitalisimo-convert/maps/portfolio.php', 'modules/digitalisimo-convert/maps/loop-grid.php', 'modules/digitalisimo-convert/maps/loop-carousel.php', 'modules/digitalisimo-convert/maps/taxonomy-filter.php', 'modules/digitalisimo-theme-elements/class-module.php', 'modules/digitalisimo-theme-elements/widgets/class-title-base.php', 'modules/digitalisimo-theme-elements/widgets/class-site-logo.php', 'modules/digitalisimo-theme-elements/widgets/class-site-title.php', 'modules/digitalisimo-theme-elements/widgets/class-page-title.php', 'modules/digitalisimo-theme-elements/widgets/class-post-title.php', 'modules/digitalisimo-theme-elements/widgets/class-archive-title.php', 'modules/digitalisimo-theme-elements/widgets/class-post-excerpt.php', 'modules/digitalisimo-theme-elements/widgets/class-post-content.php', 'modules/digitalisimo-theme-elements/widgets/class-featured-image.php', 'modules/digitalisimo-theme-elements/widgets/class-post-info.php', 'modules/digitalisimo-theme-elements/widgets/class-post-navigation.php', 'modules/digitalisimo-theme-elements/widgets/class-author-box.php', 'modules/digitalisimo-theme-elements/widgets/class-post-comments.php', 'modules/digitalisimo-theme-elements/widgets/class-search-form.php', 'modules/digitalisimo-theme-elements/widgets/class-sitemap.php', 'modules/digitalisimo-theme-elements/widgets/class-yoast-breadcrumbs.php', 'modules/digitalisimo-theme-elements/assets/css/site-logo.css', 'modules/digitalisimo-theme-elements/assets/css/site-title.css', 'modules/digitalisimo-theme-elements/assets/css/page-title.css', 'modules/digitalisimo-theme-elements/assets/css/post-title.css', 'modules/digitalisimo-theme-elements/assets/css/archive-title.css', 'modules/digitalisimo-theme-elements/assets/css/post-excerpt.css', 'modules/digitalisimo-theme-elements/assets/css/featured-image.css', 'modules/digitalisimo-theme-elements/assets/css/post-info.css', 'modules/digitalisimo-theme-elements/assets/css/post-navigation.css', 'modules/digitalisimo-theme-elements/assets/css/author-box.css', 'modules/digitalisimo-theme-elements/assets/css/search-form.css', 'modules/digitalisimo-theme-elements/assets/css/sitemap.css', 'modules/digitalisimo-theme-elements/assets/css/yoast-breadcrumbs.css', 'modules/digitalisimo-theme-elements/assets/js/search-form.js', 'modules/digitalisimo-convert/maps/_theme-heading.php', 'modules/digitalisimo-convert/maps/_theme-image.php', 'modules/digitalisimo-convert/maps/theme-site-logo.php', 'modules/digitalisimo-convert/maps/theme-site-title.php', 'modules/digitalisimo-convert/maps/theme-page-title.php', 'modules/digitalisimo-convert/maps/theme-post-title.php', 'modules/digitalisimo-convert/maps/theme-archive-title.php', 'modules/digitalisimo-convert/maps/theme-post-excerpt.php', 'modules/digitalisimo-convert/maps/theme-post-content.php', 'modules/digitalisimo-convert/maps/theme-post-featured-image.php', 'modules/digitalisimo-convert/maps/post-info.php', 'modules/digitalisimo-convert/maps/post-navigation.php', 'modules/digitalisimo-convert/maps/author-box.php', 'modules/digitalisimo-convert/maps/post-comments.php', 'modules/digitalisimo-convert/maps/search-form.php', 'modules/digitalisimo-convert/maps/sitemap.php', 'modules/digitalisimo-convert/maps/breadcrumbs.php', 'modules/digitalisimo-navigation/class-module.php', 'modules/digitalisimo-navigation/class-search-rest.php', 'modules/digitalisimo-navigation/widgets/class-mega-menu.php', 'modules/digitalisimo-navigation/widgets/class-nav-menu.php', 'modules/digitalisimo-navigation/widgets/class-nested-off-canvas.php', 'modules/digitalisimo-navigation/widgets/class-search.php', 'modules/digitalisimo-navigation/assets/css/mega-menu-dropdown.css', 'modules/digitalisimo-navigation/assets/css/mega-menu-items.css', 'modules/digitalisimo-navigation/assets/css/mega-menu.css', 'modules/digitalisimo-navigation/assets/css/nav-menu-dropdown.css', 'modules/digitalisimo-navigation/assets/css/nav-menu-pointer-background.css', 'modules/digitalisimo-navigation/assets/css/nav-menu-pointer-framed.css', 'modules/digitalisimo-navigation/assets/css/nav-menu-pointer-line.css', 'modules/digitalisimo-navigation/assets/css/nav-menu-pointer-text.css', 'modules/digitalisimo-navigation/assets/css/nav-menu.css', 'modules/digitalisimo-navigation/assets/css/nested-off-canvas.css', 'modules/digitalisimo-navigation/assets/css/search.css', 'modules/digitalisimo-navigation/assets/js/mega-menu-editor.js', 'modules/digitalisimo-navigation/assets/js/mega-menu-scroll.js', 'modules/digitalisimo-navigation/assets/js/mega-menu.js', 'modules/digitalisimo-navigation/assets/js/nav-menu.js', 'modules/digitalisimo-navigation/assets/js/nested-off-canvas-editor.js', 'modules/digitalisimo-navigation/assets/js/nested-off-canvas.js', 'modules/digitalisimo-navigation/assets/js/search.js', 'modules/digitalisimo-convert/maps/nav-menu.php', 'modules/digitalisimo-convert/maps/mega-menu.php', 'modules/digitalisimo-convert/maps/off-canvas.php', 'modules/digitalisimo-convert/maps/search.php', 'modules/digitalisimo-services/class-module.php', 'modules/digitalisimo-services/class-facebook.php', 'modules/digitalisimo-services/class-payment-button.php', 'modules/digitalisimo-services/widgets/class-facebook-button.php', 'modules/digitalisimo-services/widgets/class-facebook-comments.php', 'modules/digitalisimo-services/widgets/class-facebook-embed.php', 'modules/digitalisimo-services/widgets/class-facebook-page.php', 'modules/digitalisimo-services/widgets/class-paypal-button.php', 'modules/digitalisimo-services/widgets/class-stripe-button.php', 'modules/digitalisimo-services/widgets/class-template.php', 'modules/digitalisimo-services/assets/css/facebook.css', 'modules/digitalisimo-services/assets/js/facebook.js', 'modules/digitalisimo-services/assets/css/payment-button.css', 'modules/digitalisimo-services/assets/js/payment-button.js', 'modules/digitalisimo-convert/class-globals.php', 'modules/digitalisimo-convert/maps/facebook-button.php', 'modules/digitalisimo-convert/maps/facebook-comments.php', 'modules/digitalisimo-convert/maps/facebook-embed.php', 'modules/digitalisimo-convert/maps/facebook-page.php', 'modules/digitalisimo-convert/maps/paypal-button.php', 'modules/digitalisimo-convert/maps/stripe-button.php', 'modules/digitalisimo-convert/maps/template.php', 'modules/digitalisimo-floating/class-module.php', 'modules/digitalisimo-floating/class-variants.php', 'modules/digitalisimo-floating/class-probe.php', 'modules/digitalisimo-floating/class-presentations.php', 'modules/digitalisimo-floating/class-contact-probe.php', 'modules/digitalisimo-floating/class-contact-render.php', 'modules/digitalisimo-floating/class-bar-probe.php', 'modules/digitalisimo-floating/class-bar-render.php', 'modules/digitalisimo-floating/class-bio-probe.php', 'modules/digitalisimo-floating/class-bio-render.php', 'modules/digitalisimo-floating/widgets/class-contact-buttons.php', 'modules/digitalisimo-floating/widgets/class-floating-bar.php', 'modules/digitalisimo-floating/widgets/class-link-in-bio.php', 'modules/digitalisimo-floating/assets/css/contact-buttons-1.css', 'modules/digitalisimo-floating/assets/css/contact-buttons-3.css', 'modules/digitalisimo-floating/assets/css/contact-buttons-4.css', 'modules/digitalisimo-floating/assets/css/contact-buttons-5.css', 'modules/digitalisimo-floating/assets/css/contact-buttons-6.css', 'modules/digitalisimo-floating/assets/css/contact-buttons-7.css', 'modules/digitalisimo-floating/assets/css/contact-buttons-8.css', 'modules/digitalisimo-floating/assets/css/contact-buttons-9.css', 'modules/digitalisimo-floating/assets/css/contact-buttons-10.css', 'modules/digitalisimo-floating/assets/css/contact-buttons.css', 'modules/digitalisimo-floating/assets/css/floating-bar-2.css', 'modules/digitalisimo-floating/assets/css/floating-bar-3.css', 'modules/digitalisimo-floating/assets/css/floating-bar.css', 'modules/digitalisimo-floating/assets/css/link-in-bio-2.css', 'modules/digitalisimo-floating/assets/css/link-in-bio-3.css', 'modules/digitalisimo-floating/assets/css/link-in-bio-4.css', 'modules/digitalisimo-floating/assets/css/link-in-bio-5.css', 'modules/digitalisimo-floating/assets/css/link-in-bio-6.css', 'modules/digitalisimo-floating/assets/css/link-in-bio-7.css', 'modules/digitalisimo-floating/assets/css/link-in-bio.css', 'modules/digitalisimo-floating/assets/js/contact-buttons.js', 'modules/digitalisimo-floating/assets/js/floating-bar.js', 'modules/digitalisimo-floating/assets/js/floating-track.js', 'modules/digitalisimo-convert/maps/contact-buttons-var-1.php', 'modules/digitalisimo-convert/maps/contact-buttons-var-3.php', 'modules/digitalisimo-convert/maps/contact-buttons-var-4.php', 'modules/digitalisimo-convert/maps/contact-buttons-var-5.php', 'modules/digitalisimo-convert/maps/contact-buttons-var-6.php', 'modules/digitalisimo-convert/maps/contact-buttons-var-7.php', 'modules/digitalisimo-convert/maps/contact-buttons-var-8.php', 'modules/digitalisimo-convert/maps/contact-buttons-var-9.php', 'modules/digitalisimo-convert/maps/contact-buttons-var-10.php', 'modules/digitalisimo-convert/maps/floating-bars-var-2.php', 'modules/digitalisimo-convert/maps/floating-bars-var-3.php', 'modules/digitalisimo-convert/maps/link-in-bio-var-2.php', 'modules/digitalisimo-convert/maps/link-in-bio-var-3.php', 'modules/digitalisimo-convert/maps/link-in-bio-var-4.php', 'modules/digitalisimo-convert/maps/link-in-bio-var-5.php', 'modules/digitalisimo-convert/maps/link-in-bio-var-6.php', 'modules/digitalisimo-convert/maps/link-in-bio-var-7.php', 'modules/digitalisimo-forms/class-module.php', 'modules/digitalisimo-forms/class-action-host.php', 'modules/digitalisimo-forms/widgets/class-form.php', 'modules/digitalisimo-forms/widgets/class-login.php', 'modules/digitalisimo-forms/assets/css/form.css', 'modules/digitalisimo-forms/assets/css/login.css', 'modules/digitalisimo-forms/assets/js/form.js', 'modules/digitalisimo-forms/assets/js/form-editor.js', 'modules/digitalisimo-convert/maps/form.php', 'modules/digitalisimo-convert/maps/login.php', 'modules/digitalisimo-mcp/class-module.php', 'modules/digitalisimo-mcp/class-css-sync.php', 'modules/digitalisimo-mcp/class-preview-link.php', 'modules/digitalisimo-mcp/class-snapshot-post-css.php', 'modules/digitalisimo-mcp/class-font-stack.php', 'modules/digitalisimo-mcp/class-font-family-transformer.php', 'modules/digitalisimo-mcp/class-settings-merge.php', 'modules/digitalisimo-mcp/class-pending-read.php', 'modules/digitalisimo-mcp/assets/js/private-key.js']) if (!listing.includes(`${elementsModule.dir}/${required}`)) throw new Error(`Falta ${required} en DIGITALÍSIMO Elements`);
  // DIGITALISIMO_CHANGES.md dice «elementor»: en la versión B no se publica (queda en marca/originales.php).
  if (!versionB && !listing.includes(`${elementsModule.dir}/DIGITALISIMO_CHANGES.md.php`)) throw new Error('Falta DIGITALISIMO_CHANGES.md.php en DIGITALÍSIMO Elements');
  // Fase 2 del front (F-front): puerta de PRO, ajustes con paridad sitio/red, valores por defecto del núcleo y librerías locales.
  // C7: widgets de WooCommerce propios (ficha y tienda) y sus mapas.
  for (const required of ['modules/digitalisimo-woo/single/assets/add-to-cart.css', 'modules/digitalisimo-woo/single/assets/product-add-to-cart.css', 'modules/digitalisimo-woo/single/assets/product-add-to-cart.js', 'modules/digitalisimo-woo/single/assets/product-additional-information.css', 'modules/digitalisimo-woo/single/assets/product-data-tabs.css', 'modules/digitalisimo-woo/single/assets/product-images.css', 'modules/digitalisimo-woo/single/assets/product-meta.css', 'modules/digitalisimo-woo/single/assets/product-price.css', 'modules/digitalisimo-woo/single/assets/product-rating.css', 'modules/digitalisimo-woo/single/assets/product-short-description.css', 'modules/digitalisimo-woo/single/assets/product-title.css', 'modules/digitalisimo-woo/single/class-add-to-cart.php', 'modules/digitalisimo-woo/single/class-base.php', 'modules/digitalisimo-woo/single/class-module.php', 'modules/digitalisimo-woo/single/class-product-add-to-cart.php', 'modules/digitalisimo-woo/single/class-product-additional-information.php', 'modules/digitalisimo-woo/single/class-product-content.php', 'modules/digitalisimo-woo/single/class-product-data-tabs.php', 'modules/digitalisimo-woo/single/class-product-images.php', 'modules/digitalisimo-woo/single/class-product-lookup.php', 'modules/digitalisimo-woo/single/class-product-meta.php', 'modules/digitalisimo-woo/single/class-product-price.php', 'modules/digitalisimo-woo/single/class-product-rating.php', 'modules/digitalisimo-woo/single/class-product-related.php', 'modules/digitalisimo-woo/single/class-product-short-description.php', 'modules/digitalisimo-woo/single/class-product-stock.php', 'modules/digitalisimo-woo/single/class-product-title.php', 'modules/digitalisimo-woo/single/class-product-trait.php', 'modules/digitalisimo-woo/single/class-product-upsell.php', 'modules/digitalisimo-woo/single/class-single-elements.php', 'modules/digitalisimo-woo/store/assets/archive-description.css', 'modules/digitalisimo-woo/store/assets/archive-products.css', 'modules/digitalisimo-woo/store/assets/breadcrumb.css', 'modules/digitalisimo-woo/store/assets/cart-2.css', 'modules/digitalisimo-woo/store/assets/cart-3.css', 'modules/digitalisimo-woo/store/assets/cart.css', 'modules/digitalisimo-woo/store/assets/cart.js', 'modules/digitalisimo-woo/store/assets/categories.css', 'modules/digitalisimo-woo/store/assets/category-image.css', 'modules/digitalisimo-woo/store/assets/checkout-2.css', 'modules/digitalisimo-woo/store/assets/checkout.css', 'modules/digitalisimo-woo/store/assets/checkout.js', 'modules/digitalisimo-woo/store/assets/menu-cart-2.css', 'modules/digitalisimo-woo/store/assets/menu-cart.css', 'modules/digitalisimo-woo/store/assets/menu-cart.js', 'modules/digitalisimo-woo/store/assets/my-account-2.css', 'modules/digitalisimo-woo/store/assets/my-account-3.css', 'modules/digitalisimo-woo/store/assets/my-account.css', 'modules/digitalisimo-woo/store/assets/my-account.js', 'modules/digitalisimo-woo/store/assets/notices.css', 'modules/digitalisimo-woo/store/assets/notices.js', 'modules/digitalisimo-woo/store/assets/pages.css', 'modules/digitalisimo-woo/store/assets/products.css', 'modules/digitalisimo-woo/store/assets/purchase-summary-2.css', 'modules/digitalisimo-woo/store/assets/purchase-summary.css', 'modules/digitalisimo-woo/store/assets/purchase-summary.js', 'modules/digitalisimo-woo/store/assets/shop-pages-editor.js', 'modules/digitalisimo-woo/store/breakpoints/archive-products.css', 'modules/digitalisimo-woo/store/breakpoints/cart-2.css', 'modules/digitalisimo-woo/store/breakpoints/cart.css', 'modules/digitalisimo-woo/store/breakpoints/checkout-2.css', 'modules/digitalisimo-woo/store/breakpoints/checkout.css', 'modules/digitalisimo-woo/store/breakpoints/menu-cart-2.css', 'modules/digitalisimo-woo/store/breakpoints/my-account.css', 'modules/digitalisimo-woo/store/breakpoints/purchase-summary-2.css', 'modules/digitalisimo-woo/store/breakpoints/purchase-summary.css', 'modules/digitalisimo-woo/store/class-archive-description.php', 'modules/digitalisimo-woo/store/class-archive-products-classic.php', 'modules/digitalisimo-woo/store/class-archive-products.php', 'modules/digitalisimo-woo/store/class-base-products-renderer.php', 'modules/digitalisimo-woo/store/class-base.php', 'modules/digitalisimo-woo/store/class-breadcrumb.php', 'modules/digitalisimo-woo/store/class-cart-ajax.php', 'modules/digitalisimo-woo/store/class-cart.php', 'modules/digitalisimo-woo/store/class-categories.php', 'modules/digitalisimo-woo/store/class-category-image.php', 'modules/digitalisimo-woo/store/class-checkout.php', 'modules/digitalisimo-woo/store/class-current-query-renderer.php', 'modules/digitalisimo-woo/store/class-menu-cart-markup.php', 'modules/digitalisimo-woo/store/class-menu-cart.php', 'modules/digitalisimo-woo/store/class-my-account.php', 'modules/digitalisimo-woo/store/class-notices.php', 'modules/digitalisimo-woo/store/class-on-import-trait.php', 'modules/digitalisimo-woo/store/class-pages.php', 'modules/digitalisimo-woo/store/class-products-base.php', 'modules/digitalisimo-woo/store/class-products-classic.php', 'modules/digitalisimo-woo/store/class-products-fragments.php', 'modules/digitalisimo-woo/store/class-products-renderer.php', 'modules/digitalisimo-woo/store/class-products-trait.php', 'modules/digitalisimo-woo/store/class-products.php', 'modules/digitalisimo-woo/store/class-purchase-summary.php', 'modules/digitalisimo-woo/store/class-shop-pages.php', 'modules/digitalisimo-woo/store/class-skin-classic.php', 'modules/digitalisimo-convert/maps/_woo-add-to-cart.php', 'modules/digitalisimo-convert/maps/_woo-products-base.php', 'modules/digitalisimo-convert/maps/_woo-products-classes.php', 'modules/digitalisimo-convert/maps/wc-add-to-cart.php', 'modules/digitalisimo-convert/maps/wc-archive-products.php', 'modules/digitalisimo-convert/maps/wc-categories.php', 'modules/digitalisimo-convert/maps/wc-elements.php', 'modules/digitalisimo-convert/maps/wc-products.php', 'modules/digitalisimo-convert/maps/wc-single-elements.php', 'modules/digitalisimo-convert/maps/woocommerce-archive-description.php', 'modules/digitalisimo-convert/maps/woocommerce-archive-products.php', 'modules/digitalisimo-convert/maps/woocommerce-breadcrumb.php', 'modules/digitalisimo-convert/maps/woocommerce-cart.php', 'modules/digitalisimo-convert/maps/woocommerce-category-image.php', 'modules/digitalisimo-convert/maps/woocommerce-checkout-page.php', 'modules/digitalisimo-convert/maps/woocommerce-menu-cart.php', 'modules/digitalisimo-convert/maps/woocommerce-my-account.php', 'modules/digitalisimo-convert/maps/woocommerce-notices.php', 'modules/digitalisimo-convert/maps/woocommerce-product-add-to-cart.php', 'modules/digitalisimo-convert/maps/woocommerce-product-additional-information.php', 'modules/digitalisimo-convert/maps/woocommerce-product-content.php', 'modules/digitalisimo-convert/maps/woocommerce-product-data-tabs.php', 'modules/digitalisimo-convert/maps/woocommerce-product-images.php', 'modules/digitalisimo-convert/maps/woocommerce-product-meta.php', 'modules/digitalisimo-convert/maps/woocommerce-product-price.php', 'modules/digitalisimo-convert/maps/woocommerce-product-rating.php', 'modules/digitalisimo-convert/maps/woocommerce-product-related.php', 'modules/digitalisimo-convert/maps/woocommerce-product-short-description.php', 'modules/digitalisimo-convert/maps/woocommerce-product-stock.php', 'modules/digitalisimo-convert/maps/woocommerce-product-title.php', 'modules/digitalisimo-convert/maps/woocommerce-product-upsell.php', 'modules/digitalisimo-convert/maps/woocommerce-products.php', 'modules/digitalisimo-convert/maps/woocommerce-purchase-summary.php']) if (!listing.includes(`${elementsModule.dir}/${required}`)) throw new Error(`Falta ${required} en DIGITALÍSIMO Elements`);
  for (const required of ['modules/digitalisimo-front/class-module.php', 'modules/digitalisimo-front/class-settings.php', 'modules/digitalisimo-front/class-settings-page.php', 'modules/digitalisimo-front/class-transition.php', 'modules/digitalisimo-front/class-pro-gate.php', 'modules/digitalisimo-front/class-core-defaults.php', 'modules/digitalisimo-front/class-icon-scan.php', 'modules/digitalisimo-front/class-lazy-libs.php', 'modules/digitalisimo-front/assets/popup-counter.js', 'modules/digitalisimo-front/assets/lazy-libs.js', 'assets/lib/prism/MANIFEST.json', 'assets/lib/prism/LICENSE', 'assets/lib/prism/clipboard/clipboard.min.js']) if (!listing.includes(`${elementsModule.dir}/${required}`)) throw new Error(`Falta ${required} en DIGITALÍSIMO Elements`);
  // Capacidades de Divi y Betheme (F7a): arranque del módulo de diseño, cerrojo compartido (lo requiere también la
  // conversión de la cabecera y el pie de Hello), biblioteca de formas y teselas, condiciones nuevas, centinela y visitas.
  for (const required of ['modules/digitalisimo-design/class-module.php', 'modules/digitalisimo-design/class-lock.php', 'modules/digitalisimo-design/backgrounds/library.php', 'modules/digitalisimo-design/backgrounds/MANIFEST.json', 'modules/digitalisimo-conditions/class-conditions-more.php', 'modules/digitalisimo-conditions/class-conditions-guard.php', 'modules/digitalisimo-conditions/class-page-visits.php']) if (!listing.includes(`${elementsModule.dir}/${required}`)) throw new Error(`Falta ${required} en DIGITALÍSIMO Elements`);
  for (const required of ['modules/digitalisimo-widgets/class-advanced-heading.php', 'assets/css/advanced-heading.css']) if (!listing.includes(`${elementsModule.dir}/${required}`)) throw new Error(`Falta ${required} en DIGITALÍSIMO Elements`);
  for (const required of ['modules/digitalisimo-widgets/class-brand-grid.php']) if (!listing.includes(`${elementsModule.dir}/${required}`)) throw new Error(`Falta ${required} en DIGITALÍSIMO Elements`);
  for (const required of ['modules/digitalisimo-widgets/class-logo-grid.php']) if (!listing.includes(`${elementsModule.dir}/${required}`)) throw new Error(`Falta ${required} en DIGITALÍSIMO Elements`);
  for (const required of ['modules/digitalisimo-widgets/class-scroll-button.php', 'assets/css/scroll-button.css', 'assets/js/scroll-button.js']) if (!listing.includes(`${elementsModule.dir}/${required}`)) throw new Error(`Falta ${required} en DIGITALÍSIMO Elements`);
  for (const required of ['modules/digitalisimo-widgets/class-accordion.php', 'assets/css/accordion.css']) if (!listing.includes(`${elementsModule.dir}/${required}`)) throw new Error(`Falta ${required} en DIGITALÍSIMO Elements`);
  for (const required of ['modules/digitalisimo-widgets/class-advanced-button.php', 'assets/css/advanced-button.css']) if (!listing.includes(`${elementsModule.dir}/${required}`)) throw new Error(`Falta ${required} en DIGITALÍSIMO Elements`);
  if (listing.split('\n').some((entry) => /(^|\/)(bdthemes-element-pack|element-pack-pro)(\/|$)|bdthemes/i.test(entry))) throw new Error('REFERENCE LEAK CHECK: el ZIP de Elements contiene la copia de Element Pack.');
  if (!source.includes('\\Digitalisimo\\Elements\\Elementor_Slider::init()') || !readFileSync(join(elementsModule.dir, 'modules/digitalisimo-slider/class-widget.php'), 'utf8').includes("return 'digitalisimo-slider-optimizado'")) throw new Error('Elements debe registrar el slider con el identificador que usan las páginas existentes.');
  if (listing.includes('.DS_Store')) throw new Error('El paquete Elements contiene archivos de sistema.');
  for (const quoteSheet of ['widget-blockquote.min.css', 'widget-blockquote-rtl.min.css', 'widget-blockquote-rtl-rtl.min.css']) {
    const css = readFileSync(join(elementsModule.dir, 'assets/css', quoteSheet), 'utf8');
    if (css.includes('вЂњ') || !css.includes('content:\"\\201C\"')) throw new Error(`La comilla del blockquote no es segura en ${quoteSheet}.`);
  }
  if (!readFileSync(join(elementsModule.dir, 'modules/blockquote/module.php'), 'utf8').includes('DIGITALISIMO_ELEMENTS_VERSION')) throw new Error('El CSS del blockquote debe cambiar de versión con DIGITALÍSIMO Elements.');
  if (!readFileSync(join(elementsModule.dir, 'license.txt'), 'utf8').includes('PRO Elements team') || !readFileSync(join(elementsModule.dir, 'plugin.php'), 'utf8').includes('DIGITALÍSIMO: este derivado se actualiza únicamente desde su propio asset.')) throw new Error('Se perdieron créditos o sigue activo el actualizador original de Elements.');
}
{
  // DIGITALÍSIMO Migración contiene toda la compatibilidad heredada; el núcleo no la necesita.
  const main = join(migrationModule.dir, migrationModule.file);
  const zip = join(packageDir, migrationModule.zip);
  if (!existsSync(main) || !existsSync(zip)) throw new Error(`Falta ${main} o ${zip}`);
  const source = readFileSync(main, 'utf8');
  if (!source.includes(`Version: ${migrationModule.version}`) || !source.includes('Update URI: https://github.com/danbutanda/digitalisimo-plugin/digitalisimo-migration') || source.includes('Requires Plugins')) throw new Error('Cabecera incorrecta en DIGITALÍSIMO Migración: se activa sola, sin exigir DIGITALÍSIMO Elements (Migrar lo instala)');
  const listing = execFileSync('unzip', ['-Z1', zip], { encoding: 'utf8' });
  for (const required of ['digitalisimo-migration.php', 'includes/class-updater.php', 'includes/class-plugin.php', 'includes/class-full.php', 'includes/class-replacements.php', 'includes/class-packages.php', 'includes/class-front.php', 'includes/class-screen.php', 'includes/class-cli.php', 'legacy/class-native.php', 'legacy/class-migration.php', 'legacy/class-adapters.php', 'legacy/class-masks.php', 'legacy/class-runner.php', 'legacy/class-retire.php', 'legacy/class-dropped.php', 'legacy/class-aliases.php', 'assets/js/migrate.js', 'legacy/unsupported.php', 'legacy/maps/bdt-accordion.php', 'legacy/conditions/class-legacy-rules.php', 'legacy/class-context.php', 'legacy/class-report.php', 'legacy/report/codes-core.php', 'legacy/platform/class-registry.php', 'legacy/platform/class-documents.php', 'legacy/platform/class-theme-builder.php', 'legacy/platform/class-publisher.php', 'legacy/effects/class-dispatcher.php', 'legacy/effects/class-css-value.php', 'legacy/prime-slider/class-converter.php', 'legacy/prime-slider/class-dynamic.php', 'legacy/moved-to-addon.php', 'legacy/class-markers.php', 'legacy/report/codes-markers.php']) if (!listing.includes(`${migrationModule.dir}/${required}`)) throw new Error(`Falta ${required} en DIGITALÍSIMO Migración`);
  if (listing.split('\n').some((entry) => /(^|\/)bdthemes-element-pack(\/|$)/i.test(entry)) || listing.includes('.DS_Store')) throw new Error('DIGITALÍSIMO Migración no debe contener la copia de referencia ni archivos de sistema.');
}
{
  // DIGITALÍSIMO Tienda: la GPL v3 completa, los avisos de los orígenes (NOTICES.md), la lista de cambios y su
  // actualizador propio; requiere WooCommerce y su cabecera no lleva la marca, los enlaces ni el actualizador de terceros.
  const main = join(storeModule.dir, storeModule.file);
  const zip = join(packageDir, storeModule.zip);
  if (!existsSync(main) || !existsSync(zip)) throw new Error(`Falta ${main} o ${zip}`);
  const source = readFileSync(main, 'utf8');
  const field = (name) => source.match(new RegExp(`^ \\* ${name}: (.*?)\\s*$`, 'm'))?.[1];
  const expected = { 'Plugin Name': 'DIGITALÍSIMO Tienda', Version: storeModule.version, 'Update URI': 'https://github.com/danbutanda/digitalisimo-plugin/digitalisimo-store', 'Requires at least': '6.0', 'Requires PHP': '8.0', 'WC requires at least': '11.1', 'Text Domain': 'digitalisimo-store', License: 'GPL-3.0' };
  for (const [name, value] of Object.entries(expected)) if (field(name) !== value) throw new Error(`Cabecera «${name}» de DIGITALÍSIMO Tienda: se esperaba ${value} y hay ${field(name) ?? 'nada'}`);
  // Sin «Requires Plugins»: con WooCommerce como requisito, WordPress no deja desactivar WooCommerce mientras Tienda esté
  // activa. Tienda se queda quieta sola sin WooCommerce.
  if (/^ \* Requires Plugins:/m.test(source)) throw new Error('DIGITALÍSIMO Tienda no declara «Requires Plugins»: se queda quieta sola sin WooCommerce.');
  if (!new RegExp(`define\\( 'DIGITALISIMO_STORE_VERSION', '${storeModule.version.replace(/\./g, '\\.')}' \\);`).test(source)) throw new Error('DIGITALISIMO_STORE_VERSION debe coincidir con la versión de la cabecera.');
  if (/^ \* (Woo|Author URI|Plugin URI):/m.test(source) || /woocommerce\.com|woo\.com/.test(source.slice(0, source.indexOf('*/')))) throw new Error('La cabecera de DIGITALÍSIMO Tienda no lleva la cabecera «Woo:» ni enlaces de terceros.');
  if (readFileSync(join(storeModule.dir, 'COPYING'), 'utf8') !== readFileSync(join(elementsModule.dir, 'COPYING'), 'utf8')) throw new Error('COPYING de DIGITALÍSIMO Tienda debe ser el texto completo de la GPL v3.');
  const listing = execFileSync('unzip', ['-Z1', zip], { encoding: 'utf8' });
  for (const required of ['digitalisimo-store.php', 'COPYING', 'license.txt.php', 'NOTICES.md.php', 'DIGITALISIMO_CHANGES.md.php', 'includes/class-digitalisimo-updater.php', 'includes/class-digitalisimo-notices.php', 'includes/class-digitalisimo-same-site.php', 'includes/class-modules.php', 'includes/class-originals.php', 'includes/class-conditions.php', 'assets/js/update-in-place.js', 'digitalisimo-ui/digitalisimo-ui.php', 'modules/rules/module.php']) if (!listing.includes(`${storeModule.dir}/${required}`)) throw new Error(`Falta ${required} en DIGITALÍSIMO Tienda`);
  // El CFDI no va en los plugins (decisión del dueño del 2026-11-30: lo hará en una app aparte).
  if (/\/(invoice|cfdi)(\/|-|\.)/i.test(listing)) throw new Error('DIGITALÍSIMO Tienda no lleva nada de CFDI.');
  if (listing.includes('.DS_Store') || /(^|\/)(vendor\/automattic|vendor\/woocommerce|woocommerce-[a-z-]+\.php)$/m.test(listing)) throw new Error('DIGITALÍSIMO Tienda no debe llevar archivos de sistema, archivos principales de los originales ni su vendor.');
  walk(storeModule.dir);
}
{
  // DIGITALÍSIMO Seguridad: código propio con buenos valores de fábrica (docs/SEGURIDAD.md). La GPL v3 completa, sus
  // avisos (NOTICES.md), la lista de cambios y el actualizador compartido; sin requisitos (ni WooCommerce ni red), y su
  // cabecera no lleva «Network:», «Requires Plugins» ni enlaces de los plugins de seguridad de mercado.
  const main = join(securityModule.dir, securityModule.file);
  const zip = join(packageDir, securityModule.zip);
  if (!existsSync(main) || !existsSync(zip)) throw new Error(`Falta ${main} o ${zip}`);
  const source = readFileSync(main, 'utf8');
  const field = (name) => source.match(new RegExp(`^ \\* ${name}: (.*?)\\s*$`, 'm'))?.[1];
  const expected = { 'Plugin Name': 'DIGITALÍSIMO Seguridad', Version: securityModule.version, 'Update URI': 'https://github.com/danbutanda/digitalisimo-plugin/digitalisimo-security', 'Requires at least': '6.0', 'Requires PHP': '8.0', Author: 'DIGITALÍSIMO', 'Text Domain': 'digitalisimo-security', License: 'GPL-3.0' };
  for (const [name, value] of Object.entries(expected)) if (field(name) !== value) throw new Error(`Cabecera «${name}» de DIGITALÍSIMO Seguridad: se esperaba ${value} y hay ${field(name) ?? 'nada'}`);
  if (/^ \* (Network|Requires Plugins|WC requires at least|Woo):/m.test(source)) throw new Error('DIGITALÍSIMO Seguridad no declara «Network:», «Requires Plugins» ni cabeceras de WooCommerce: se activa en cada sitio y no requiere otro plugin.');
  const securityHosts = JSON.parse(readFileSync('tests/playground/brand-audit/vendors.json', 'utf8')).securityHosts || [];
  const headerBlock = source.slice(0, source.indexOf('*/'));
  if (securityHosts.some((host) => headerBlock.includes(host))) throw new Error('La cabecera de DIGITALÍSIMO Seguridad no lleva enlaces de terceros.');
  if (!new RegExp(`define\\( 'DIGITALISIMO_SECURITY_VERSION', '${securityModule.version.replace(/\./g, '\\.')}' \\);`).test(source)) throw new Error('DIGITALISIMO_SECURITY_VERSION debe coincidir con la versión de la cabecera.');
  if (!source.includes("Digitalisimo_Updater::register( DIGITALISIMO_SECURITY_FILE, DIGITALISIMO_SECURITY_VERSION, 'digitalisimo-security' )")) throw new Error('DIGITALÍSIMO Seguridad debe registrar el actualizador compartido con su slug.');
  if (readFileSync(join(securityModule.dir, 'COPYING'), 'utf8') !== readFileSync(join(elementsModule.dir, 'COPYING'), 'utf8')) throw new Error('COPYING de DIGITALÍSIMO Seguridad debe ser el texto completo de la GPL v3.');
  const listing = execFileSync('unzip', ['-Z1', zip], { encoding: 'utf8' });
  for (const required of ['digitalisimo-security.php', 'COPYING', 'license.txt', 'NOTICES.md', 'DIGITALISIMO_CHANGES.md', 'assets/js/update-in-place.js', 'digitalisimo-ui/digitalisimo-ui.php', 'digitalisimo-ui/digitalisimo-ui.css', 'includes/class-digitalisimo-updater.php', 'includes/class-digitalisimo-notices.php', 'includes/class-digitalisimo-same-site.php', 'includes/class-digitalisimo-update-source.php', 'includes/class-plugin.php', 'includes/class-modules.php', 'includes/class-admin.php', 'modules/comments/module.php', 'uninstall.php']) if (!listing.includes(`${securityModule.dir}/${required}`)) throw new Error(`Falta ${required} en DIGITALÍSIMO Seguridad`);
  if (listing.includes('.DS_Store')) throw new Error('DIGITALÍSIMO Seguridad no debe llevar archivos de sistema.');
  walk(securityModule.dir);
}
{
  // Tema DIGITALÍSIMO: clásico y sin padre, con su actualizador propio. No lleva el controlador de actualizaciones de los
  // plugins ni el diseño compartido (no tiene pantallas ni JavaScript), así que queda fuera de los dos bucles siguientes.
  const main = join(themeModule.dir, themeModule.file);
  const zip = join(packageDir, themeModule.zip);
  if (!existsSync(main) || !existsSync(zip)) throw new Error(`Falta ${main} o ${zip}`);
  const header = readFileSync(main, 'utf8');
  const field = (name) => header.match(new RegExp(`^[ \\t]*\\*?[ \\t]*${name}:[ \\t]*(.*?)[ \\t]*$`, 'm'))?.[1];
  const expected = { Version: themeModule.version, 'Update URI': 'https://github.com/danbutanda/digitalisimo-plugin/digitalisimo-theme', License: 'GPL-3.0-or-later', 'Text Domain': 'digitalisimo-theme' };
  for (const [name, value] of Object.entries(expected)) if (field(name) !== value) throw new Error(`Cabecera «${name}» del tema: se esperaba ${value} y hay ${field(name) ?? 'nada'}`);
  if (/^\s*\*?\s*Template:/m.test(header)) throw new Error('El tema DIGITALÍSIMO no puede declarar «Template:»: nunca es hijo de otro tema.');
  const constant = readFileSync(join(themeModule.dir, 'functions.php'), 'utf8').match(/define\(\s*'DIGITALISIMO_THEME_VERSION'\s*,\s*'([^']*)'\s*\)/)?.[1];
  if (constant !== themeModule.version) throw new Error(`DIGITALISIMO_THEME_VERSION (${constant ?? 'sin definir'}) debe coincidir con la versión de style.css (${themeModule.version}).`);
  // Los archivos obligatorios son los de la guarda de scripts/build-packages.sh: una sola lista.
  const guard = readFileSync('scripts/build-packages.sh', 'utf8').match(/check_theme_package\(\) \{[\s\S]*?for required in ([^;]+); do/)?.[1]?.trim().split(/\s+/);
  if (!guard || guard.length < 10) throw new Error('No se encontró la lista de archivos obligatorios de la guarda del tema en scripts/build-packages.sh.');
  const listing = execFileSync('unzip', ['-Z1', zip], { encoding: 'utf8' }).split('\n');
  for (const required of guard) if (!listing.includes(`${themeModule.dir}/${required}`)) throw new Error(`Falta ${required} en el paquete del tema`);
  const extra = listing.filter((entry) => entry.includes('.DS_Store') || entry.startsWith(`${themeModule.dir}/digitalisimo-ui/`) || entry.startsWith(`${themeModule.dir}/assets/js/`));
  if (extra.length) throw new Error(`El paquete del tema no debe llevar archivos de sistema, diseño compartido ni JavaScript: ${extra.join(', ')}`);
  try {
    execFileSync('git', ['ls-files', '--error-unmatch', `${themeModule.dir}/style.css`, `${themeModule.dir}/functions.php`], { stdio: 'ignore' });
  } catch {
    throw new Error('style.css y functions.php del tema deben estar versionados (git ls-files).');
  }
  walk(themeModule.dir);
}
// Cada módulo debe llevar el mismo controlador probado; así una Release parcial
// no puede perder la actualización en la propia pantalla Plugins.
const inlineUpdater = readFileSync('digitalisimo-elements/assets/js/update-in-place.js', 'utf8');
for (const module of [...modules, toolsModule, elementsModule, migrationModule, storeModule, securityModule]) {
  const zip = join(packageDir, module.zip);
  const asset = 'assets/js/update-in-place.js';
  const packaged = execFileSync('unzip', ['-p', zip, `${module.folder ?? module.dir}/${asset}`], { encoding: 'utf8' });
  if (packaged !== inlineUpdater || readFileSync(join(module.dir, asset), 'utf8') !== inlineUpdater) throw new Error(`Controlador de actualizaciones ausente o distinto en ${zip}`);
}
// El diseño compartido viaja idéntico en los nueve plugins (copia más nueva gana en tiempo de ejecución): un plugin
// que se instala solo conserva el estilo y una Release parcial no deja dos variantes.
for (const shared of ['digitalisimo-ui/digitalisimo-ui.php', 'digitalisimo-ui/digitalisimo-ui.css']) {
  const reference = readFileSync(`digitalisimo-elements/${shared}`, 'utf8');
  for (const module of [...modules, toolsModule, elementsModule, migrationModule, storeModule, securityModule]) {
    const packaged = execFileSync('unzip', ['-p', join(packageDir, module.zip), `${module.folder ?? module.dir}/${shared}`], { encoding: 'utf8' });
    if (packaged !== reference || readFileSync(`${module.dir}/${shared}`, 'utf8') !== reference) throw new Error(`Diseño compartido ausente o distinto (${shared}) en ${module.zip}`);
    if (!/require_once [^;]*'\/?digitalisimo-ui\/digitalisimo-ui\.php';/.test(readFileSync(join(module.dir, module.file), 'utf8'))) throw new Error(`${module.dir} debe cargar el diseño compartido.`);
  }
}
{
  // La paleta propia del constructor sustituye en tiempo de ejecución la del núcleo incluido.
  const listing = execFileSync('unzip', ['-Z1', join(packageDir, elementsModule.zip)], { encoding: 'utf8' });
  for (const required of ['assets/digitalisimo/palette.css', 'assets/digitalisimo/palette-dark.css', 'assets/digitalisimo/palette-preview.css']) if (!listing.includes(`${elementsModule.dir}/${required}`)) throw new Error(`Falta ${required} en DIGITALÍSIMO Elements`);
}
// Nadie borra el inventario global de actualizaciones de plugins ni de temas: ni los nueve plugins ni el tema (el
// núcleo incluido, que no se edita, queda fuera).
const inventoryFiles = [];
function collectPhp(dir) {
  for (const entry of readdirSync(dir)) {
    const filename = join(dir, entry);
    if (filename === join(elementsModule.dir, 'elementor')) continue;
    if (statSync(filename).isDirectory()) collectPhp(filename);
    else if (filename.endsWith('.php')) inventoryFiles.push(filename);
  }
}
for (const module of [...modules, toolsModule, elementsModule, migrationModule, storeModule, securityModule, themeModule]) collectPhp(module.dir);
for (const file of inventoryFiles) {
  if (/delete_(?:site_)?transient\s*\(\s*['"]update_(?:plugins|themes)['"]/.test(readFileSync(file, 'utf8'))) throw new Error(`${file} borra el inventario global de actualizaciones`);
}
for (const file of phpFiles) {
  const source = readFileSync(file, 'utf8');
  // Una clase con espacio de nombres sólo choca con otra del mismo espacio: se compara el nombre completo.
  const namespace = source.match(/^\s*namespace\s+([A-Za-z_][A-Za-z0-9_\\]*)\s*;/m)?.[1];
  // Sólo declaraciones al inicio de línea: un comentario («//class X», « * class X») o un texto no declara nada.
  for (const match of source.matchAll(/^[ \t]*(?:(?:abstract|final|readonly)[ \t]+)*class[ \t]+([A-Za-z_][A-Za-z0-9_]*)/gm)) {
    const name = namespace ? `${namespace}\\${match[1]}` : match[1];
    if (!declarations.has(name)) declarations.set(name, []);
    declarations.get(name).push({ file, guarded: source.includes(`class_exists( '${match[1]}' )`) || source.includes(`class_exists( '${match[1]}', false )`) || source.includes(`class_exists('${match[1]}')`) });
  }
}
for (const [name, records] of declarations) {
  if (records.length > 1 && !records.every((record) => record.guarded)) throw new Error(`Clase duplicada no protegida: ${name} en ${records.map((record) => record.file).join(', ')}`);
}

const hosting = readFileSync('digitalisimo-hosting/includes/class-hosting.php', 'utf8');
if (!hosting.includes('migrate_legacy_options') || !hosting.includes('digitalisimo_integrations_options') || !hosting.includes('hosting_product_ids') || !hosting.includes('require_domain_hosting') || !hosting.includes("add_shortcode( 'digitalisimo_domain_search'" ) || !hosting.includes("'digitalisimo/v1'")) throw new Error('Hosting debe migrar las opciones de Ecommerce y conservar sus reglas, shortcode y ruta pública.');
if (!hosting.includes("array( 'digitalisimo-hosting/v1', 'digitalisimo/v1' )") || !hosting.includes('replace_hosting') || !hosting.includes('simplify_checkout')) throw new Error('Hosting debe conservar la compatibilidad de checkout y API de Ecommerce.');
const seoSuite = readFileSync('digitalisimo-seo/includes/class-seo-suite.php', 'utf8');
// «Duplicar» en Red → Sitios abre la página «Clonar sitio»: debe registrarse bajo el menú de red del núcleo (sin ella, WordPress responde «no tienes permisos»).
if (!seoSuite.includes("add_action( 'network_admin_menu', array( __CLASS__, 'clone_menu' ), 40 )") || !seoSuite.includes("add_submenu_page( 'digitalisimo-network', 'Clonar sitio', 'Clonar sitio', 'manage_network_options', 'digitalisimo-network-seo-clone'")) throw new Error('SEO debe registrar la página Clonar sitio en el menú de red');
const seoEditorial = readFileSync('digitalisimo-seo/includes/class-seo.php', 'utf8');
const seoEditorialTools = readFileSync('digitalisimo-seo/includes/class-editorial.php', 'utf8');
const seoSnippetCss = readFileSync('digitalisimo-seo/assets/snippet-editor.css', 'utf8');
const seoSnippetModalCss = readFileSync('digitalisimo-seo/assets/snippet-modal.css', 'utf8');
const seoEditorUiCss = readFileSync('digitalisimo-seo/assets/editor-ui.css', 'utf8');
const seoSnippetJs = readFileSync('digitalisimo-seo/assets/snippet-editor.js', 'utf8');
const seoAdminUiCss = readFileSync('digitalisimo-seo/digitalisimo-ui/digitalisimo-ui.css', 'utf8');
const seoBootstrap = readFileSync('digitalisimo-seo/digitalisimo-integrations.php', 'utf8');
const seoSettings = readFileSync('digitalisimo-seo/includes/class-settings.php', 'utf8');
const seoResolver = readFileSync('digitalisimo-seo/includes/class-seo-resolver.php', 'utf8');
const seoAi = readFileSync('digitalisimo-seo/includes/class-seo-ai.php', 'utf8');
if (!seoSettings.includes("'seo_ai_google_extended_policy' => 'allow'") || !seoSettings.includes("Digitalisimo_Integrations_SEO_AI::sanitize_google_extended_policy") || !seoSuite.includes("self::nf( 'seo_ai_google_extended_policy'") || !seoSuite.includes("self::f( 'seo_ai_google_extended_policy'") || !seoSuite.includes("$current[ $key ] = Digitalisimo_Integrations_SEO_AI::sanitize_google_extended_policy")) throw new Error('Google-Extended necesita opción independiente con paridad de sitio y red.');
if (!seoSettings.includes("'seo_title_post'         => '%title% %sep% %sitename%'") || !seoSettings.includes("'seo_description_post'   => '%excerpt%'") || !seoSettings.includes("'seo_title_page'         => '%title%'") || !seoSettings.includes("'seo_description_page'   => '%excerpt%'") || !seoSettings.includes("'seo_title_archive'      => '%title%'") || !seoSettings.includes("'seo_description_archive'=> '%excerpt%'") ) throw new Error('Los valores iniciales de títulos y descripciones SEO no coinciden con la configuración predeterminada.');
const chatbotAi = readFileSync('digitalisimo-ia-tools/includes/class-digitalisimo-ai.php', 'utf8');
const chatbotImages = readFileSync('digitalisimo-ia-tools/includes/class-digitalisimo-ai-images.php', 'utf8');
const chatbotDialogueCss = readFileSync('digitalisimo-ia-tools/assets/article-dialogue.css', 'utf8');
const chatbotMcpArticles = readFileSync('digitalisimo-ia-tools/includes/class-digitalisimo-mcp-articles.php', 'utf8');
const coreFiles = modules.map((module) => readFileSync(join(module.dir, 'includes/class-digitalisimo-core.php'), 'utf8'));
const sharedModules = modules.filter((module) => module.dir !== 'digitalisimo-backups');
const updaterFiles = sharedModules.map((module) => readFileSync(join(module.dir, 'includes/class-digitalisimo-updater.php'), 'utf8'));
if (updaterFiles.some((source) => !source.includes("'update_plugins_github.com'") || !source.includes('function uri_update('))) throw new Error('Los módulos deben usar el mecanismo Update URI de WordPress.');
// SEO, Hosting e IA Tools comparten Digitalisimo_Updater (se declara una vez, la primera copia cargada): sus copias deben ser idénticas.
if (new Set(updaterFiles).size !== 1) throw new Error('SEO, Hosting e IA Tools deben llevar la misma copia de includes/class-digitalisimo-updater.php.');
if (!readFileSync('digitalisimo-backups/includes/class-digitalisimo-updater.php', 'utf8').includes("'update_plugins_github.com'") || !readFileSync('digitalisimo-tools/includes/class-updater.php', 'utf8').includes("'update_plugins_github.com'")) throw new Error('Backups y Tools deben usar Update URI de forma independiente.');
if (updaterFiles.some((source) =>
  !source.includes("current_user_can( 'manage_network_plugins' )") ||
	!source.includes("$base = admin_url( 'admin-post.php' );") ||
  !source.includes('$transient->no_update[ $file ]') ||
  source.includes("delete_site_transient( 'update_plugins' )") ||
  !source.includes('! is_object( $transient ) || ! isset( $transient->checked )')
)) throw new Error('Los módulos deben distribuir el mismo actualizador compatible con Multisite y caché de WordPress.');
// Backups: la clase principal y, desde la entrega de destinos, el trait de la pantalla de destinos y cada destino.
const backups = ['digitalisimo-backups/includes/class-backups.php', ...readdirSync('digitalisimo-backups/includes/destinations').filter((name) => name.endsWith('.php')).sort().map((name) => `digitalisimo-backups/includes/destinations/${name}`)].map((path) => readFileSync(path, 'utf8')).join('\n');
if (!backups.includes("'wp_ajax_' . self::ACTION_MANUAL_START") || !backups.includes('function manual_status()') || !backups.includes('function wordpress_config_file()') || !['digitalisimo_backups_manual_start', 'digitalisimo_backups_job_tick', 'digitalisimo_backups_job_cancel'].every((action) => readFileSync('digitalisimo-backups/assets/manual-progress.js', 'utf8').includes(action))) throw new Error('Backups debe incluir avance consultable y validar wp-config.php antes del trabajo largo.');
if (!backups.includes('create_network') || !backups.includes('create_site') || !backups.includes('create_incremental_site') || !backups.includes('network_context') || !backups.includes('servers_panel') || !backups.includes('manual_destinations') || !backups.includes('digitalisimo_backup_destination') || !backups.includes('incremental_destination') || !backups.includes('remove_history') || !backups.includes('restore_digitalisimo_zip') || !backups.includes('updraft_direct_text') || !backups.includes('download_remote') || !backups.includes('delete_remote') || !backups.includes('digitalisimo_backups_policy') || !backups.includes('create_automation') || !backups.includes('update_automation') || !backups.includes('delete_automation') || !backups.includes('automation_fields') || !backups.includes('MIGRAR-A-WORDPRESS-UNICO.txt') || !backups.includes('database.sql') || !backups.includes('manifest.json') || !backups.includes('ssh2_connect') || !backups.includes('oauth2.googleapis.com') || !backups.includes('graph.microsoft.com') || !backups.includes('resumable_upload'))
  throw new Error('Backups debe incluir archivos y base de datos, con destinos local, SFTP, Google Drive y OneDrive.');
const articleChatPublisher = readFileSync('digitalisimo-ia-tools/includes/class-digitalisimo-ai-content-publisher.php','utf8');
const articleChatEditor = readFileSync('digitalisimo-ia-tools/includes/class-digitalisimo-ai-article-chat.php','utf8');
const contentPlaybook = readFileSync('digitalisimo-ia-tools/includes/class-digitalisimo-ai-content-playbook.php','utf8');
if (!articleChatEditor.includes("add_shortcode( 'digitalisimo_article_chat'") ||
    !articleChatEditor.includes("get_post_meta( self::current_content_id(), self::META_KEY, true )"))
  throw new Error('Falta shortcode del chat conectado al metadato del artículo.');
if (!articleChatPublisher.includes("'article_chat_supported' => true") ||
    !articleChatPublisher.includes("self::sanitize_article_chat( $request->get_param( 'digitalisimo_article_chat' ) )") ||
    !articleChatPublisher.includes("update_post_meta( $post_id, 'digitalisimo_article_chat', $article_chat )"))
  throw new Error('El publisher debe validar y guardar el JSON del chat antes de confirmar el borrador.');
if (articleChatPublisher.includes('digitalisimo_chat_shortcode_missing'))
  throw new Error('El publisher no debe exigir el shortcode en el cuerpo: Elementor puede colocarlo en la plantilla.');
if (!articleChatEditor.includes('$wp_query instanceof WP_Query') || !articleChatEditor.includes('if ( is_singular() ) wp_enqueue_style'))
	throw new Error('El chat debe resolver la entrada principal y cargar estilos sin depender del orden de Elementor.');
if (!articleChatEditor.includes("isset( $_POST['digitalisimo_article_chat_speakers'], $_POST['digitalisimo_article_chat_messages'] )") ||
    !articleChatEditor.includes('if ( ! $speakers || ! $messages ) return;'))
	throw new Error('Guardar una publicación sólo puede sobrescribir el chat con personajes y mensajes válidos.');
if (!chatbotAi.includes("'writing' => 'Redacción'") || !chatbotAi.includes('Digitalisimo_AI_Content_Playbook::fields'))
	throw new Error('IA Tools debe administrar el método editorial en su propia pestaña.');
if (!contentPlaybook.includes('resources/editorial-profile.json') || !articleChatPublisher.includes('Digitalisimo_AI_Content_Playbook::generate'))
	throw new Error('El publisher debe usar el perfil editorial propio de IA Tools.');
if (!articleChatPublisher.includes('default_article_chat') || !articleChatPublisher.includes("'article_chat_saved' => true"))
	throw new Error('Todo borrador editorial debe guardar un chat de artículo.');
if (!articleChatPublisher.includes("'speaker' => 'empresario'") || !articleChatPublisher.includes('Mi pequeño radar de palabras repetidas') || !articleChatPublisher.includes("'align' => 'start'"))
	throw new Error('El chat de respaldo debe seguir el patrón narrativo de publisher.');
if (!chatbotDialogueCss.includes('start{justify-self:start;background:#fff8df') || !chatbotDialogueCss.includes('center{justify-self:center;background:#fff2f8') || !chatbotDialogueCss.includes('end{justify-self:end;background:#edf7ff'))
	throw new Error('La paleta del chat debe ser amarillo Empresario, rosa MaryIA y azul Daniel.');
const mcpWordPress = readFileSync('mcp/digitalisimo-wordpress/server.mjs', 'utf8');
const mcpClient = readFileSync('mcp/digitalisimo-wordpress/wordpress.mjs', 'utf8');
if (!mcpWordPress.includes('digitalisimo_article_chat: articleChat') || !mcpClient.includes("articles: 'digitalisimo-publisher/v1/articles'") || !mcpClient.includes("target.base + '/wp-json/' + endpoint"))
	throw new Error('El MCP de WordPress debe enviar el chat editorial obligatorio a la ruta real del publisher de IA Tools, sin anteponer otro espacio de nombres.');
const chatbotBootstrap = readFileSync('digitalisimo-ia-tools/digitalisimo-chatbot.php', 'utf8');
if (!chatbotBootstrap.includes('Digitalisimo_AI_Article_Chat::init') || !chatbotBootstrap.includes('Digitalisimo_AI_Content_Publisher::init'))
	throw new Error('IA Tools debe inicializar el chat y el publisher editorial.');
if (seoBootstrap.includes('class-content-publisher.php') || seoBootstrap.includes('Digitalisimo_Integrations_Content_Publisher::init'))
	throw new Error('SEO no debe cargar el publisher editorial de IA Tools.');

const seoAiTools = [
  'class-seo-ai-crawler-tools.php',
  'class-seo-ai-crawler-verifier.php',
  'class-seo-ai-audit-tools.php',
  'class-seo-ai-llms-tools.php',
  'class-seo-ai-indexnow-tools.php',
  'class-seo-ai-referral-tools.php',
  'class-seo-ai-entities-tools.php',
].map((file) => readFileSync(join('digitalisimo-seo/includes', file), 'utf8'));
const updaters = [
  'digitalisimo-seo/includes/class-digitalisimo-updater.php',
  'digitalisimo-ia-tools/includes/class-digitalisimo-updater.php',
  'digitalisimo-hosting/includes/class-digitalisimo-updater.php',
].map((file) => readFileSync(file, 'utf8'));
if (updaters.some((source) => !source.includes('const CACHE_TTL  = 10 * MINUTE_IN_SECONDS') || !source.includes('set_site_transient( self::CACHE_KEY, $index, self::CACHE_TTL )') || !source.includes('set_site_transient( self::CACHE_KEY, $known, 2 * MINUTE_IN_SECONDS )') || !source.includes("const MANIFEST_CACHE = 'digitalisimo_plugins_manifest'")))
  throw new Error('Todos los módulos deben leer el índice de la Release cada diez minutos y reintentar a los dos minutos tras un fallo temporal.');
if (!seoSuite.includes("add_submenu_page( 'digitalisimo', 'SEO', 'SEO'")) throw new Error('Falta el acceso unificado SEO');
if (!seoSuite.includes("digitalisimo-seo-snippet-editor") || !seoSuite.includes('Vista previa en Google') || !seoSuite.includes('digitalisimo_native_slug'))
  throw new Error('SEO debe ofrecer editor de snippet con vista previa, título, descripción y permalink.');
if (!seoSnippetCss.includes('.digitalisimo-snippet-preview') || !seoSnippetJs.includes('data-snippet-preview') || !seoSuite.includes("'hidden_meta_boxes'"))
  throw new Error('El editor de snippet debe conservar la UI Digitalisimo y actualizar la vista previa en el navegador.');
if (!seoSuite.includes('digitalisimo-seo-snippet-modal') || !seoSnippetModalCss.includes('.is-expanded') || !seoSnippetJs.includes('data-snippet-expand') || !seoSnippetJs.includes('digitalisimoSnippetPlaceholder') || !seoSuite.includes('digitalisimo-snippet-launch'))
  throw new Error('El editor de snippet debe poder abrirse en una ventana amplia sin duplicar sus campos.');
if (!seoSuite.includes('data-snippet-save') || !seoSnippetJs.includes("savePost()") || !seoSnippetModalCss.includes('digitalisimo-snippet-actions'))
  throw new Error('La ventana de snippet debe conservar espaciado y permitir guardar la entrada.');
if (!seoSuite.includes('Digitalisimo_Integrations_Editorial::editor_panels( $post )') || seoEditorialTools.includes("'digitalisimo_editorial', 'Contenido SEO · Digitalisimo'"))
	throw new Error('Keywords, cluster y ubicación deben vivir en el bloque SEO lateral, fuera del popup de snippet.');
if (!seoSuite.includes("digitalisimo-editor-ui") || !seoEditorUiCss.includes('[id^="digitalisimo-"]') || !seoEditorUiCss.includes('.digitalisimo-editorial-panels'))
  throw new Error('Los paneles de Digitalisimo dentro del editor deben compartir la UI de la marca.');
if (!seoSuite.includes("'side', 'high'") || !seoSuite.includes("digitalisimo_native_seo"))
	throw new Error('El snippet SEO completo debe estar accesible directamente en la barra lateral del editor.');
if (!chatbotImages.includes('creative_direction') || !chatbotImages.includes('add_post_type_support') || !chatbotImages.includes('set_post_thumbnail'))
	throw new Error('La imagen generada debe variar su dirección creativa y asignarse siempre como destacada.');
if (seoEditorialTools.includes("update_post_meta( $id, 'digitalisimo_article_chat'"))
  throw new Error('SEO no debe sobrescribir el chat editorial, que pertenece exclusivamente a IA Tools.');
if (!readFileSync('digitalisimo-seo/includes/class-seo-audit-hub.php', 'utf8').includes('Digitalisimo_Integrations_SEO_Front_Inspector::render()')) throw new Error('Auditoría debe incluir el inspector del front');
const seoFrontInspector = readFileSync('digitalisimo-seo/includes/class-seo-front-inspector.php', 'utf8');
const seoKeywordMatch = readFileSync('digitalisimo-seo/includes/class-keyword-match.php', 'utf8');
if (!seoFrontInspector.includes('Keyword_Match::slug_matches') || !seoKeywordMatch.includes("'' === $path") || !seoKeywordMatch.includes('array_intersect( $terms')) throw new Error('SEO Front debe comparar la URL real sin recomendar cambios en portada ni exigir un slug literal.');
if (!seoKeywordMatch.includes('Normalizer::FORM_KD') || !seoKeywordMatch.includes('remove_accents') || !seoKeywordMatch.includes("preg_replace( '/\\\\s+/u', ' '") || !seoKeywordMatch.includes('public static function contains') || !seoKeywordMatch.includes('public static function slug_matches') || !seoBootstrap.includes('class-keyword-match.php')) throw new Error('Las keywords deben normalizar Unicode, acentos, mayúsculas y espacios antes de compararse.');
if (!seoFrontInspector.includes('missing_secondary_keywords') || !seoSuite.includes("<meta name=\"author\"") || !seoSuite.includes("<meta name=\"publisher\"") || !readFileSync('digitalisimo-seo/includes/schema/class-schema-graph.php', 'utf8').includes("'publisher' => array( '@id' => $ids['identity'] )") || !seoSuite.includes('ensure_post_author')) throw new Error('SEO Front debe agrupar keywords secundarias y el front debe emitir autor y publisher reales.');
const seoImages = readFileSync('digitalisimo-seo/includes/performance/class-performance-images.php', 'utf8');
if (seoSuite.includes('attachment_alt') || !seoSettings.includes("'seo_alt_keyword_mode'   => 'contextual'") || !seoSuite.includes("'seo_alt_keyword_mode'") || !seoImages.includes('Digitalisimo_Integrations_Image_Alt::apply') || !seoBootstrap.includes('class-image-alt.php')) throw new Error('El ALT debe resolverse en la salida con la palabra clave de apoyo por modo, sin plantilla que repita la keyword.');
if (!seoResolver.includes('site_only_keys') || !seoResolver.includes("'seo_site_name', 'seo_default_image', 'seo_default_image_alt'") || !seoSuite.includes('navigation_tabs( $tab, true )') || !seoSuite.includes('network_site_fields') || !seoSuite.includes('%sep%') || !seoAdminUiCss.includes('digitalisimo-inherited-value')) throw new Error('La identidad e imágenes locales no deben heredarse y la red debe usar la navegación del sitio y mostrar valores heredados.');
if (!seoSuite.includes('digitalisimo-default-value') || !seoSettings.includes('digitalisimo-default-note') || !readFileSync('digitalisimo-seo/digitalisimo-ui/digitalisimo-ui.css', 'utf8').includes('digitalisimo-default-note')) throw new Error('Los valores predeterminados del plugin deben distinguirse visualmente.');
if (!seoSettings.includes('migrate_template_defaults') || !seoSettings.includes('TEMPLATE_DEFAULTS_MIGRATION') || !seoSettings.includes('template_default_keys') || !seoSuite.includes('template_default_keys')) throw new Error('Las plantillas predeterminadas deben reemplazar valores vacíos de versiones anteriores y al guardar.');
const crawlerVerifier = readFileSync('digitalisimo-seo/includes/class-seo-ai-crawler-verifier.php', 'utf8');
if (!crawlerVerifier.includes('observe_public_request') || !crawlerVerifier.includes('PROCESS_HOOK') || !crawlerVerifier.includes('wp_schedule_single_event') || !crawlerVerifier.includes('Bloquear IP') || !crawlerVerifier.includes('block_fake_bot')) throw new Error('Los bots falsos deben detectarse en cola y ofrecer bloqueo manual.');
if (!seoEditorialTools.includes("'digitalisimo-seo/v1', '/editorial-suggestions'") || !seoEditorialTools.includes("Digitalisimo_AI::complete( 'seo'") || !seoEditorialTools.includes("array( 'keywords', 'description' )") || !seoEditorialTools.includes('delete_post_meta( $id, \'digitalisimo_seo_search_intent\' )') || !readFileSync('digitalisimo-seo/assets/keyword-manager.js', 'utf8').includes('applyDescription')) throw new Error('Keywords y descripción deben generarse con acciones independientes; la descripción se aplica a extracto y meta sin intención manual.');
if (!seoEditorialTools.includes('La ficha verde es la keyword principal') || !readFileSync('digitalisimo-seo/assets/keyword-manager.js', 'utf8').includes('is-primary') || !readFileSync('digitalisimo-seo/assets/keyword-manager.css', 'utf8').includes('digitalisimo-keyword-primary-badge')) throw new Error('La keyword principal debe destacarse y el orden de las fichas debe poder cambiarse por arrastre.');
if (!seoSuite.includes("'content' => 'Contenido', 'audit' => 'Auditoría' );") || seoSuite.includes("'tools' => 'Avanzado'")) throw new Error('Auditoría debe ser la última pestaña de SEO y reemplazar a Avanzado y SEO Front');
const seoAuditHub = readFileSync('digitalisimo-seo/includes/class-seo-audit-hub.php', 'utf8');
if (!seoAuditHub.includes('Schema_Audit::render()') || !seoAuditHub.includes('SEO_Front_Inspector::render()') || !seoAuditHub.includes('LLMS::render_status') || !seoAuditHub.includes('digitalisimo-performance&section=')) throw new Error('Auditoría debe reunir Schema, SEO Front, llms.txt y las pruebas de Rendimiento');
if (!seoAuditHub.includes("$_GET['audit']") || !seoAuditHub.includes('switch ( $current )') || seoAuditHub.includes('href="#digitalisimo-audit-') || !readFileSync('digitalisimo-seo/includes/schema/class-schema-audit.php', 'utf8').includes("'audit' => 'schema'")) throw new Error('Cada auditoría debe mostrarse sola en su propia vista, no todas juntas');
const toolsSiteOptions = readFileSync('digitalisimo-tools/modules/site-options/class-site-options.php', 'utf8');
if (!toolsSiteOptions.includes("'login_slug' => 'seo_hide_login_slug'") || !readFileSync('digitalisimo-tools/digitalisimo-tools.php', 'utf8').includes('Site_Options::boot()') || !seoBootstrap.includes('tools_handles_site_options() ) Digitalisimo_Integrations_Hide_Login::boot()')) throw new Error('Ruta privada, adjuntos y desplazamiento móvil deben vivir en Tools sin ejecutarse dos veces');
if (seoSuite.includes("'seo_hide_login_slug', 'Ruta privada") || seoSuite.includes("'seo_redirect_attachments', 'Redirigir")) throw new Error('SEO ya no debe mostrar las opciones que pasaron a Tools');
if (!seoSuite.includes("$title = $title ?: get_the_title( $id )")) throw new Error('SEO Front debe tener título de respaldo en contenido singular');
if (!readFileSync('digitalisimo-seo/includes/schema/class-schema-graph.php', 'utf8').includes("array( 'Organization', 'LocalBusiness', 'Person' )")) throw new Error('El tipo Organization debe validarse antes de emitir Schema');
if (!seoBootstrap.includes('class-seo-front-inspector.php')) throw new Error('SEO Front debe estar disponible');
if (!seoBootstrap.includes("includes/class-seo-front-inspector.php")) throw new Error('Falta cargar el inspector del front');
if (!seoEditorial.includes("'Rank Math' => get_post_meta") || !seoEditorial.includes("'Yoast SEO' => get_post_meta")) throw new Error('El inventario de keywords debe reunir Digitalisimo, Rank Math y Yoast SEO');
if (!seoEditorial.includes('data-content-panel') || !seoEditorial.includes('data-content-tab')) throw new Error('Contenido debe cambiar sus secciones dentro de la misma pantalla');
if (!seoEditorial.includes("'locations' => 'Ubicaciones'") || !seoEditorial.includes('digitalisimo_create_location') || !seoEditorial.includes("post_type' => self::content_types()")) throw new Error('Ubicaciones y clusters deben admitir todo tipo de contenido público.');
if (!seoEditorial.includes('Digitalisimo_Integrations_Editorial::locations()') || !seoEditorialTools.includes("register_taxonomy( 'digitalisimo_seo_location'") || !seoEditorialTools.includes("wp_insert_term( $name, 'digitalisimo_seo_location'")) throw new Error('El catálogo de ubicaciones debe usar un registro jerárquico independiente del contenido editorial.');
if (!seoEditorial.includes('location_edit') || !seoEditorial.includes('digitalisimo_delete_location') || !seoEditorialTools.includes('wp_update_term') || !seoEditorialTools.includes('wp_delete_term')) throw new Error('Las ubicaciones deben poder editarse y eliminarse sin dejar asignaciones rotas.');
if (!seoEditorialTools.includes("array_reverse( self::current_location_parts(), true )")) throw new Error('El shortcode de ubicación debe iniciar en el nivel más específico.');
const seoSchemaGraph = readFileSync('digitalisimo-seo/includes/schema/class-schema-graph.php', 'utf8');
if (!seoEditorialTools.includes('location_schema') || !seoSchemaGraph.includes('Digitalisimo_Integrations_Editorial::location_schema') || !seoSchemaGraph.includes("$webpage['spatialCoverage'] = $page['spatial']") || !seoSchemaGraph.includes("'areaServed' => $page['spatial']")) throw new Error('La ubicación elegida debe emitirse como cobertura geográfica dentro del grafo único de Schema.');
if (seoSuite.includes('content_location_schema') || !seoSuite.includes('Digitalisimo_Integrations_Schema_Graph::head()')) throw new Error('El schema debe publicarse como un solo grafo, sin bloques JSON-LD paralelos.');
for (const file of ['class-schema-vocabulary.php', 'class-schema-rules.php', 'class-schema-graph.php', 'class-schema-audit.php']) if (!seoBootstrap.includes(`includes/schema/${file}`)) throw new Error(`Falta cargar ${file}`);
if (!seoSettings.includes("'seo_schema_unify'       => 1") || !seoSuite.includes("self::nf( 'seo_schema_unify'") || !seoSuite.includes("self::f( 'seo_schema_unify'") || !seoSuite.includes("'seo_alt_optimize', 'seo_schema_unify' )")) throw new Error('Unificar schema debe existir en sitio y red.');
if (!seoSettings.includes('Schema_Vocabulary::local_type') || !seoSuite.includes("'seo_local_type' === $key ) { $current[ $key ] = Digitalisimo_Integrations_Schema_Vocabulary::local_type")) throw new Error('El tipo de negocio sólo admite tipos oficiales en sitio y red.');
if (!seoSettings.includes("'default_content_location' => 0") || !seoEditorial.includes('location_default_content') || !seoEditorialTools.includes('related_location_id')) throw new Error('La ubicación predeterminada debe aplicarse al texto y Schema de contenidos sin ubicación propia.');
if (!seoEditorialTools.includes('content_location_label') || !seoEditorialTools.includes("term_exists( $id, 'digitalisimo_seo_location' )") || !seoEditorialTools.includes('predeterminada')) throw new Error('La columna Ubicación debe mostrar sólo la ubicación válida asignada o heredada del catálogo.');
if (!seoEditorialTools.includes('cluster_candidates') || !seoEditorialTools.includes("update_post_meta( $parent, 'digitalisimo_seo_pillar', 'on' )") || !seoEditorialTools.includes("'elementor_library'")) throw new Error('Todo contenido público debe poder ser pilar de un cluster, sin plantillas privadas.');
if (seoEditorialTools.includes('! empty( $type->publicly_queryable )') || !seoAdminUiCss.includes('.widefat:not(select)') || !seoAdminUiCss.includes('width: min(100%, 460px)')) throw new Error('Los selectores de cluster deben incluir contenido público y conservar una UI compacta.');
if (!seoEditorial.includes("'defaults' => 'Configuración'") || !seoEditorial.includes('defaults_content') || !seoEditorialTools.includes('apply_default_cluster') || !seoSettings.includes("'default_cluster_pillar' => 0") || !seoSuite.includes('network_cluster_field')) throw new Error('Falta el pilar predeterminado global para contenido nuevo con paridad de red.');
if (!seoEditorial.includes("add_submenu_page( null, 'Contenido', 'Contenido'")) throw new Error('Contenido debe abrirse dentro de la navegación SEO, no como submenú lateral');
if (!seoSuite.includes("'digitalisimo-content' => array( 'Contenido', 'content_page' )")) throw new Error('La pantalla Contenido no está registrada por el módulo SEO activo');
if (!seoSettings.includes('add_submenu_page( null,')) throw new Error('Los ajustes SEO heredados deben ocultarse del menú lateral');
if (!seoAi.includes("class_exists( 'Digitalisimo_AI' ) ) add_submenu_page( 'digitalisimo', 'SEO AI'")) throw new Error('SEO AI debe ser un submenú independiente condicionado por IA Tools');
if (!seoBootstrap.includes("if ( class_exists( 'Digitalisimo_AI' ) ) {")) throw new Error('SEO AI debe inicializarse sólo con IA Tools activo');
if (chatbotAi.includes("add_action( 'admin_menu', array( __CLASS__, 'menu' )")) throw new Error('IA Tools no debe registrar un segundo submenú');
if (!chatbotImages.includes("add_submenu_page( null, 'IA · Imágenes de artículos'")) throw new Error('El generador de imágenes debe abrirse desde la pestaña IA Tools');
if (!chatbotImages.includes('META_COST') || !chatbotImages.includes('estimate_cost') || !chatbotImages.includes('Historial y costo estimado'))
  throw new Error('Las imágenes IA deben guardar modelo, calidad, costo estimado y mostrar historial con miniaturas.');
if (!chatbotAi.includes("'image_quality' => 'medium'") || !chatbotAi.includes('Modelo de generación'))
  throw new Error('IA Tools debe permitir configurar el modelo y la calidad de generación de imágenes.');
if (!chatbotImages.includes("const OUTPUT_WIDTH = 1536") || !chatbotImages.includes("const OUTPUT_HEIGHT = 864") || !chatbotImages.includes('optimize_to_webp')) throw new Error('Las imágenes de artículos deben terminar en formato 16:9');
if (!chatbotImages.includes("get_post_meta( $post->ID, 'digitalisimo_seo_keywords'") || !chatbotImages.includes("set_post_thumbnail( $post_id, $attachment )")) throw new Error('El generador debe usar el contexto SEO y asignar la imagen destacada');
if (!chatbotImages.includes("'image/webp'") || !chatbotImages.includes('WEBP_QUALITY = 82') || !chatbotImages.includes('optimize_to_webp')) throw new Error('Las imágenes de artículos deben convertirse a WebP optimizado.');
if (!chatbotImages.includes('.editor-post-featured-image') || !chatbotImages.includes('Imagen destacada|Featured image') || !chatbotImages.includes('MutationObserver') || !chatbotImages.includes('digitalisimo-ai-article-image-button') || !chatbotImages.includes('get_post_thumbnail_id( $post_id )')) throw new Error('El generador debe vivir en Imagen destacada de Gutenberg y confirmar su asignación.');
if (!chatbotMcpArticles.includes("register_rest_route( 'digitalisimo-mcp/v1', '/create-draft'")) throw new Error('Falta el endpoint MCP para crear borradores SEO');
if (chatbotMcpArticles.includes("Digitalisimo_AI::complete( 'content'")) throw new Error('El MCP editorial debe usar el contenido de Codex, no una API de IA');
if (!chatbotMcpArticles.includes("preg_replace( '#<h1\\b[^>]*>.*?</h1>\\s*#is'")) throw new Error('El MCP editorial debe quitar el H1 duplicado del contenido');
if (!chatbotMcpArticles.includes("'post_status' => 'draft'")) throw new Error('El MCP debe crear sólo borradores');
if (seoAiTools.some((source) => source.includes("add_submenu_page( 'digitalisimo'"))) throw new Error('Una herramienta SEO AI sigue expuesta como submenú lateral');
if (coreFiles.some((source) => !source.includes("remove_submenu_page( 'digitalisimo', 'digitalisimo' )"))) throw new Error('El submenú automático Digitalisimo no se oculta en todos los módulos');

console.log(`Suite validada: ${modules.length + 5} módulos y 1 tema, ${phpFiles.length} archivos PHP base, ${inventoryFiles.length} sin borrar el inventario de actualizaciones, sin clases duplicadas no protegidas.`);

// Documentos pasados a .php por el empaquetado (cero rastro, 2026-12-09): todos empiezan con `<?php __halt_compiler();`
// (pedidos por URL no devuelven nada y PHP no lee el texto) y pasan `php -l` con short_open_tag encendido: un `<?php` de
// ejemplo en un README o un `<?xml` en un changelog daban error fatal con el `<?php exit; ?>` de antes. PHP_BIN elige el
// PHP (por defecto, el del PATH).
{
  const { mkdtempSync, writeFileSync, rmSync } = await import('node:fs');
  const { tmpdir } = await import('node:os');
  const phpBin = process.env.PHP_BIN || 'php';
  const lintDir = mkdtempSync(join(tmpdir(), 'digi-docs-lint-'));
  const bad = [];
  let linted = 0;
  try {
    for (const zipName of readdirSync(packageDir).filter((f) => f.endsWith('.zip'))) {
      const zipPath = join(packageDir, zipName);
      for (const entry of execFileSync('unzip', ['-Z1', zipPath], { encoding: 'utf8', maxBuffer: 1 << 28 }).split('\n').filter((f) => /\.(md|markdown|txt|json)\.php$/i.test(f))) {
        const body = execFileSync('unzip', ['-p', zipPath, entry], { maxBuffer: 1 << 28 });
        if (!body.toString('latin1').startsWith('<?php __halt_compiler();')) { bad.push(`${zipName}:${entry} (no empieza con <?php __halt_compiler();)`); continue; }
        const file = join(lintDir, `${linted++}.php`);
        writeFileSync(file, body);
        let out = '';
        try { out = execFileSync(phpBin, ['-d', 'short_open_tag=1', '-l', file], { encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'] }); } catch (e) { out = `${e.stdout || ''}${e.stderr || ''}`; }
        if (!/No syntax errors detected/.test(out)) bad.push(`${zipName}:${entry} (${out.trim().split('\n')[0]})`);
      }
    }
  } finally {
    rmSync(lintDir, { recursive: true, force: true });
  }
  if (!linted && !bad.length) throw new Error('No se encontró ningún documento pasado a .php en los ZIP.');
  if (bad.length) throw new Error(`Documentos pasados a .php que fallan: ${bad.slice(0, 6).join(' · ')}`);
  console.log(`Documentos en .php: ${linted} pasan php -l con short_open_tag.`);
}
