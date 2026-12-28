#!/usr/bin/env sh
# Builds the two release artefacts the README's install steps use:
#   build/qasimha.ocmod.zip                 - uploaded in Extensions > Installer (install.json, admin/, catalog/)
#   build/qasimha-library-<version>.zip     - system/library/qasimha/ with the SDK in vendor/, copied to the store root
# Runs Composer in Docker when it is not installed. Run from anywhere.
set -eu

EXT_DIR="$(cd "$(dirname "$0")/.." && pwd)"
# The PHP SDK bundled in the zip: QASIMHA_PHP_SDK_DIR, sdks/php of a full checkout, or a php-sdk clone next to this repository.
SDK_DIR="${QASIMHA_PHP_SDK_DIR:-}"
if [ -z "$SDK_DIR" ]; then
    for d in "$EXT_DIR/../../sdks/php" "$EXT_DIR/../sparkhorizon.qasimha.php-sdk" "$EXT_DIR/../php-sdk"; do
        if [ -f "$d/composer.json" ]; then SDK_DIR="$d"; break; fi
    done
fi
[ -f "$SDK_DIR/composer.json" ] || {
    echo "Qasimha PHP SDK not found. Clone it next to this repository or set QASIMHA_PHP_SDK_DIR to its folder." >&2
    exit 1
}
VERSION="$(sed -n "s/.*const [A-Z_]* = '\([0-9][^']*\)'.*/\1/p" "$EXT_DIR/upload/system/library/qasimha/src/Version.php" | head -1)"
[ -n "$VERSION" ] || { echo "Could not read the extension version." >&2; exit 1; }

STAGE="$(mktemp -d)"
trap 'rm -rf "$STAGE"' EXIT
mkdir -p "$EXT_DIR/build"

# Extension zip: the name must stay qasimha.ocmod.zip, OpenCart takes the extension code from it.
mkdir "$STAGE/ocmod"
cp "$EXT_DIR/install.json" "$STAGE/ocmod/"
cp -R "$EXT_DIR/upload/extension/qasimha/admin" "$EXT_DIR/upload/extension/qasimha/catalog" "$STAGE/ocmod/"
rm -f "$EXT_DIR/build/qasimha.ocmod.zip"
(cd "$STAGE/ocmod" && zip -qr "$EXT_DIR/build/qasimha.ocmod.zip" install.json admin catalog)

# Library: production dependencies installed in a scratch copy that keeps the path repository's relative layout.
LIB=plugins/opencart/upload/system/library/qasimha
mkdir -p "$STAGE/src/$LIB" "$STAGE/src/sdks"
mkdir "$STAGE/src/sdks/php"
(cd "$SDK_DIR" && tar cf - --exclude=./vendor --exclude=./.git .) | (cd "$STAGE/src/sdks/php" && tar xf -)
(cd "$EXT_DIR/upload/system/library/qasimha" && tar cf - --exclude=./vendor --exclude=./composer.lock .) | (cd "$STAGE/src/$LIB" && tar xf -)
if command -v composer >/dev/null 2>&1; then
    (cd "$STAGE/src/$LIB" && composer install --no-dev --optimize-autoloader --no-interaction --quiet)
else
    docker run --rm -v "$STAGE/src":/work -w "/work/$LIB" composer:2 \
        composer install --no-dev --optimize-autoloader --no-interaction --quiet
fi
mkdir -p "$STAGE/lib/system/library"
cp -R "$STAGE/src/$LIB" "$STAGE/lib/system/library/qasimha"
OUT="$EXT_DIR/build/qasimha-library-$VERSION.zip"
rm -f "$OUT"
(cd "$STAGE/lib" && zip -qr "$OUT" system)
echo "$EXT_DIR/build/qasimha.ocmod.zip"
echo "$OUT"
