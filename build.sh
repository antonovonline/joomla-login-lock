#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
BUILD_DIR="$ROOT_DIR/build"
PACKAGE_NAME="plg_system_loginlock.zip"
PACKAGE_PATH="$BUILD_DIR/$PACKAGE_NAME"

rm -rf "$BUILD_DIR"
mkdir -p "$BUILD_DIR/package"

copy_path() {
    local source="$1"
    local target="$BUILD_DIR/package/$source"
    mkdir -p "$(dirname "$target")"
    cp -R "$ROOT_DIR/$source" "$target"
}

copy_path index.html
copy_path loginlock.php
copy_path loginlock.xml
copy_path fields
copy_path language
copy_path sql
copy_path README.md

(
    cd "$BUILD_DIR/package"
    zip -qr "$PACKAGE_PATH" .
)

echo "Built $PACKAGE_PATH"
