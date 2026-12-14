#!/usr/bin/env bash
# Memoria del sitemap en un WordPress real (encargo de producción del 14-dic: /articulos.xml de un sitio de noticias con
# unas 23 000 entradas hechas con Elements agotaba 512 MB). Siembra DIGI_SEED entradas (2 500 por defecto) con 100 KB
# de _elementor_data cada una y mide el pico del código anterior (la clase de origin/main) y del nuevo; antes, en un
# sitio chico, compara la salida de cada mapa con la del código anterior.
# Uso: bash tests/playground/seo-sitemap-memory.sh   → $OUT/result.jsonl y $OUT/memory.jsonl (por defecto /var/tmp/digi-seo-sitemap-memory)
#      OLD_REF=<commit> para comparar con otro código anterior (por defecto origin/main).
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
export TMPDIR="${TMPDIR:-/tmp}"
. "$ROOT/tests/playground/playground-cleanup.sh"
trap playground_cleanup EXIT
OUT="${OUT:-/var/tmp/digi-seo-sitemap-memory}"
CLI="${PLAYGROUND_CLI:-npx --yes @wp-playground/cli@3.1.56}"
OLD_REF="${OLD_REF:-origin/main}"
SEED="${DIGI_SEED:-2500}"
STARTED="$(date +%s)"
rm -rf "$OUT" && mkdir -p "$OUT"
cp "$ROOT/tests/playground/seo-sitemap-memory/probe.php" "$OUT/"
git -C "$ROOT" show "$OLD_REF:digitalisimo-seo/includes/class-sitemap.php" \
  | sed 's/^class Digitalisimo_Integrations_Sitemap {/class Digitalisimo_Integrations_Sitemap_Old {/' > "$OUT/old-sitemap.php"
grep -q 'class Digitalisimo_Integrations_Sitemap_Old {' "$OUT/old-sitemap.php" || { echo "No se pudo preparar la clase anterior ($OLD_REF)."; exit 1; }

steps='{"steps":['
first=1
for step in setup small seed old new; do
  [ $first = 1 ] || steps="$steps,"
  first=0
  steps="$steps{\"step\":\"runPHP\",\"code\":\"<?php putenv('DIGI_STEP=$step'); putenv('DIGI_SEED=$SEED'); require '/wordpress/wp-content/probe/probe.php';\"}"
done
echo "$steps]}" > "$OUT/blueprint.json"
$CLI run-blueprint --site-url=http://playground.test --blueprint="$OUT/blueprint.json" \
  --mount="$ROOT/digitalisimo-seo:/wordpress/wp-content/plugins/digitalisimo-seo" \
  --mount="$OUT:/wordpress/wp-content/probe" > "$OUT/blueprint.log" 2>&1 || { tail -30 "$OUT/blueprint.log"; [ -s "$OUT/fatal.log" ] && cat "$OUT/fatal.log"; exit 1; }
status=0
touch "$OUT/result.jsonl" "$OUT/memory.jsonl"
fails=$(grep -c '"ok":false' "$OUT/result.jsonl" || true)
total=$(wc -l < "$OUT/result.jsonl")
grep '"ok":false' "$OUT/result.jsonl" || true
echo "Memoria:"; cat "$OUT/memory.jsonl"
if [ -s "$OUT/fatal.log" ]; then echo "Avisos o errores de PHP:"; cat "$OUT/fatal.log"; status=1; fi
[ "$fails" = 0 ] || status=1
[ "$total" -ge 18 ] || { echo "Muy pocas comprobaciones ($total): algún paso no llegó al final."; status=1; }
echo "Comprobaciones: $total, fallidas: $fails · Duración: $(( $(date +%s) - STARTED )) s"
exit $status
