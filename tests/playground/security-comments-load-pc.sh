#!/usr/bin/env bash
# Corre tests/playground/security-comments-load.sh en la PC de pruebas copiando sólo lo que usa (el plugin
# digitalisimo-security y los archivos de la prueba, ~1 MB) en lugar del repositorio entero (~190 MB): poco disco en la
# PC. Uso (desde el servidor): bash tests/playground/security-comments-load-pc.sh [COUNT=600000] [PHPV=8.2]
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
SLIM=/var/tmp/digi-wt/sec-load-slim
rm -rf "$SLIM"; mkdir -p "$SLIM/tests/playground"
cp -r "$ROOT/digitalisimo-security" "$SLIM/"
cp -r "$ROOT/tests/playground/security-comments-load" "$ROOT/tests/playground/security-comments-load.sh" "$ROOT/tests/playground/playground-cleanup.sh" "$SLIM/tests/playground/"
exec bash /var/tmp/digi-wt/pc-run.sh "$SLIM" -- env "${@:-COUNT=600000}" bash tests/playground/security-comments-load.sh
