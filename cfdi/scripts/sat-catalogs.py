#!/usr/bin/env python3
"""Genera cfdi/data/sat-catalogs.php desde el catálogo oficial CFDI 4.0 del SAT.

Uso: python3 -I cfdi/scripts/sat-catalogs.py <catCFDI_V_4_AAAAMMDD.xls> [salida.php]

El archivo se descarga gratis del Anexo 20 del SAT
(http://omawww.sat.gob.mx/tramitesyservicios/Paginas/anexo_20.htm) y no se versiona. Necesita xlrd 2.x. Toma:
- c_RegimenFiscal: clave, descripción, si aplica a persona física y a moral (sólo los vigentes);
- c_UsoCFDI: clave, descripción, física, moral y los regímenes del receptor con los que se permite (sólo los vigentes);
- c_CodigoPostal (partes 1 y 2): los códigos vigentes, como un mapa de 100 000 bits en base64 (12 500 bytes).
Sólo entra lo vigente el día en que se genera; la fuente y su sha256 quedan en la cabecera del PHP.
"""
import base64, datetime, hashlib, os, sys
import xlrd

src = sys.argv[1]
out = sys.argv[2] if len(sys.argv) > 2 else os.path.join(os.path.dirname(__file__), '..', 'data', 'sat-catalogs.php')
book = xlrd.open_workbook(src, on_demand=True)

def excel_date(value):
    if value in ('', None):
        return ''
    return (datetime.date(1899, 12, 30) + datetime.timedelta(days=int(value))).isoformat()

def yes(value):
    return str(value).strip().lower() in ('sí', 'si')

def code(value):
    if isinstance(value, float):
        return str(int(value))
    return str(value).strip()

today = datetime.date.today().isoformat()

regimes = {}
sheet = book.sheet_by_name('c_RegimenFiscal')
for r in range(6, sheet.nrows):
    key = code(sheet.cell_value(r, 0))
    if not key.isdigit():
        continue
    end = excel_date(sheet.cell_value(r, 5))
    if end and end < today:
        continue
    regimes[key] = (sheet.cell_value(r, 1).strip(), yes(sheet.cell_value(r, 2)), yes(sheet.cell_value(r, 3)))
book.unload_sheet('c_RegimenFiscal')

uses = {}
sheet = book.sheet_by_name('c_UsoCFDI')
for r in range(6, sheet.nrows):
    key = code(sheet.cell_value(r, 0))
    if not key or not key[0].isalpha():
        continue
    end = excel_date(sheet.cell_value(r, 5))
    if end and end < today:
        continue
    allowed = [code(x) for x in str(sheet.cell_value(r, 6)).replace('.0', '').replace(' ', '').split(',') if x.strip()]
    uses[key] = (' '.join(sheet.cell_value(r, 1).split()).rstrip('.'), yes(sheet.cell_value(r, 2)), yes(sheet.cell_value(r, 3)), allowed)
book.unload_sheet('c_UsoCFDI')

bits = bytearray(12500)
count = 0
revision = ''
for name in ('c_CodigoPostal_Parte_1', 'c_CodigoPostal_Parte_2'):
    sheet = book.sheet_by_name(name)
    revision = revision or 'versión %s, revisión %s, publicada %s' % (code(sheet.cell_value(2, 1)), code(sheet.cell_value(2, 2)), excel_date(sheet.cell_value(2, 3)))
    for r in range(7, sheet.nrows):
        cp = code(sheet.cell_value(r, 0))
        if len(cp) != 5 or not cp.isdigit():
            continue
        end = excel_date(sheet.cell_value(r, 6))
        if end and end < today:
            continue
        n = int(cp)
        if not bits[n // 8] & (1 << (n % 8)):
            bits[n // 8] |= 1 << (n % 8)
            count += 1
    book.unload_sheet(name)

digest = hashlib.sha256(open(src, 'rb').read()).hexdigest()

def php(value):
    return "'" + value.replace('\\', '\\\\').replace("'", "\\'") + "'"

lines = ['<?php', '/**',
         ' * Catálogos del SAT para CFDI 4.0 (datos públicos y gratuitos del Anexo 20), generados por',
         ' * scripts/store-sat-catalogs.py. No se edita a mano.',
         ' *',
         ' * Fuente: %s (sha256 %s).' % (os.path.basename(src), digest),
         ' * c_CodigoPostal: %s; %d códigos vigentes.' % (revision, count),
         ' */',
         "defined( 'ABSPATH' ) || exit;", '', 'return array(',
         "\t'source'   => %s," % php(os.path.basename(src)),
         "\t'sha256'   => %s," % php(digest),
         "\t'postal_revision' => %s," % php(revision),
         "\t'postal_count' => %d," % count,
         "\t'regimes'  => array("]
for key in sorted(regimes):
    desc, fisica, moral = regimes[key]
    lines.append("\t\t%s => array( %s, %s, %s )," % (php(key), php(desc), 'true' if fisica else 'false', 'true' if moral else 'false'))
lines.append("\t),")
lines.append("\t'uses'     => array(")
order = sorted(uses, key=lambda k: ({'G': 0, 'I': 1, 'D': 2, 'S': 3, 'C': 4}.get(k[0], 5), k))
for key in order:
    desc, fisica, moral, allowed = uses[key]
    lines.append("\t\t%s => array( %s, %s, %s, array( %s ) )," % (php(key), php(desc), 'true' if fisica else 'false', 'true' if moral else 'false', ', '.join(php(a) for a in allowed)))
lines.append("\t),")
encoded = base64.b64encode(bytes(bits)).decode('ascii')
lines.append("\t'postal_bits' => '%s'," % encoded)
lines.append(');')
os.makedirs(os.path.dirname(os.path.abspath(out)), exist_ok=True)
with open(out, 'w', encoding='utf-8') as handle:
    handle.write('\n'.join(lines) + '\n')
print('Catálogos: %d regímenes, %d usos, %d códigos postales → %s' % (len(regimes), len(uses), count, out))
