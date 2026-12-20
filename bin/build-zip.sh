#!/usr/bin/env sh
# Builds the two release artefacts the README's install steps use:
#   build/qasimha.ocmod.zip                 - uploaded in Extensions > Installer (install.json, admin/, catalog/)
#   build/qasimha-library-<version>.zip     - system/library/qasimha/ with the SDK in vendor/, copied to the store root
# Runs Composer in Docker when it is not installed. Run from anywhere inside a full repository checkout.
set -eu

EXT_DIR="$(cd "$(dirname "$0")/.." && pwd)"
REPO_DIR="$(cd "$EXT_DIR/../.." && pwd)"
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
cp -R "$REPO_DIR/sdks/php" "$STAGE/src/sdks/php"
rm -rf "$STAGE/src/sdks/php/vendor"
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
