#!/bin/sh
# Склонировать php2shell в vendor/php2shell и проверить, что он запускается.
set -eu

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
DEST="${1:-$ROOT/vendor/php2shell}"

if [ -d "$DEST/.git" ]; then
    git -C "$DEST" pull --ff-only
else
    mkdir -p "$(dirname "$DEST")"
    git clone --depth 1 https://github.com/agrresore/php2shell "$DEST"
fi

python3 "$DEST/exploit.py" --help >/dev/null
echo "php2shell готов: $DEST"
echo "Демо: P2S_DIR=$DEST scripts/p2s-demo.sh recon"
