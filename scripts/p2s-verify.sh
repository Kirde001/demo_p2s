#!/bin/sh
# Проверить, что контейнер direct собран с конфигурацией, на которую
# откалиброван php2shell: главный php.ini-production плюс четыре настройки
# из docker/storefront.ini.
set -eu

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

if ! docker compose ps -q direct | grep -q .; then
    echo "Сервис direct не запущен. Выполните docker compose up -d --build --wait." >&2
    exit 1
fi

INFO="$(docker compose exec -T direct php -i 2>/dev/null)"

has() { printf '%s\n' "$INFO" | grep -qF "$1"; }

fail=0
check() {
    if has "$1 => $2 => $2"; then
        printf 'OK   %s = %s\n' "$1" "$2"
    else
        printf 'FAIL %s: ожидалось «%s»\n' "$1" "$2"
        fail=1
    fi
}

check 'session.upload_progress.enabled' 'On'
check 'session.upload_progress.cleanup' 'On'
check 'session.use_strict_mode' '0'
check 'memory_limit' '128M'
check 'post_max_size' '8M'
check 'upload_max_filesize' '2M'
check 'expose_php' 'On'

if has 'Loaded Configuration File => /usr/local/etc/php/php.ini'; then
    echo 'OK   главный php.ini = php.ini-production'
else
    echo 'FAIL главный php.ini не php.ini-production (встроенные умолчания)'
    fail=1
fi

if [ "$fail" -ne 0 ]; then
    echo
    echo "Конфигурация не совпадает с лабораторной. Пересоберите образ:"
    echo "  docker compose build --no-cache direct"
    echo "  docker compose up -d --wait"
    exit 1
fi

echo
echo "Готово к запуску: scripts/p2s-demo.sh recon"
