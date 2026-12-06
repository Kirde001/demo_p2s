#!/bin/sh
# Извлечь смещения zif_system и zval_ptr_dtor из образа прямой витрины.
# Нужны только если профиль php2shell не подобрался автоматически.
set -eu

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
P2S="${P2S_DIR:-$ROOT/vendor/php2shell}"
if [ ! -d "$P2S" ] && [ -d "$ROOT/../php2shell" ]; then
    P2S="$ROOT/../php2shell"
fi
if [ ! -f "$P2S/lib/offsets.py" ]; then
    echo "Не найден php2shell. Выполните scripts/setup-p2s.sh." >&2
    exit 1
fi

cd "$ROOT"
CID="$(docker compose ps -q direct)"
if [ -z "$CID" ]; then
    echo "Сервис direct не запущен. Выполните docker compose up -d --wait." >&2
    exit 1
fi

cd "$P2S"
python3 -c '
import sys
from lib.offsets import extract_from_container, save_offsets_env
cid = sys.argv[1]
zif, dtor = extract_from_container(cid)
save_offsets_env("out/offsets.env", zif, dtor)
print(f"zif_system=0x{zif:x}  zval_ptr_dtor=0x{dtor:x}")
' "$CID"
