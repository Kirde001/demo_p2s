#!/usr/bin/env bash
# ============================================================
# PHP2Shell demo stand — podnyat oba konteinera (uzyazvimyy + patchennyy)
# Zapuskat na stendovoy VM (192.168.10.10) iz papki scripts/.
# Obrazy i konfig dolzhny byt zagotovleny zaranee (sm. README.md).
# ============================================================
set -euo pipefail

SHOP="${SHOP:-/home/lab/forma-shop}"
INI="${INI:-/home/lab/php-vuln.ini}"

mkdir -p "$SHOP/var"
chmod -R 777 "$SHOP/var"

docker rm -f forma-vuln forma-patched 2>/dev/null || true

# 1) Uyazvimaya instantsiya: PHP 8.3.35, port 8080
docker run -d --name forma-vuln \
  -p 192.168.10.10:8080:80 \
  -v "$SHOP/public":/var/www/html \
  -v "$SHOP/app":/var/www/app \
  -v "$SHOP/var":/var/forma-data \
  -v "$INI":/usr/local/etc/php/php.ini \
  -e FORMA_DATA_DIR=/var/forma-data \
  php:8.3.35-apache

# 2) Patchennaya instantsiya: PHP 8.3.36, port 8081
docker run -d --name forma-patched \
  -p 192.168.10.10:8081:80 \
  -v "$SHOP/public":/var/www/html \
  -v "$SHOP/app":/var/www/app \
  -v "$SHOP/var":/var/forma-data \
  -v "$INI":/usr/local/etc/php/php.ini \
  -e FORMA_DATA_DIR=/var/forma-data \
  php:8.3.36-apache

echo "Stend podnyat:"
echo "  http://192.168.10.10:8080/  - UYAZVIMAYA sborka PHP 8.3.35"
echo "  http://192.168.10.10:8081/  - PATCHENNAYA sborka PHP 8.3.36"
echo "Proverka s testovoy VM: curl -s http://192.168.10.10:8080/catalog | head"
echo "Ostanovka: ./stop-stand.sh"
