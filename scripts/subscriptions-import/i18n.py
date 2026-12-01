"""Traducción de DIGITALÍSIMO Suscripciones sin servicios de pago ni herramientas externas.

    python3 -I scripts/subscriptions-import/i18n.py pot              → languages/digitalisimo-subscriptions.pot
    python3 -I scripts/subscriptions-import/i18n.py build es_MX      → .po, .mo y el JSON del JavaScript a partir de
                                                                        scripts/subscriptions-import/es_MX.json
    python3 -I scripts/subscriptions-import/i18n.py missing es_MX    → las cadenas del .pot que aún no tienen traducción

es_MX.json es la traducción revisada a mano: {"msgid" o "contexto\\u0004msgid": "traducción" o [singular, plural]}. Las
cadenas se extraen de las llamadas de gettext de WordPress con el dominio digitalisimo-subscriptions, en PHP y JS.
"""
import hashlib
import json
import os
import re
import struct
import sys

ROOT = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
# El módulo «Suscripciones» de DIGITALÍSIMO Tienda. WordPress nombra la traducción de un script con el md5 de su ruta
# relativa a la carpeta del plugin (digitalisimo-store/), así que la del módulo lleva delante modules/subscriptions/.
PLUGIN = os.path.join(ROOT, 'digitalisimo-store', 'modules', 'subscriptions')
HOST_PREFIX = 'modules/subscriptions/'
DOMAIN = 'digitalisimo-subscriptions'
HERE = os.path.dirname(os.path.abspath(__file__))
# función → (posición del texto, del plural, del contexto, del dominio) en sus argumentos.
FUNCS = {
    '__': (0, None, None, 1), '_e': (0, None, None, 1), 'esc_html__': (0, None, None, 1), 'esc_html_e': (0, None, None, 1),
    'esc_attr__': (0, None, None, 1), 'esc_attr_e': (0, None, None, 1), '_x': (0, None, 1, 2), '_ex': (0, None, 1, 2),
    'esc_html_x': (0, None, 1, 2), 'esc_attr_x': (0, None, 1, 2), '_n': (0, 1, None, 3), '_n_noop': (0, 1, None, 2),
    '_nx': (0, 1, 3, 4), '_nx_noop': (0, 1, 2, 3),
}
CALL = re.compile(r'(?<![\w$>:])(' + '|'.join(sorted(FUNCS, key=len, reverse=True)) + r')\s*\(')


def php_string(text, i):
    """Lee un literal PHP o JS desde text[i] (comilla). Devuelve (valor, fin) o (None, i)."""
    quote = text[i]
    j = i + 1
    out = []
    while j < len(text):
        c = text[j]
        if c == '\\' and j + 1 < len(text):
            n = text[j + 1]
            if quote == "'":
                out.append(n if n in "'\\" else '\\' + n)
            else:
                out.append({'n': '\n', 't': '\t', 'r': '\r', '"': '"', '\\': '\\', '$': '$', "'": "'"}.get(n, '\\' + n))
            j += 2
            continue
        if c == quote:
            return ''.join(out), j + 1
        out.append(c)
        j += 1
    return None, i


def args_of(text, i):
    """Argumentos de una llamada a partir de text[i] (tras el paréntesis): literales (str) o None si no lo son."""
    args = []
    depth = 0
    current = []
    j = i
    while j < len(text):
        c = text[j]
        if c in '\'"':
            value, end = php_string(text, j)
            if value is None:
                return args
            current.append(('s', value))
            j = end
            continue
        if text.startswith('/*', j):
            j = text.index('*/', j) + 2
            continue
        if text.startswith('//', j):
            j = text.index('\n', j)
            continue
        if c in '([{':
            depth += 1
            current.append(('x', c))
        elif c in ')]}':
            if depth == 0:
                args.append(current)
                return [a[0][1] if len(a) == 1 and a[0][0] == 's' else (''.join(v for k, v in a if k == 's') if a and all(k == 's' or v.strip() in ('.', '+') for k, v in a) else None) for a in args]
            depth -= 1
            current.append(('x', c))
        elif c == ',' and depth == 0:
            args.append(current)
            current = []
        elif not c.isspace():
            current.append(('x', c))
        j += 1
    return args


def extract():
    entries = {}
    for directory, dirs, files in os.walk(PLUGIN):
        dirs.sort()
        for name in sorted(files):
            if not name.endswith(('.php', '.js')) or name.endswith('.min.js'):
                continue
            path = os.path.join(directory, name)
            rel = os.path.relpath(path, PLUGIN).replace(os.sep, '/')
            text = open(path, encoding='utf-8', errors='replace').read()
            for m in CALL.finditer(text):
                func = m.group(1)
                args = args_of(text, m.end())
                single, plural, context, domain = FUNCS[func]
                if len(args) < domain + 1 or args[domain] != DOMAIN or not isinstance(args[single], str):
                    continue
                if plural is not None and not isinstance(args[plural], str):
                    continue
                ctx = args[context] if context is not None else None
                if context is not None and not isinstance(ctx, str):
                    continue
                key = (ctx + '\x04' if ctx else '') + args[single]
                line = text.count('\n', 0, m.start()) + 1
                entry = entries.setdefault(key, {'msgid': args[single], 'plural': args[plural] if plural is not None else None, 'context': ctx, 'refs': []})
                entry['refs'].append(f'{rel}:{line}')
                if plural is not None and not entry['plural']:
                    entry['plural'] = args[plural]
    return entries


def po_escape(s):
    return s.replace('\\', '\\\\').replace('"', '\\"').replace('\n', '\\n').replace('\t', '\\t')


def write_pot(entries, path):
    out = ['# DIGITALÍSIMO Suscripciones (derivado de WooCommerce Subscriptions 9.4.2, GPL v3).', 'msgid ""', 'msgstr ""',
           '"Content-Type: text/plain; charset=UTF-8\\n"', '"X-Domain: digitalisimo-subscriptions\\n"', '']
    for key in sorted(entries):
        e = entries[key]
        out.append('#: ' + ' '.join(e['refs'][:6]))
        if e['context']:
            out.append(f'msgctxt "{po_escape(e["context"])}"')
        out.append(f'msgid "{po_escape(e["msgid"])}"')
        if e['plural']:
            out += [f'msgid_plural "{po_escape(e["plural"])}"', 'msgstr[0] ""', 'msgstr[1] ""']
        else:
            out.append('msgstr ""')
        out.append('')
    os.makedirs(os.path.dirname(path), exist_ok=True)
    open(path, 'w', encoding='utf-8').write('\n'.join(out))


def write_mo(messages, path):
    """messages: {clave: texto} (clave con contexto y plurales separados por \\0, como espera gettext)."""
    keys = sorted(messages)
    ids = b''
    strs = b''
    offsets = []
    for k in keys:
        kb, vb = k.encode('utf-8'), messages[k].encode('utf-8')
        offsets.append((len(ids), len(kb), len(strs), len(vb)))
        ids += kb + b'\0'
        strs += vb + b'\0'
    n = len(keys)
    keystart = 7 * 4 + 16 * n
    valuestart = keystart + len(ids)
    koffsets, voffsets = [], []
    for o1, l1, o2, l2 in offsets:
        koffsets += [l1, o1 + keystart]
        voffsets += [l2, o2 + valuestart]
    data = struct.pack('Iiiiiii', 0x950412de, 0, n, 7 * 4, 7 * 4 + n * 8, 0, 0)
    data += struct.pack('%di' % len(koffsets), *koffsets) + struct.pack('%di' % len(voffsets), *voffsets) + ids + strs
    open(path, 'wb').write(data)


def build(locale):
    entries = extract()
    translations = json.load(open(os.path.join(HERE, f'{locale}.json'), encoding='utf-8'))
    header = 'Content-Type: text/plain; charset=UTF-8\nPlural-Forms: nplurals=2; plural=(n != 1);\nLanguage: ' + locale + '\nX-Domain: digitalisimo-subscriptions\n'
    mo = {'': header}
    po = ['# DIGITALÍSIMO Suscripciones · ' + locale + ' (revisada a mano).', 'msgid ""', 'msgstr ""'] + [f'"{po_escape(line)}\\n"' for line in header.strip().split('\n')] + ['']
    js = {}
    js_sources = {'assets/digitalisimo/blocks.js'}
    done = 0
    for key in sorted(entries):
        e = entries[key]
        t = translations.get(key)
        if t is None:
            continue
        done += 1
        forms = t if isinstance(t, list) else [t]
        mo_key = (e['context'] + '\x04' if e['context'] else '') + e['msgid'] + ('\0' + e['plural'] if e['plural'] else '')
        mo[mo_key] = '\0'.join(forms if e['plural'] else forms[:1])
        if e['context']:
            po.append(f'msgctxt "{po_escape(e["context"])}"')
        po.append(f'msgid "{po_escape(e["msgid"])}"')
        if e['plural']:
            po.append(f'msgid_plural "{po_escape(e["plural"])}"')
            for i, f in enumerate((forms + forms)[:2]):
                po.append(f'msgstr[{i}] "{po_escape(f)}"')
        else:
            po.append(f'msgstr "{po_escape(forms[0])}"')
        po.append('')
        if any(ref.split(':')[0] in js_sources for ref in e['refs']):
            js[key] = forms if e['plural'] else forms[:1]
    lang = os.path.join(PLUGIN, 'languages')
    os.makedirs(lang, exist_ok=True)
    open(os.path.join(lang, f'{DOMAIN}-{locale}.po'), 'w', encoding='utf-8').write('\n'.join(po))
    write_mo(mo, os.path.join(lang, f'{DOMAIN}-{locale}.mo'))
    for source in js_sources:
        jed = {'translation-revision-date': '2026-11-30', 'generator': 'DIGITALÍSIMO', 'source': HOST_PREFIX + source, 'domain': 'messages',
               'locale_data': {'messages': {'': {'domain': 'messages', 'lang': locale, 'plural-forms': 'nplurals=2; plural=(n != 1);'}, **js}}}
        name = f'{DOMAIN}-{locale}-{hashlib.md5((HOST_PREFIX + source).encode()).hexdigest()}.json'
        open(os.path.join(lang, name), 'w', encoding='utf-8').write(json.dumps(jed, ensure_ascii=False, separators=(',', ':')))
    print(f'{locale}: {done} de {len(entries)} cadenas traducidas.')


def main():
    mode = sys.argv[1] if len(sys.argv) > 1 else 'pot'
    if mode == 'pot':
        entries = extract()
        write_pot(entries, os.path.join(PLUGIN, 'languages', f'{DOMAIN}.pot'))
        print(f'{len(entries)} cadenas en languages/{DOMAIN}.pot')
    elif mode == 'build':
        build(sys.argv[2])
    elif mode == 'missing':
        entries = extract()
        translations = json.load(open(os.path.join(HERE, f'{sys.argv[2]}.json'), encoding='utf-8')) if os.path.exists(os.path.join(HERE, f'{sys.argv[2]}.json')) else {}
        missing = {k: ({'plural': e['plural']} if e['plural'] else '') for k, e in entries.items() if k not in translations}
        json.dump(missing, sys.stdout, ensure_ascii=False, indent=1)


if __name__ == '__main__':
    main()
