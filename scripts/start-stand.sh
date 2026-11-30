#!/usr/bin/env bash
# ============================================================
# PHP2Shell demo stand — podnyat oba konteinera (uzyazvimyy + patchennyy)
# Zapuskat na stendovoy VM (192.168.10.10) iz papki scripts/.
# Obrazy i konfig dolzhny byt zagotovleny zaranee (sm. README.md).
# ============================================================
set -euo pipefail

SHOP="${SHOP:-/home/lab/forma-shop}"
INI="${INI:-/home/lab/php-vuln.ini}"
APACHE_CONF="${APACHE_CONF:-/home/lab/apache-fallback.conf}"

# Bez etogo konfa Apache ne umeet marshrutov vitriny: /catalog, /cart i t.d.
# davali by 404, potomu chto index.php v public/ rabotayet kak front-kontroller.
# FallbackResource /index.php iz etogo konfa otkladyvayet vse puti bez fizicheskogo
# fajla na index.php (analog router.php dlya php -S). Sm. conf/apache-fallback.conf.
if [ ! -f "$APACHE_CONF" ]; then
  echo "NET KONFA APACHE: $APACHE_CONF" >&2
  echo "Skopiruyte conf/apache-fallback.conf v /home/lab/ (sm. README.md, shag 1)." >&2
  exit 1
fi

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
  -v "$APACHE_CONF":/etc/apache2/conf-enabled/forma-fallback.conf:ro \
  -e FORMA_DATA_DIR=/var/forma-data \
  php:8.3.35-apache

# 2) Patchennaya instantsiya: PHP 8.3.36, port 8081
docker run -d --name forma-patched \
  -p 192.168.10.10:8081:80 \
  -v "$SHOP/public":/var/www/html \
  -v "$SHOP/app":/var/www/app \
  -v "$SHOP/var":/var/forma-data \
  -v "$INI":/usr/local/etc/php/php.ini \
  -v "$APACHE_CONF":/etc/apache2/conf-enabled/forma-fallback.conf:ro \
  -e FORMA_DATA_DIR=/var/forma-data \
  php:8.3.36-apache

echo "Stend podnyat:"
echo "  http://192.168.10.10:8080/  - UYAZVIMAYA sborka PHP 8.3.35"
echo "  http://192.168.10.10:8081/  - PATCHENNAYA sborka PHP 8.3.36"
echo "Proverka s testovoy VM (katalog i tovar, ne tolko glavnaya):"
echo "  curl -s -o /dev/null -w '%{http_code}\n' http://192.168.10.10:8080/catalog   # 200"
echo "  curl -s -o /dev/null -w '%{http_code}\n' http://192.168.10.10:8081/catalog   # 200"
echo "  curl -sI http://192.168.10.10:8080/shop.css | head -n 1                        # 200 (fajl statiki)"
echo "Ostanovka: ./stop-stand.sh"
