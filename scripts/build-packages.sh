#!/usr/bin/env bash
set -euo pipefail

root_dir="$(cd "$(dirname "$0")/.." && pwd)"
output_dir="${1:-$root_dir/dist}"
mkdir -p "$output_dir"
# Ruta absoluta: algunos paquetes se arman desde una copia temporal con la carpeta del sitio (cd), y una salida
# relativa como `dist` dejaría de encontrarse.
output_dir="$(cd "$output_dir" && pwd)"

# Guarda del tema: un tema clásico mínimo con su árbol propio, sin JavaScript, sin plantillas de bloques ni de
# WooCommerce, sin «Template:» (nunca es un tema hijo) y sin dominios de los productos de origen
# (tests/playground/brand-audit/vendors.json, «hosts» y «future»). Si algo falla, borra el ZIP.
check_theme_package() {
  local archive="$1"
  local problems='' entries name rel required style vendor_re unpacked hits
  entries="$(unzip -Z1 "$archive")"
  for required in style.css functions.php index.php header.php footer.php sidebar.php comments.php theme.json screenshot.png license.txt inc/class-updater.php inc/switch.php inc/child.php inc/hello-compat.php inc/hello-compat-functions.php assets/css/base.css; do
    grep -qxF "digitalisimo-theme/$required" <<<"$entries" || problems+="falta digitalisimo-theme/$required"$'\n'
  done
  while IFS= read -r name; do
    [[ -n "$name" ]] || continue
    rel="${name#digitalisimo-theme/}"
    if [[ "$name" != digitalisimo-theme/* ]]; then problems+="fuera de la carpeta del tema: $name"$'\n'; continue; fi
    if [[ "/$rel" =~ /(woocommerce|templates|parts|block-templates|block-template-parts)(/|$) ]]; then problems+="carpeta de plantillas prohibida: $name"$'\n'; fi
    [[ "$name" == */ ]] && continue
    if [[ "$rel" == *.js ]]; then problems+="JavaScript prohibido: $name"$'\n'; fi
    if [[ "$rel" =~ (^|/)sidebar-[^/]*\.php$ ]]; then problems+="barra lateral prohibida: $name"$'\n'; fi
    if [[ "$rel" != */* && "$rel" == *.php && ! "$rel" =~ ^(index|header|footer|comments|functions|sidebar)\.php$ ]]; then problems+="PHP prohibido en la raíz: $name"$'\n'; fi
  done <<<"$entries"
  style="$(unzip -p "$archive" digitalisimo-theme/style.css 2>/dev/null || true)"
  if grep -qE '^[[:space:]]*\*?[[:space:]]*Template:' <<<"$style"; then problems+='style.css declara «Template:»: el tema no puede ser hijo de otro'$'\n'; fi
  vendor_re="$(python3 -c 'import json,sys; v=json.load(open(sys.argv[1], encoding="utf-8")); print("|".join(h.replace(".", "\\.") for h in v["hosts"] + v.get("future", [])))' "$root_dir/tests/playground/brand-audit/vendors.json")"
  test -n "$vendor_re"
  unpacked="$(mktemp -d)"
  unzip -q "$archive" -d "$unpacked"
  hits="$(cd "$unpacked" && LC_ALL=C grep -rlaiE "(^|[^a-z0-9-])([a-z0-9-]+\.)*($vendor_re)([^a-z0-9-]|$)" . || true)"
  rm -rf "$unpacked"
  if [[ -n "$hits" ]]; then problems+="dominio de un producto de origen en: ${hits//$'\n'/, }"$'\n'; fi
  if [[ -n "$problems" ]]; then
    echo "BUILD ABORTED: $archive no cumple la guarda del tema" >&2
    printf '%s' "$problems" >&2
    rm -f "$archive"
    return 1
  fi
  echo 'THEME PACKAGE CHECK: PASS' >&2
}

# Instalador de DIGITALÍSIMO Elements: un ZIP sin versión en el nombre (digitalisimo-elements-installer.zip), para el
# enlace permanente releases/latest/download/… de cada Release. No es uno de los nueve plugins: no entra en la lista
# por defecto (sólo con su slug), ni en el índice ni en verify-release como paquete versionado. Su guarda exige la
# carpeta y el archivo principal, nada fuera de la carpeta, menos de 1 MiB y ningún dominio de un producto de origen
# (tests/playground/brand-audit/vendors.json); si algo falla, borra el ZIP.
build_installer() {
  local folder='digitalisimo-elements-installer'
  local main_file='digitalisimo-elements-installer.php'
  local archive="$output_dir/$folder.zip"
  local problems='' entries size vendor_re hits
  rm -f "$archive"
  ( cd "$root_dir" && zip -rq "$archive" "$folder" -x '*/.DS_Store' )
  unzip -t "$archive" >/dev/null
  entries="$(unzip -Z1 "$archive")"
  grep -qxF "$folder/$main_file" <<<"$entries" || problems+="falta $folder/$main_file"$'\n'
  hits="$(grep -vE "^$folder/" <<<"$entries" || true)"
  [[ -z "$hits" ]] || problems+="fuera de $folder/: ${hits//$'\n'/, }"$'\n'
  size="$(wc -c <"$archive" | tr -d '[:space:]')"
  (( size < 1048576 )) || problems+="pesa $size bytes: debe quedar por debajo de 1 MiB"$'\n'
  vendor_re="$(python3 -c 'import json,sys; v=json.load(open(sys.argv[1], encoding="utf-8")); print("|".join(h.replace(".", "\\.") for h in v["hosts"] + v.get("future", [])))' "$root_dir/tests/playground/brand-audit/vendors.json")"
  test -n "$vendor_re"
  hits="$(unzip -p "$archive" | LC_ALL=C grep -aoiE "(^|[^a-z0-9-])([a-z0-9-]+\.)*($vendor_re)([^a-z0-9-]|$)" | head -5 || true)"
  [[ -z "$hits" ]] || problems+="dominio de un producto de origen: ${hits//$'\n'/, }"$'\n'
  if [[ -n "$problems" ]]; then
    echo "BUILD ABORTED: $archive no cumple la guarda del instalador" >&2
    printf '%s' "$problems" >&2
    rm -f "$archive"
    return 1
  fi
  echo "INSTALLER PACKAGE CHECK: PASS ($size bytes)" >&2
  echo "$archive"
}

# Cero rastro (pedido del dueño del 2026-12-03): ningún .md ni .txt queda servible por URL en el ZIP. Cada uno pasa a
# <nombre>.php con `<?php __halt_compiler();` delante, como hace la marca propia de Elements con el núcleo: pedido por URL
# no devuelve nada, PHP no lee el texto que sigue (un `<?php` de ejemplo en un README o un `<?xml` en un changelog con
# short_open_tag daban error fatal con el `<?php exit; ?>` de antes; tests/validate-suite.mjs pasa `php -l` a todos) y
# el texto (avisos de licencia, créditos, cambios) sigue en el paquete. Se quedan como están los de
# «documentos_que_quedan» de tests/brand-zero-trace.json (rutas o globs: los que el plugin o el núcleo leen, o la guarda
# del tema exige). El núcleo incluido (elementor/) también entra desde el 2026-12-09 (fase 1 de «eliminar todo rastro»):
# su readme.txt, changelog.txt, license.txt… respondían 200 por URL. El árbol del repositorio no cambia (su huella se
# comprueba antes de empaquetar) y el ZIP lleva el mismo número de archivos del núcleo; la GPL se cumple igual, porque el
# texto de cada licencia sigue en el paquete, sólo que no se sirve por URL. En el tema, que no admite más PHP, se quitan.
# En el paquete transformado (versión B, motor/) marca-empaquetar.mjs sólo trata los documentos que dicen «elementor»;
# los demás del núcleo (motor/license.txt, los README y LICENSE.md del vendor del MCP…) pasan aquí a .php como los de
# elementor/ en el paquete de siempre, y la huella (marca/arbol.php) se vuelve a escribir después.
docs_to_php() {
  local archive="$1" directory="$2" folder="$3" keep list stage entry
  # Cada ruta de «documentos_que_quedan» del paquete como expresión regular anclada (`*` no cruza carpetas, `**` sí).
  keep="$(python3 -c '
import json, re, sys
c = json.load(open(sys.argv[1], encoding="utf-8")); d, f = sys.argv[2], sys.argv[3]
def ere(glob):
    out, i = "", 0
    while i < len(glob):
        if glob.startswith("**", i): out += ".*"; i += 2
        elif glob[i] == "*": out += "[^/]*"; i += 1
        else: out += re.sub(r"([.+?^$(){}|\[\]\\])", r"\\\1", glob[i]); i += 1
    return "^" + out + "$"
print("\n".join(ere(f + e["ruta"][len(d):]) for e in c.get("documentos_que_quedan", []) if e["ruta"].startswith(d + "/")))
' "$root_dir/tests/brand-zero-trace.json" "$directory" "$folder")"
  list="$(unzip -Z1 "$archive" | LC_ALL=C grep -iE '\.(md|markdown|txt)$' | LC_ALL=C grep -vE -f <(printf '%s\n' "${keep:-^//nada//$}") || true)"
  [[ -n "$list" ]] || return 0
  if [[ "$directory" == 'digitalisimo-theme' ]]; then
    # El tema no admite más PHP en su raíz (guarda del tema): su readme.txt sólo describe el tema y la licencia sigue
    # en license.txt, así que sale del ZIP sin copia.
    printf '%s\n' "$list" | zip -dq "$archive" -@
    echo "DOCS OUT: $(wc -l <<<"$list") en $(basename "$archive")" >&2
    return 0
  fi
  stage="$(mktemp -d)"
  while IFS= read -r entry; do
    mkdir -p "$stage/$(dirname "$entry")"
    { printf '<?php __halt_compiler();\n'; unzip -p "$archive" "$entry"; } > "$stage/$entry.php"
  done <<<"$list"
  printf '%s\n' "$list" | zip -dq "$archive" -@
  ( cd "$stage" && printf '%s\n' "$list" | sed 's/$/.php/' | zip -q "$archive" -@ )
  rm -rf "$stage"
  echo "DOCS TO PHP: $(wc -l <<<"$list") en $(basename "$archive")" >&2
}

# Cero rastro (docs/MARCA_PROPIA.md, fase 2): los JSON propios de Elements que sólo lee PHP (el manifiesto del núcleo
# incluido, las reglas y el vocabulario de la marca, las plantillas del kit de ventas) dicen «elementor» y se servían
# tal cual por URL con la marca apagada. Salen como `<nombre>.json.php` con `<?php __halt_compiler();` en la primera
# línea, como los documentos: pedidos por URL no devuelven nada en ningún servidor (Apache, nginx, LiteSpeed) y el
# verificador de la Release los acepta igual que los .md (el mismo contenido tras esa línea). Sus lectores aceptan las
# dos formas (`Digitalisimo_Elements_Core::read_json()`, `Transform::read_json()`, `Sales\Catalog::read()`). En el
# paquete transformado el manifiesto, las reglas y el vocabulario ya salen como PHP (scripts/marca-empaquetar.mjs).
ELEMENTS_JSON_TO_PHP=(elementor/digitalisimo-core.json marca/reglas.json marca/vocabulario.json)
json_to_php() {
  local archive="$1" folder="$2" list='' entry stage entries
  entries="$(unzip -Z1 "$archive")"
  for entry in "${ELEMENTS_JSON_TO_PHP[@]}"; do
    if grep -qxF "$folder/$entry" <<<"$entries"; then list+="$folder/$entry"$'\n'; fi
  done
  # Las plantillas del kit de ventas (y su manifiesto): sólo las lee `Sales\Catalog::read()`.
  list+="$(LC_ALL=C grep -E "^$folder/modules/digitalisimo-sales/templates/.+\.json$" <<<"$entries" || true)"$'\n'
  list="$(LC_ALL=C grep -v '^$' <<<"$list" || true)"
  list="${list%$'\n'}"
  [[ -n "$list" ]] || return 0
  stage="$(mktemp -d)"
  while IFS= read -r entry; do
    mkdir -p "$stage/$(dirname "$entry")"
    { printf '<?php __halt_compiler();\n'; unzip -p "$archive" "$entry"; } > "$stage/$entry.php"
  done <<<"$list"
  printf '%s\n' "$list" | zip -dq "$archive" -@
  ( cd "$stage" && printf '%s\n' "$list" | sed 's/$/.php/' | zip -q "$archive" -@ )
  rm -rf "$stage"
  echo "JSON TO PHP: $(wc -l <<<"$list") en $(basename "$archive")" >&2
}

# build_package <carpeta del repositorio> <archivo principal> <prefijo del ZIP> [carpeta dentro del ZIP]
# La carpeta dentro del ZIP es la que reciben los sitios (wp-content/plugins/<carpeta>/<archivo principal>) y no puede
# cambiar sin desactivar el plugin instalado; la del repositorio puede llamarse distinto (IA Tools vive en
# digitalisimo-ia-tools/ y se instala como digitalisimo.chatbot/). Ver la tabla de README.md.
build_package() {
  local directory="$1"
  local main_file="$2"
  local prefix="$3"
  local folder="${4:-$1}"
  local version
  version="$(sed -n 's/^ \* Version: \(.*\)$/\1/p' "$root_dir/$directory/$main_file" | head -1 | tr -d '[:space:]')"
  test -n "$version"
  local archive="$output_dir/$prefix-$version.zip"
  local exclude=('*/.DS_Store')
  if [[ "$directory" == 'digitalisimo-elements' ]]; then
    # The local Element Pack copy is research material, never plugin runtime code.
    exclude+=( 'digitalisimo-elements/bdthemes-element-pack' 'digitalisimo-elements/bdthemes-element-pack/*' )
  fi
  if [[ "$directory" == 'digitalisimo-elements' ]]; then
    # El núcleo de Elementor incluido sale tal cual de wordpress.org: otros plugins copian archivos en la carpeta
    # de Elementor (y en un sitio de pruebas esa carpeta es ésta), así que su huella debe ser la del manifiesto.
    local expected actual
    expected="$(python3 -c 'import json,sys; m=json.load(open(sys.argv[1])); print(m["files"], m["tree_sha256"])' "$root_dir/$directory/elementor/digitalisimo-core.json")"
    actual="$(python3 "$root_dir/scripts/elementor-core-tree.py" "$root_dir/$directory/elementor" | python3 -c 'import json,sys; m=json.load(sys.stdin); print(m["files"], m["tree_sha256"])')"
    if [[ "$expected" != "$actual" ]]; then
      echo "BUILD ABORTED: digitalisimo-elements/elementor no coincide con su manifiesto ($actual frente a $expected)" >&2
      git -C "$root_dir" status --short --untracked-files=all --ignored -- "$directory/elementor" 2>/dev/null | head -20 >&2 || true
      return 1
    fi
    echo 'BUNDLED CORE CHECK: PASS' >&2
  fi
  if [[ "$directory" == 'digitalisimo-elements' && "${MARCA_PAQUETE:-0}" == 1 ]]; then
    # Marca propia (docs/MARCA_PROPIA.md, opción A): tras verificar la huella del núcleo original, una copia se
    # transforma (motor/, copias renombradas y transformadas, originales en marca/originales.php, huella del árbol
    # transformado). Desde la versión B (release.yml, 2026-12-14) la Release lo publica aparte del de siempre, como
    # digitalisimo-elements-b-<versión>.zip; sin la variable sale el ZIP de siempre, la entrada principal del índice.
    local stage
    stage="$(mktemp -d)"
    cp -a "$root_dir/$directory" "$stage/$folder"
    rm -rf "$stage/$folder/bdthemes-element-pack"
    node "$root_dir/scripts/marca-empaquetar.mjs" "$stage/$folder" >&2 || { rm -rf "$stage"; echo 'BUILD ABORTED: marca-empaquetar falló' >&2; return 1; }
    ( cd "$stage" && zip -FSrq "$archive" "$folder" -x "${exclude[@]}" )
    rm -rf "$stage"
  elif [[ "$folder" == "$directory" ]]; then
    ( cd "$root_dir" && zip -FSrq "$archive" "$directory" -x "${exclude[@]}" )
  else
    local stage
    stage="$(mktemp -d)"
    cp -a "$root_dir/$directory" "$stage/$folder"
    ( cd "$stage" && zip -FSrq "$archive" "$folder" -x "${exclude[@]}" )
    rm -rf "$stage"
  fi
  docs_to_php "$archive" "$directory" "$folder"
  if [[ "$directory" == 'digitalisimo-elements' ]]; then json_to_php "$archive" "$folder"; fi
  if [[ "$directory" == 'digitalisimo-elements' && "${MARCA_PAQUETE:-0}" == 1 ]]; then
    # La huella del árbol (marca/arbol.php, «Salud del sitio») se escribe otra vez con el ZIP terminado: docs_to_php y
    # json_to_php cambian rutas después de marca-empaquetar.mjs, y una huella vieja deja a cada sitio en «crítico».
    local unpacked
    unpacked="$(mktemp -d)"
    unzip -q "$archive" -d "$unpacked"
    node "$root_dir/scripts/marca-arbol.mjs" --escribir "$unpacked/$folder" >&2 || { rm -rf "$unpacked"; rm -f "$archive"; echo 'BUILD ABORTED: marca-arbol falló' >&2; return 1; }
    ( cd "$unpacked" && zip -q "$archive" "$folder/marca/arbol.php" )
    rm -rf "$unpacked"
    node "$root_dir/scripts/marca-arbol.mjs" --zip "$archive" >&2 || { rm -f "$archive"; echo 'BUILD ABORTED: marca/arbol.php no coincide con el ZIP' >&2; return 1; }
  fi
  unzip -t "$archive" >/dev/null
  if ! unzip -Z1 "$archive" | grep -xF "$folder/$main_file" >/dev/null; then
    echo "BUILD ABORTED: $archive no contiene $folder/$main_file" >&2
    rm -f "$archive"
    return 1
  fi
  if [[ "$directory" == 'digitalisimo-theme' ]]; then
    check_theme_package "$archive" || return 1
  fi
  if [[ "$directory" == 'digitalisimo-elements' ]]; then
    local leaked
    leaked="$(unzip -Z1 "$archive" | LC_ALL=C grep -Ei '(^|/)(bdthemes-element-pack|element-pack-pro)(/|$)|bdthemes' || true)"
    if [[ -n "$leaked" ]]; then
      echo "BUILD ABORTED: Element Pack reference leaked into $archive" >&2
      echo "$leaked" >&2
      rm -f "$archive"
      return 1
    fi
    echo 'REFERENCE LEAK CHECK: PASS' >&2
    # El núcleo no nombra ni contiene nada de Element Pack ni de Prime Slider: su compatibilidad vive en DIGITALÍSIMO
    # Migración.
    local mentions
    mentions="$(unzip -p "$archive" | LC_ALL=C grep -aoiE 'bdthemes|element[ _-]?pack|elementpack|prime[ _-]?slider|primeslider|(^|[^a-z0-9_-])bdt[-_][a-z]|(^|[^a-z0-9_])ep_[a-z]' | sort | uniq -c | head -20 || true)"
    if [[ -n "$mentions" ]]; then
      echo "BUILD ABORTED: $archive menciona Element Pack o Prime Slider" >&2
      echo "$mentions" >&2
      rm -f "$archive"
      return 1
    fi
    echo 'LEGACY MENTION CHECK: PASS' >&2
  fi
  echo "$archive"
}

packages=("${@:2}")
if (( ${#packages[@]} == 0 )); then
  packages=(digitalisimo-seo digitalisimo-ia-tools digitalisimo-hosting digitalisimo-backups digitalisimo-tools digitalisimo-elements digitalisimo-migration digitalisimo-store digitalisimo-security digitalisimo-theme)
fi

for package in "${packages[@]}"; do
  case "$package" in
    digitalisimo-seo) build_package digitalisimo-seo digitalisimo-integrations.php "$package" ;;
    digitalisimo-ia-tools) build_package digitalisimo-ia-tools digitalisimo-chatbot.php "$package" digitalisimo.chatbot ;;
    digitalisimo-hosting) build_package digitalisimo-hosting digitalisimo-hosting.php "$package" ;;
    digitalisimo-backups) build_package digitalisimo-backups digitalisimo-backups.php "$package" ;;
    digitalisimo-tools) build_package digitalisimo-tools digitalisimo-tools.php "$package" ;;
    digitalisimo-elements) build_package digitalisimo-elements pro-elements.php "$package" ;;
    digitalisimo-migration) build_package digitalisimo-migration digitalisimo-migration.php "$package" ;;
    digitalisimo-store) build_package digitalisimo-store digitalisimo-store.php "$package" ;;
    digitalisimo-security) build_package digitalisimo-security digitalisimo-security.php "$package" ;;
    digitalisimo-theme) build_package digitalisimo-theme style.css "$package" ;;
    digitalisimo-elements-installer) build_installer ;;
    *) echo "Módulo desconocido: $package" >&2; exit 1 ;;
  esac
done
