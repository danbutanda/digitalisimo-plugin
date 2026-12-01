"""Importación reproducible de WooCommerce Subscriptions 9.4.2 en digitalisimo-store/modules/subscriptions/.

Lo llama scripts/subscriptions-import.sh (ver su cabecera). Sólo usa la biblioteca estándar: el servidor no tiene PHP.
Pasos: descomprimir → quitar (REMOVE) → renombrar (RENAME) → cambios mecánicos → parche a mano → aviso de modificación
en cada archivo que cambió → mapa de clases → sincronizar con el plugin sin tocar los archivos propios (OWN).
"""
import fnmatch
import os
import re
import shutil
import subprocess
import sys
import tempfile
import zipfile

BASE_VERSION = '9.4.2'
IMPORT_DATE = '2026-11-30'
NOTICE = f'Modificado por DIGITALÍSIMO, {IMPORT_DATE} (cambios en DIGITALISIMO_CHANGES.md).'
# El módulo «Suscripciones» de DIGITALÍSIMO Tienda (antes era un plugin aparte).
PLUGIN = 'digitalisimo-store/modules/subscriptions'
HERE = os.path.dirname(os.path.abspath(__file__))
PATCH = os.path.join(HERE, 'digitalisimo.patch')

# Lo que sale (docs/SUSCRIPCIONES.md, sección 2 y 1.3). Rutas relativas a la raíz de WCS; una carpeta sale entera.
REMOVE = [
    # Compilados sin fuente (§6 de la GPL v3: no se distribuyen) y el cargador de Composer (lo sustituye un mapa propio).
    'build', 'vendor', 'languages', 'readme.txt', 'changelog.txt', 'phpstan.neon',
    # All Products for Subscriptions, Regalos y Descargas por suscripción (D5).
    'includes/apfs', 'templates/apfs', 'assets/js/apfs', 'assets/fonts',
    'includes/gifting', 'templates/gifting', 'assets/js/gifting', 'assets/css/gifting',
    'src/Internal/Abilities/Domain/Get_Gifted_Subscriptions.php',
    'includes/downloads',
    # PayPal Standard y Reference Transactions (con el código de SkyVerge).
    'includes/core/gateways/paypal', 'src/Internal/PayPal',
    # Informes viejos (flot, moment, jstz) y su caché.
    'includes/admin/reports', 'includes/admin/class-wcs-admin-reports.php',
    'assets/js/admin/jquery.flot.axislabels.js', 'assets/js/admin/jquery.flot.axislabels.min.js',
    'assets/js/admin/jquery.flot.orderBars.js', 'assets/js/admin/jquery.flot.orderBars.min.js',
    'assets/js/admin/jstz.js', 'assets/js/admin/jstz.min.js', 'assets/js/admin/moment.js', 'assets/js/admin/moment.min.js',
    'assets/js/admin/reports.js',
    # API REST legacy, v1 y v2 (queda v3).
    'includes/api/legacy', 'includes/api/v1', 'includes/api/v2',
    # Health Check de 11 000 líneas (se reescribe pequeño como «vigía» en la fase 4).
    'src/Internal/HealthCheck', 'includes/health-check', 'assets/js/admin/health-check-admin.js',
    'assets/js/admin/health-check-dialog.js', 'assets/css/health-check-admin.css',
    # Telemetría.
    'src/Internal/Telemetry', 'includes/core/class-wc-subscriptions-tracker.php', 'assets/js/admin/tracks.js',
    # Datos de prueba por CLI.
    'src/Internal/CLI',
    # Avisos de actualización y pantallas «about» del original.
    'includes/class-wcs-upgrade-notice-manager.php', 'includes/core/upgrades/templates', 'assets/css/about.css',
    'assets/css/wcs-upgrade.css', 'assets/js/wcs-upgrade.js',
    # Actualizaciones históricas de datos (1.2 a 8.5): un sitio con WCS anterior a 9.0 debe actualizar primero el
    # original (docs/SUSCRIPCIONES.md, 1.5). Los migradores de reintentos se quedan: el almacén de reintentos los
    # consulta en cada carga y quitarlos arriesga perder reintentos viejos guardados como entradas.
    'includes/core/upgrades/class-wcs-plugin-upgrade-7-8-0.php', 'includes/core/upgrades/class-wcs-plugin-upgrade-8-3-0.php',
    'includes/core/upgrades/class-wcs-plugin-upgrade-8-5-0.php', 'includes/core/upgrades/class-wcs-repair-2-0-2.php',
    'includes/core/upgrades/class-wcs-repair-2-0.php', 'includes/core/upgrades/class-wcs-repair-line-item-has-trial-meta.php',
    'includes/core/upgrades/class-wcs-repair-start-date-metadata.php',
    'includes/core/upgrades/class-wcs-repair-subscription-address-indexes.php',
    'includes/core/upgrades/class-wcs-repair-subtracted-base-tax-line-item-meta.php',
    'includes/core/upgrades/class-wcs-repair-suspended-paypal-subscriptions.php',
    'includes/core/upgrades/class-wcs-upgrade-1-2.php', 'includes/core/upgrades/class-wcs-upgrade-1-3.php',
    'includes/core/upgrades/class-wcs-upgrade-1-4.php', 'includes/core/upgrades/class-wcs-upgrade-1-5.php',
    'includes/core/upgrades/class-wcs-upgrade-2-0.php', 'includes/core/upgrades/class-wcs-upgrade-2-1.php',
    'includes/core/upgrades/class-wcs-upgrade-2-2-7.php', 'includes/core/upgrades/class-wcs-upgrade-2-2-9.php',
    'includes/core/upgrades/class-wcs-upgrade-3-1-0.php', 'includes/core/upgrades/class-wcs-upgrade-8-3-0.php',
    'includes/core/upgrades/class-wcs-upgrade-subscription-post-author.php',
    # El disparador externo de la cola (superficie pública con token en la URL); la cola dedicada se queda.
    'src/Internal/Queue_Management/External_Trigger_Endpoint.php', 'src/Internal/Queue_Management/External_Trigger_Settings.php',
    # Definiciones de ajustes de Regalos. (Los ajustes «modernos» experimentales se quedan en PHP, apagados: su
    # JavaScript compilado no trae fuente y no se distribuye.)
    'src/Internal/Settings/Gifting_Definitions.php',
    # Acciones masivas de productos: sólo de planes de All Products for Subscriptions y de Regalos.
    'src/Internal/Products/BulkActions.php',
    # Ayudas para desarrolladores del original.
    'src/Internal/README.md', 'src/Internal/Queue_Management/README.md', 'includes/deprecated/README.md',
    # Capturas e imágenes con la interfaz y el logotipo del original (marca, §7e).
    'assets/images/add-edit-subscription-screen.png', 'assets/images/admin-change-payment-method.jpg',
    'assets/images/billing-schedules-meta-box.png', 'assets/images/checkout-recurring-totals.png',
    'assets/images/drip-downloadable-content.jpg', 'assets/images/gift-subscription.png',
    'assets/images/gifting-modal-icon.svg', 'assets/images/renewal-retry-settings.png',
    'assets/images/subscribe-all-the-things.png', 'assets/images/subscription-plans-modal-icon.svg',
    'assets/images/subscription-reports.png', 'assets/images/subscription-suspended-email.jpg',
    'assets/images/subscriptions-importer-exporter.png', 'assets/images/view-subscription.png',
    'assets/images/woocommerce_subscriptions_logo.png',
]
# El archivo principal del original pasa a ser una clase más: el arranque es el propio (module.php), que decide si se
# carga (convivencia con el original).
RENAME = {'woocommerce-subscriptions.php': 'includes/class-wc-subscriptions.php'}

# Archivos propios de DIGITALÍSIMO dentro del plugin: la importación nunca los toca.
# (El diseño compartido, los avisos, el candado «mismo sitio» y el actualizador los trae Tienda.)
OWN = [
    'module.php', 'COPYING', 'license.txt', 'DIGITALISIMO_CHANGES.md', 'languages', 'includes/digitalisimo',
    'assets/digitalisimo',
]
CLASSMAP = 'includes/digitalisimo/classmap.php'

TEXT_EXT = ('.php', '.js', '.css', '.xml', '.svg', '.json', '.md', '.txt', '.html')


def is_own(rel):
    return any(rel == own or rel.startswith(own + '/') for own in OWN)


def walk(base):
    out = []
    for directory, dirs, files in os.walk(base):
        dirs.sort()
        for name in sorted(files):
            out.append(os.path.relpath(os.path.join(directory, name), base).replace(os.sep, '/'))
    return out


def read(path):
    with open(path, 'rb') as handle:
        return handle.read()


def write(path, data):
    os.makedirs(os.path.dirname(path), exist_ok=True)
    with open(path, 'wb') as handle:
        handle.write(data)


def extract(zip_path, target):
    with zipfile.ZipFile(zip_path) as archive:
        for member in archive.infolist():
            name = member.filename
            if name.startswith('/') or '..' in name.split('/'):
                raise SystemExit(f'Ruta insegura en el ZIP: {name}')
            archive.extract(member, target)
    source = os.path.join(target, 'woocommerce-subscriptions')
    if not os.path.isfile(os.path.join(source, 'woocommerce-subscriptions.php')):
        raise SystemExit('El ZIP no trae woocommerce-subscriptions/woocommerce-subscriptions.php')
    header = read(os.path.join(source, 'woocommerce-subscriptions.php')).decode('utf-8')
    found = re.search(r'^ \* Version: (\S+)', header, re.M)
    if not found or found.group(1) != BASE_VERSION:
        print(f'AVISO: el ZIP es la versión {found.group(1) if found else "?"}; este guion se escribió para {BASE_VERSION}.', file=sys.stderr)
    return source


CONSTANT_CALLS = [
    (re.compile(r"\\?Automattic\\Jetpack\\Constants::is_true\(\s*('[A-Z_]+')\s*\)"), r"( defined( \1 ) && constant( \1 ) )"),
    (re.compile(r"\\?Automattic\\Jetpack\\Constants::get_constant\(\s*('[A-Z_]+')\s*\)"), r"( defined( \1 ) ? constant( \1 ) : null )"),
    (re.compile(r"(?<![\\\w])Constants::is_true\(\s*('[A-Z_]+')\s*\)"), r"( defined( \1 ) && constant( \1 ) )"),
    (re.compile(r"(?<![\\\w])Constants::get_constant\(\s*('[A-Z_]+')\s*\)"), r"( defined( \1 ) ? constant( \1 ) : null )"),
]


def mechanical(text, rel):
    """Cambios que se aplican igual a cualquier versión: no dependen de la línea exacta."""
    # Espacio de nombres interno (todo @internal): Automattic\WooCommerce_Subscriptions → Digitalisimo\Subscriptions,
    # también escrito con barras dobles dentro de cadenas.
    text = text.replace('Automattic\\\\WooCommerce_Subscriptions', 'Digitalisimo\\\\Subscriptions')
    text = text.replace('Automattic\\WooCommerce_Subscriptions', 'Digitalisimo\\Subscriptions')
    # Nombres de las habilidades (MCP): woocommerce-subscriptions/* → digitalisimo-subscriptions/*.
    text = text.replace("'woocommerce-subscriptions/", "'digitalisimo-subscriptions/")
    # Dominio de texto.
    text = text.replace("'woocommerce-subscriptions'", "'digitalisimo-subscriptions'")
    text = text.replace('"woocommerce-subscriptions"', '"digitalisimo-subscriptions"')
    if rel.endswith('.php'):
        # La marca del original en el código y las cadenas (no en los comentarios, que conservan su historia):
        # «WooCommerce Subscriptions» → «DIGITALÍSIMO Suscripciones».
        text = '\n'.join(line if line.lstrip().startswith(('*', '//', '/*', '#')) else line.replace('WooCommerce Subscriptions', 'DIGITALÍSIMO Suscripciones') for line in text.split('\n'))
        # Jetpack Constants (vendor/) sale: defined()/constant() hacen lo mismo.
        text = re.sub(r'^use Automattic\\Jetpack\\Constants;\n', '', text, flags=re.M)
        for pattern, replacement in CONSTANT_CALLS:
            text = pattern.sub(replacement, text)
    return text


def build_mechanical(source, target):
    """Árbol derivado sin el parche: lo que se quita, lo que se renombra y los cambios mecánicos."""
    shutil.copytree(source, target)
    for rel in REMOVE:
        path = os.path.join(target, rel)
        if os.path.isdir(path):
            shutil.rmtree(path)
        elif os.path.exists(path):
            os.remove(path)
        else:
            print(f'AVISO: no existe {rel} en el ZIP (¿cambió la estructura?).', file=sys.stderr)
    for old, new in RENAME.items():
        os.makedirs(os.path.dirname(os.path.join(target, new)), exist_ok=True)
        os.rename(os.path.join(target, old), os.path.join(target, new))
    for rel in walk(target):
        if not rel.endswith(TEXT_EXT):
            continue
        path = os.path.join(target, rel)
        raw = read(path)
        try:
            text = raw.decode('utf-8')
        except UnicodeDecodeError:
            continue
        changed = mechanical(text, rel)
        if changed != text:
            write(path, changed.encode('utf-8'))


def original_of(rel):
    for old, new in RENAME.items():
        if rel == new:
            return old
    return rel


def add_notice(tree, source):
    """Aviso de modificación (GPL v3 §5a) en cada PHP o JS que difiere del original, dentro de su primer docblock."""
    for rel in walk(tree):
        if not rel.endswith(('.php', '.js')) or is_own(rel):
            continue
        path = os.path.join(tree, rel)
        original = os.path.join(source, original_of(rel))
        data = read(path)
        if os.path.exists(original) and read(original) == data:
            continue
        text = data.decode('utf-8')
        if NOTICE in text:
            continue
        lines = text.split('\n')
        at = next((i for i, line in enumerate(lines[:40]) if line.strip() == '/**'), None)
        if at is not None:
            indent = lines[at][: len(lines[at]) - len(lines[at].lstrip())]
            lines.insert(at + 1, f'{indent} * {NOTICE}')
        elif rel.endswith('.php') and lines and lines[0].startswith('<?php'):
            lines[1:1] = ['/**', f' * {NOTICE}', ' */']
        else:
            lines[0:0] = [f'/* {NOTICE} */']
        write(path, '\n'.join(lines).encode('utf-8'))


def strip_notice(text):
    lines = [line for line in text.split('\n') if NOTICE not in line or line.strip() not in (f'* {NOTICE}', f'/* {NOTICE} */')]
    out = '\n'.join(lines)
    return out.replace(f'<?php\n/**\n */\n', '<?php\n', 1) if out.startswith('<?php\n/**\n */\n') else out


DECLARATION = re.compile(r'^[ \t]*(?:(?:abstract|final|readonly)[ \t]+)*(class|interface|trait|enum)[ \t]+([A-Za-z_][A-Za-z0-9_]*)', re.M)
NAMESPACE = re.compile(r'^\s*namespace\s+([A-Za-z_][A-Za-z0-9_\\]*)\s*;', re.M)


def classmap(plugin_dir):
    """Mapa de clases (en lugar del de Composer): nombre completo → archivo, para includes/ y src/."""
    entries = {}
    for top in ('includes', 'src'):
        for rel in walk(os.path.join(plugin_dir, top)):
            rel = f'{top}/{rel}'
            if not rel.endswith('.php') or rel == CLASSMAP:
                continue
            text = read(os.path.join(plugin_dir, rel)).decode('utf-8', 'replace')
            # Los comentarios de bloque no declaran nada.
            code = re.sub(r'/\*.*?\*/', '', text, flags=re.S)
            namespace = NAMESPACE.search(code)
            for match in DECLARATION.finditer(code):
                name = (namespace.group(1) + '\\' if namespace else '') + match.group(2)
                if name in entries and entries[name] != rel:
                    # Una misma clase en dos archivos (copias con guarda class_exists): gana la primera.
                    continue
                entries.setdefault(name, rel)
    # Claves en minúsculas: PHP no distingue mayúsculas en los nombres de clase y el código no siempre las escribe igual.
    body = ''.join(f"\t'{name.lower().replace(chr(92), chr(92) * 2)}' => '{rel}',\n" for name, rel in sorted(entries.items(), key=lambda item: item[0].lower()))
    php = ("<?php\n/**\n * Mapa de clases de DIGITALÍSIMO Suscripciones (generado por scripts/subscriptions-import.sh; no editar a mano).\n"
           " * Sustituye al cargador de Composer del original.\n */\ndefined( 'ABSPATH' ) || exit;\nreturn array(\n" + body + ");\n")
    write(os.path.join(plugin_dir, CLASSMAP), php.encode('utf-8'))
    return len(entries)


def sync(tree, plugin_dir):
    """Copia el árbol derivado al plugin: borra lo derivado que ya no existe y nunca toca los archivos propios."""
    wanted = set(walk(tree))
    for rel in walk(plugin_dir):
        if is_own(rel) or rel in wanted:
            continue
        os.remove(os.path.join(plugin_dir, rel))
    for rel in sorted(wanted):
        if is_own(rel):
            raise SystemExit(f'El árbol derivado pisa un archivo propio: {rel}')
        target = os.path.join(plugin_dir, rel)
        data = read(os.path.join(tree, rel))
        if not os.path.exists(target) or read(target) != data:
            write(target, data)
    for directory, dirs, files in os.walk(plugin_dir, topdown=False):
        rel = os.path.relpath(directory, plugin_dir).replace(os.sep, '/')
        if rel != '.' and not is_own(rel) and not os.listdir(directory):
            os.rmdir(directory)


def apply_patch(tree):
    if not os.path.exists(PATCH) or os.path.getsize(PATCH) == 0:
        return
    result = subprocess.run(['patch', '-p1', '--no-backup-if-mismatch', '-s', '-d', tree, '-i', PATCH], capture_output=True, text=True)
    if result.returncode != 0:
        raise SystemExit('El parche no aplica limpio (resuelve a mano y corre refresh):\n' + result.stdout + result.stderr)


def derived_snapshot(plugin_dir, target):
    """Copia de lo derivado del plugin, sin el aviso de modificación ni los archivos propios (para comparar)."""
    for rel in walk(plugin_dir):
        if is_own(rel):
            continue
        data = read(os.path.join(plugin_dir, rel))
        if rel.endswith(('.php', '.js')):
            data = strip_notice(data.decode('utf-8')).encode('utf-8')
        write(os.path.join(target, rel), data)


def refresh(source, work, plugin_dir):
    classmap(plugin_dir)
    mech = os.path.join(work, 'a')
    build_mechanical(source, mech)
    current = os.path.join(work, 'b')
    os.makedirs(current)
    derived_snapshot(plugin_dir, current)
    mech_files, current_files = set(walk(mech)), set(walk(current))
    gone = sorted(mech_files - current_files)
    if gone:
        raise SystemExit('Archivos del original que faltan en el plugin: agrégalos a REMOVE en import.py.\n' + '\n'.join(gone[:40]))
    for rel in sorted(current_files - mech_files):
        try:
            read(os.path.join(current, rel)).decode('utf-8')
        except UnicodeDecodeError:
            raise SystemExit(f'Archivo binario nuevo en lo derivado: {rel} (los propios van en assets/digitalisimo/).')
    result = subprocess.run(['diff', '-ruN', 'a', 'b'], cwd=work, capture_output=True)
    if result.returncode not in (0, 1):
        raise SystemExit(result.stderr.decode())
    patch = re.sub(rb'^(---|\+\+\+) ([ab]/\S+)\t.*$', rb'\1 \2', result.stdout, flags=re.M)
    patch = re.sub(rb'^diff -ruN a/\S+ b/\S+\n', b'', patch, flags=re.M)
    write(PATCH, patch)
    # El aviso de modificación también en el árbol del plugin (un archivo recién editado a mano aún no lo lleva).
    add_notice(plugin_dir, source)
    print(f'Parche: {PATCH} ({patch.count(b"+++ ")} archivos, {len(patch)} bytes).')


def main():
    mode, zip_path, root = sys.argv[1:4]
    plugin_dir = os.path.join(root, PLUGIN)
    with tempfile.TemporaryDirectory(prefix='digi-subs-import-') as work:
        source = extract(zip_path, os.path.join(work, 'zip'))
        if mode == 'refresh':
            refresh(source, os.path.join(work, 'r'), plugin_dir)
            return
        tree = os.path.join(work, 'tree')
        build_mechanical(source, tree)
        apply_patch(tree)
        add_notice(tree, source)
        if mode == 'check':
            current = os.path.join(work, 'current')
            for rel in walk(plugin_dir):
                if not is_own(rel):
                    write(os.path.join(current, rel), read(os.path.join(plugin_dir, rel)))
            expected_map = read(os.path.join(plugin_dir, CLASSMAP))
            classmap(plugin_dir)
            if read(os.path.join(plugin_dir, CLASSMAP)) != expected_map:
                raise SystemExit('includes/digitalisimo/classmap.php no estaba al día (ya se regeneró: revísalo y haz commit).')
            result = subprocess.run(['diff', '-rq', tree, current], capture_output=True, text=True)
            if result.returncode != 0:
                print(result.stdout[:4000])
                raise SystemExit('El árbol de digitalisimo-store/modules/subscriptions/ no es el que produce la importación.')
            print('La importación reproduce el árbol actual.')
            return
        sync(tree, plugin_dir)
        count = classmap(plugin_dir)
        print(f'Importado WooCommerce Subscriptions {BASE_VERSION} en {PLUGIN}/ ({len(walk(tree))} archivos derivados, {count} clases en el mapa).')


if __name__ == '__main__':
    main()
