#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
BUILD_DIR="$(mktemp -d "${TMPDIR:-/tmp}/vedismm-drupal-package.XXXXXX")"
DIST_DIR="$ROOT/dist"
TARBALL="$DIST_DIR/vedismm-1.4.1.tar.gz"
trap 'rm -rf "$BUILD_DIR"' EXIT

required_files=(
  "vedismm.info.yml"
  "translations/vedismm.ru.po"
  "src/Service/DrupalTransport.php"
  "src/Service/VediSMMGatewayFactory.php"
  "docs/en/guide.md"
  "docs/ru/guide.md"
  "marketplace/en/listing.md"
  "marketplace/ru/listing.md"
  "docker-compose.yml"
  "tests/fake-api/router.php"
  "tests/smoke.sh"
  ".github/workflows/ci.yml"
)

fail() {
  printf 'package check failed: %s\n' "$1" >&2
  exit 1
}

for file in "${required_files[@]}"; do
  [[ -f "$ROOT/$file" ]] || fail "missing $file"
done

grep -q 'core_version_requirement: \^11' "$ROOT/vedismm.info.yml" || fail "Drupal 11 compatibility missing"
grep -q 'VediSMM account' "$ROOT/marketplace/en/listing.md" || fail "listing misses external account disclosure"

mkdir -p "$BUILD_DIR/vedismm" "$DIST_DIR"
rm -f "$TARBALL"
cp "$ROOT"/vedismm.* "$BUILD_DIR/vedismm/"
cp "$ROOT/composer.json" "$BUILD_DIR/vedismm/composer.json"
cp "$ROOT/LICENSE" "$ROOT/README.md" "$ROOT/README.ru.md" "$BUILD_DIR/vedismm/"
cp -R "$ROOT/docs" "$ROOT/assets" "$BUILD_DIR/vedismm/"
cp -R "$ROOT/src" "$BUILD_DIR/vedismm/src"
cp -R "$ROOT/config" "$BUILD_DIR/vedismm/config"
cp -R "$ROOT/translations" "$BUILD_DIR/vedismm/translations"

(
  cd "$BUILD_DIR"
  COPYFILE_DISABLE=1 tar --exclude="._*" --exclude=".DS_Store" -czf "$TARBALL" vedismm
)

entries_file="$BUILD_DIR/archive-entries.txt"
tar -tzf "$TARBALL" > "$entries_file"
grep -q '^vedismm/vedismm.info.yml$' "$entries_file" || fail "archive misses info.yml"
grep -q '^vedismm/translations/vedismm.ru.po$' "$entries_file" || fail "archive misses Russian translation"
for entry in vedismm.module vedismm.links.menu.yml assets/vedi.png docs/{en,ru}/guide.md; do
  grep -Fxq "vedismm/$entry" "$entries_file" || fail "archive misses $entry"
done
if grep -q '^vedismm/tests/' "$entries_file"; then
  fail "archive contains tests"
fi

printf 'Built %s\n' "$TARBALL"
