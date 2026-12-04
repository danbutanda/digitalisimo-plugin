#!/usr/bin/env bash
set -euo pipefail

base="$1"
head="$2"
if [[ "$base" =~ ^0+$ ]]; then
  base="$(git rev-list --max-parents=0 "$head" | head -1)"
fi

git diff --name-only -z "$base" "$head" | while IFS= read -r -d '' path; do
  case "$path" in
    digitalisimo-seo/*) echo digitalisimo-seo ;;
    digitalisimo-ia-tools/*) echo digitalisimo-ia-tools ;;
    digitalisimo-hosting/*) echo digitalisimo-hosting ;;
    digitalisimo-backups/*) echo digitalisimo-backups ;;
    digitalisimo-tools/*) echo digitalisimo-tools ;;
    digitalisimo-elements/*) echo digitalisimo-elements ;;
    digitalisimo-migration/*) echo digitalisimo-migration ;;
    digitalisimo-store/*) echo digitalisimo-store ;;
    digitalisimo-security/*) echo digitalisimo-security ;;
    digitalisimo-theme/*) echo digitalisimo-theme ;;
  esac
done | sort -u
