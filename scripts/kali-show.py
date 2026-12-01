#!/usr/bin/env python3
"""Показать ответы витрины на прямом маршруте или через VIP."""

import http.client
import json
import os
import re
import sys
import time
from datetime import datetime, timezone
from urllib.parse import urlsplit


MARK = "WAF-DEMO-01"
PROBE_PATH = "/demo/check?mark=" + MARK
CATALOG = "/catalog"
REQUEST_TIMEOUT = 3
OUTAGE_WAIT = 8


class ShowError(Exception):
    pass


def read_settings():
    route = os.environ.get("FORMA_ROUTE", "")
    if route not in ("direct", "vip"):
        raise ShowError("Задайте FORMA_ROUTE=direct или FORMA_ROUTE=vip.")
    value = os.environ.get("FORMA_SHOP_URL", "")
    message = "В FORMA_SHOP_URL укажите адрес витрины, например http://test.com, без пути и параметров."
    if not value or any(ch.isspace() or ord(ch) < 32 or ord(ch) == 127 or ch in "\\?#" for ch in value):
        raise ShowError(message)
    try:
        url = urlsplit(value)
        port = url.port
        hostname = url.hostname
    except ValueError as exc:
        raise ShowError(message) from exc
    if (url.scheme not in ("http", "https") or not hostname or url.username is not None
            or url.path not in ("", "/") or port == 0):
        raise ShowError(message)
    return route, url


def get(url, path, *, read_body=False, timeout=REQUEST_TIMEOUT):
    client = http.client.HTTPSConnection if url.scheme == "https" else http.client.HTTPConnection
    connection = client(url.hostname, url.port, timeout=timeout)
    try:
        connection.request("GET", path, headers={"Cache-Control": "no-cache"})
        response = connection.getresponse()
        return response.status, response.read(4097) if read_body else b""
    except (OSError, http.client.HTTPException, UnicodeError) as exc:
        raise ShowError(f"Не удалось получить ответ от витрины для {path}: {exc}") from exc
    finally:
        connection.close()


def check_catalog(url):
    status, _ = get(url, CATALOG)
    print(f"Каталог магазина       HTTP {status}", flush=True)
    if status != 200:
        raise ShowError("Для этой части показа нужен работающий каталог (HTTP 200).")


def show_direct(url, status, body):
    if status != 200:
        raise ShowError("Прямая копия должна принять метку и вернуть HTTP 200.")
    if len(body) > 4096:
        raise ShowError("Вместо короткой квитанции магазин вернул неожиданно длинный ответ.")
    try:
        receipt = json.loads(body)
    except (ValueError, UnicodeError):
        receipt = None
    if (not isinstance(receipt, dict) or receipt.get("mark") != MARK
            or not isinstance(receipt.get("origin_receipt"), str)
            or not re.fullmatch(r"[a-f0-9]{16}", receipt["origin_receipt"])):
        raise ShowError("В ответе магазина нет ожидаемой метки и корректной квитанции.")
    print(f"Квитанция магазина     {receipt['origin_receipt']}", flush=True)
    print("Проверяю, что видит покупатель во время учебного отключения…", flush=True)
    deadline = time.monotonic() + OUTAGE_WAIT
    while True:
        remaining = deadline - time.monotonic()
        if remaining <= 0:
            raise ShowError("За время проверки каталог не вернул HTTP 503. Проверьте запуск сцены на Debian.")
        status, _ = get(url, CATALOG, timeout=min(remaining, REQUEST_TIMEOUT))
        if status == 503:
            print("Каталог магазина       HTTP 503 — покупатель видит страницу отказа.")
            return
        if status != 200:
            raise ShowError(f"Каталог вернул HTTP {status}. Для учебного отключения ожидается HTTP 503.")
        time.sleep(min(0.5, max(0, deadline - time.monotonic())))


def main():
    if len(sys.argv) != 1:
        raise ShowError("Запустите python3 scripts/kali-show.py без аргументов.")
    route, url = read_settings()
    label = "прямой доступ" if route == "direct" else "через VIP"
    print(f"Форма дня · {label} · {url.scheme}://{url.netloc}", flush=True)
    check_catalog(url)
    timestamp = datetime.now(timezone.utc).strftime("%Y-%m-%d %H:%M:%S UTC")
    status, body = get(url, PROBE_PATH, read_body=(route == "direct"))
    print(f"Контрольный запрос     HTTP {status}   ({timestamp})", flush=True)
    if route == "direct":
        show_direct(url, status, body)
    else:
        if status != 403:
            raise ShowError("Для этой сцены на VIP ожидается HTTP 403. Сверьте настройку правила и журнал WAF.")
        check_catalog(url)
        print("Покупатель может открыть каталог. Причину отказа по метке смотрим в журнале WAF.")


if __name__ == "__main__":
    try:
        main()
    except ShowError as exc:
        sys.exit(f"Проверка не пройдена. {exc}")
