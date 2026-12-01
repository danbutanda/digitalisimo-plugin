#!/usr/bin/env bash
# Importa WooCommerce Subscriptions 9.4.2 (GPL v3) en digitalisimo-store/modules/subscriptions/ (el módulo «Suscripciones»
# de DIGITALÍSIMO Tienda) de forma reproducible
# (docs/SUSCRIPCIONES.md, fase 1). El ZIP original vive en reference/ (ignorado por git) y nunca se sube.
#
#   bash scripts/subscriptions-import.sh [--zip <ruta>] [import|refresh|check]
#
#   import   (por omisión) descomprime el ZIP en una carpeta temporal, quita lo de la sección 2 del diseño, aplica los
#            cambios mecánicos (espacio de nombres, dominio de texto, constantes de Jetpack, aviso de modificación),
#            aplica scripts/subscriptions-import/digitalisimo.patch (los cambios a mano), regenera el mapa de clases y
#            sincroniza el árbol derivado con el módulo sin tocar los archivos propios.
#   refresh  vuelve a escribir digitalisimo.patch a partir de lo que hay hoy en el módulo (para
#            guardar los cambios a mano hechos directamente en el árbol).
#   check    comprueba que import daría exactamente el árbol actual (sale 1 si no).
#
# Para traer una versión nueva de WCS: subir su ZIP a reference/, correr import con --zip, resolver los rechazos del
# parche a mano, refresh y anotar en DIGITALISIMO_CHANGES.md.
set -euo pipefail
root_dir="$(cd "$(dirname "$0")/.." && pwd)"
zip="${SUBSCRIPTIONS_ZIP:-}"
mode=import
while (( $# )); do
  case "$1" in
    --zip) zip="$2"; shift 2 ;;
    import|refresh|check) mode="$1"; shift ;;
    *) echo "Argumento desconocido: $1" >&2; exit 2 ;;
  esac
done
if [[ -z "$zip" ]]; then
  for candidate in "$root_dir/reference/woocommerce-subscriptions.zip" "$(git -C "$root_dir" rev-parse --path-format=absolute --git-common-dir 2>/dev/null | sed 's#/\.git$##')/reference/woocommerce-subscriptions.zip"; do
    [[ -f "$candidate" ]] && { zip="$candidate"; break; }
  done
fi
[[ -f "$zip" ]] || { echo "No encuentro el ZIP de WooCommerce Subscriptions (reference/woocommerce-subscriptions.zip o --zip)." >&2; exit 2; }
# La carpeta temporal va donde diga TMPDIR (el /tmp del servidor es memoria).
exec python3 -I "$root_dir/scripts/subscriptions-import/import.py" "$mode" "$zip" "$root_dir"
