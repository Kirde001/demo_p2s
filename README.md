# Учебный стенд PHP2Shell — архив сайта и конфигураций

Актуальный пакет для демонстрации PHP2Shell (CVE-2026-109618 / CVE-2026-109619)
на витрине магазина «Форма дня». Код, стиль и логика магазина не меняются:
уязвимость живёт в интерпретаторе PHP, а не в приложении. Схема стенда
соответствует учебному документу `Учебный_стенд_php2shell_CVE-2026-109618_109619.docx`.

## Структура архива

| Путь | Назначение |
| --- | --- |
| `site/app/` | Код приложения: `store.php`, `views.php`, `catalog.php` |
| `site/public/` | Витрина: `index.php`, `router.php`, `shop.css`, `shop.js`, `favicon.svg` |
| `site/public/media/` | Фотографии витрины (Burst, лицензия — см. `site/SOURCES.md`) |
| `site/var/` | Каталог данных: `shop.sqlite` (демо-база заказов), сессии создаются автоматически |
| `site/demo/scene-6/` | Сценарий «Сцена 6» для UserGate WAF и правила `01-before.upl`, `02-after.upl` |
| `php/php-vuln.ini` | Уязвимая конфигурация: upload_progress включён, memory_limit=128M |
| `php/php-mitig.ini` | Временные меры: memory_limit=-1, upload_progress выключен |
| `conf/apache-fallback.conf` | Конф Apache с `FallbackResource /index.php` — без него `/catalog`, `/cart` и прочие маршруты дают 404 |
| `conf/docker-run-vuln.txt` | Команда запуска уязвимого контейнера (PHP 8.3.35, порт 8080) |
| `conf/docker-run-patched.txt` | Команда запуска исправленного контейнера (PHP 8.3.36, порт 8081) |
| `scripts/start-stand.sh` | Поднимает оба контейнера разом |
| `scripts/stop-stand.sh` | Останавливает и удаляет контейнеры |

## Быстрый старт (стендовая ВМ 192.168.10.10)

```sh
# 1. Разместите проект в правильной структуре (index.php в public/, рядом app/):
#    /home/lab/forma-shop/{app,public,var}
cp -r site/. /home/lab/forma-shop/
cp php/php-vuln.ini php/php-mitig.ini conf/apache-fallback.conf /home/lab/

# 2. Изолированный сегмент уже должен существовать (см. документ, шаг 1);
#    фаервол: порт 8080-8081 только для 192.168.10.0/24
ufw allow from 192.168.10.0/24 to any port 8080:8081 proto tcp

# 3. Запуск
chmod +x scripts/*.sh
./scripts/start-stand.sh
```

Проверка с тестовой ВМ (главная, каталог и статика — всё должно отвечать 200):

```sh
curl -s -o /dev/null -w '%{http_code}\n' http://192.168.10.10:8080/catalog
curl -s -o /dev/null -w '%{http_code}\n' http://192.168.10.10:8080/product/tee-belyi
curl -sI http://192.168.10.10:8080/shop.css | head -n 1
```

## Маршруты витрины под Apache (важно)

Витрина — единый фронт-контроллер: `public/index.php` сам разбирает `REQUEST_URI`
(`/catalog`, `/product/<slug>`, `/cart`, `/checkout`, `/order/FD-…`, POST `/cart/add`
и т.д.). В режиме `php -S` эту роль играет `router.php`, но образ `php:8.3.x-apache`
о ней не знает: без настройки Apache ищет физический файл `/var/www/html/catalog`
и отдаёт **404** — работает только главная (через `DirectoryIndex`).

`conf/apache-fallback.conf` решает это одной директивой `FallbackResource /index.php`
(mod_dir, включён в образе по умолчанию — mod_rewrite и пересборка образа не нужны).
Скрипт `start-stand.sh` монтирует его в оба контейнера как
`/etc/apache2/conf-enabled/forma-fallback.conf`. Статика (`shop.css`, `shop.js`,
`favicon.svg`, `media/*.jpg`) по-прежнему отдаётся напрямую как физические файлы.

Если запускаете контейнеры руками (см. `conf/docker-run-*.txt`) — не забудьте
этот mount, иначе получите те самые 404.

## Изоляция — обязательно

- Сегмент `192.168.10.0/24` — изолированная сеть гипервизора, без шлюза и DNS.
- Порт 8080/8081 открыт только для адресов сегмента (ufw, см. выше).
- Снапшот ВМ до запуска стенда; на стенде нет реальных данных и ключей.
- После выступления: `./scripts/stop-stand.sh`, `docker rmi php:8.3.35-apache`,
  откат снапшота.

## Сценарий демонстрации

Полный разбор (четыре такта, PoC, временные меры, FAQ, границы законности) —
в документе `Учебный_стенд_php2shell_CVE-2026-109618_109619.docx`.
PoC-скрипт публичного исследования скачивается заранее отдельно и вызывается
с тестовой ВМ (пример: `python3 php2shell_poc.py --target http://192.168.10.10:8080/ ...`).

## Почему это законно

Демонстрация строго на собственном изолированном стенде, без публичного IP,
на вымышленном магазине с тестовыми данными. Выход за этот контур (атака чужих
серверов) — преступление: ст. 272–273 УК РФ, 187-ФЗ; аналоги — CFAA и др.
