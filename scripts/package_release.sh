#!/usr/bin/env bash
# Build a clean upload bundle for shared hosting / subdomain deployment.
#
# Usage:
#   bash scripts/package_release.sh [git-ref]
#
# Output: dist/school-crm-<timestamp>.zip
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"

REF="${1:-HEAD}"
OUT_DIR="${OUT_DIR:-$ROOT/dist}"

if ! git rev-parse --verify "$REF" >/dev/null 2>&1; then
  echo "Unknown git ref: $REF" >&2
  exit 1
fi

mkdir -p "$OUT_DIR"
STAMP="$(date +%Y%m%d-%H%M%S)"
OUT="$OUT_DIR/school-crm-$STAMP.zip"
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT

git archive --format=tar "$REF" | tar -x -C "$TMP"

# Remove development-only content; keep vendor, database, docs and installer.
rm -rf "$TMP/.github" "$TMP/.devcontainer" "$TMP/.vscode" "$TMP/demo" \
       "$TMP/Screenshots" "$TMP/backend" "$TMP/tests" "$TMP/dist" \
       "$TMP/releases" "$TMP/School-CRM.wiki" "$TMP/logs"
rm -f "$TMP/.deepsource.toml" "$TMP/.gitignore" "$TMP/CONTRIBUTING.md" \
      "$TMP/CODE_OF_CONDUCT.md" "$TMP/CONTRIBUTORS.md" \
      "$TMP/.env" "$TMP/.install.lock" "$TMP/error.log" \
      "$TMP/pom.xml" "$TMP/php.ini"

# Embed installed-version metadata so the built-in updater can compare against GitHub.
COMMIT="$(git rev-parse "$REF")"
COMMIT_DATE="$(git show -s --format=%cI "$REF")"
COMMIT_SUBJECT="$(git show -s --format=%s "$REF" | tr '\n' ' ')"
BUILT_AT="$(date -u +%Y-%m-%dT%H:%M:%SZ)"
mkdir -p "$TMP/includes"
{
  printf '%s\n' "$COMMIT"
  printf '%s\n' "$COMMIT_DATE"
  printf '%s\n' "$COMMIT_SUBJECT"
  printf '%s\n' "$BUILT_AT"
} > "$TMP/includes/build-info.txt"
( cd "$TMP" && find . -type f ! -path './includes/build-info.txt' ! -path './includes/build-manifest.txt' -print \
    | sed 's#^\./##' | LC_ALL=C sort > includes/build-manifest.txt )

( cd "$TMP" && zip -r -q "$OUT" . )

echo "Release bundle created:"
echo "  $OUT"
echo "  Size: $(du -h "$OUT" | cut -f1)"
echo ""
echo "Upload and extract it into your subdomain document root, then open:"
echo "  https://your-subdomain/install.php"
echo "The bundle keeps .env.example, README.md and DEPLOYMENT.md for reference."
