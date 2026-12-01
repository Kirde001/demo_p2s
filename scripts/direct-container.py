#!/usr/bin/env python3
"""Удалить или восстановить прямую витрину стенда через административный SSH."""

import argparse
import http.client
import os
from pathlib import PurePosixPath
import re
import select
import shlex
import socket
import struct
import subprocess
import sys
import time
from urllib.parse import urlsplit


def cue_address():
    # Локальный abstract UNIX socket в Linux исчезает при закрытии процесса.
    return f"\0forma-dnya-direct-{os.getuid()}"


def same_user(connection):
    layout = "iII"  # Linux struct ucred: pid, uid, gid.
    data = connection.getsockopt(socket.SOL_SOCKET, socket.SO_PEERCRED, struct.calcsize(layout))
    return struct.unpack(layout, data)[1] == os.getuid()


def catalog_status(url, timeout):
    client = http.client.HTTPSConnection if url.scheme == "https" else http.client.HTTPConnection
    conn = client(url.hostname, url.port, timeout=timeout)
    try:
        conn.request("GET", "/catalog", headers={"Cache-Control": "no-cache"})
        return conn.getresponse().status
    except (ConnectionRefusedError, ConnectionResetError, http.client.RemoteDisconnected):
        return None
    finally:
        conn.close()


def cue_operator():
    url = urlsplit(os.environ.get("FORMA_SHOP_URL", ""))
    if (url.scheme not in ("http", "https") or not url.hostname or url.username is not None
            or url.path not in ("", "/") or url.query or url.fragment):
        return 2
    if catalog_status(url, 2) != 200:
        return 1
    with socket.socket(socket.AF_UNIX, socket.SOCK_STREAM) as connection:
        connection.connect(cue_address())
        if not same_user(connection):
            return 1
        connection.sendall(b"S")
        deadline = time.monotonic() + 120
        watching = True
        while time.monotonic() < deadline:
            if watching and select.select([connection], [], [], 0)[0]:
                if connection.recv(1) != b"0":
                    return 1
                watching = False
            try:
                if catalog_status(url, 4) is None:
                    return 0
            except TimeoutError:
                pass  # Медленный ответ сам по себе не доказывает остановку магазина.
            time.sleep(0.5)
    return 1


def run_ssh(host, command):
    print(f"{host} · {shlex.join(command)}", flush=True)
    return subprocess.run(["ssh", "-t", "--", host, shlex.join(command)]).returncode


def operator_session(host, command):
    with socket.socket(socket.AF_UNIX, socket.SOCK_STREAM) as listener:
        listener.bind(cue_address())
        listener.listen(1)
        listener.settimeout(120)
        print(f"Подготовлено на 2 минуты: остановить direct на {host}, затем открыть штатное удаление Docker.", flush=True)
        deadline = time.monotonic() + 120
        while time.monotonic() < deadline:
            listener.settimeout(max(0.01, deadline - time.monotonic()))
            viewer, _ = listener.accept()
            try:
                viewer.settimeout(min(2, max(0.01, deadline - time.monotonic())))
                if same_user(viewer) and viewer.recv(1) == b"S":
                    break
            except OSError:
                pass
            viewer.close()
        else:
            return 1
    with viewer:
        print("Получен сигнал показа. Запускаю Docker Compose.", flush=True)
        result = run_ssh(host, command)
        try:
            viewer.sendall(b"0" if result == 0 else b"1")
        except OSError:
            pass  # После остановки магазина зрительское окно уже вернулось в оболочку.
        print(f"Код завершения SSH: {result}", flush=True)
        return result


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("action", choices=("remove", "restore", "operator", "cue"))
    args = parser.parse_args()

    if args.action in ("operator", "cue") and not sys.platform.startswith("linux"):
        parser.error("Режим двух терминалов работает на Linux.")
    if args.action == "cue":
        try:
            return cue_operator()
        except (OSError, ValueError, http.client.HTTPException):
            return 1

    host = os.environ.get("FORMA_ADMIN_SSH", "")
    if not re.fullmatch(r"(?:[a-zA-Z0-9_][a-zA-Z0-9_.-]*@)?[a-zA-Z0-9_:][a-zA-Z0-9_.:-]*", host):
        parser.error("В FORMA_ADMIN_SSH укажите пользователя@сервер или имя из ~/.ssh/config.")
    file_name = os.environ.get("FORMA_COMPOSE_FILE", "/root/demo_p2s/compose.yaml")
    compose_file = PurePosixPath(file_name)
    if not compose_file.is_absolute() or not file_name.isprintable():
        parser.error("В FORMA_COMPOSE_FILE укажите абсолютный путь к compose.yaml на сервере.")

    command = ["sudo", "docker", "compose", "--project-directory", str(compose_file.parent), "-f", file_name]
    if args.action in ("remove", "operator"):
        if not sys.stdin.isatty():
            parser.error("Для интерактивного удаления direct запустите команду в терминале Kali.")
        command.extend(["rm", "--stop", "direct"])
    else:
        command.extend(["up", "-d", "--no-deps", "--wait", "direct"])
    try:
        if args.action == "operator":
            return operator_session(host, command)
        return run_ssh(host, command)
    except (KeyboardInterrupt, EOFError):
        print("Показ прерван.", file=sys.stderr)
        return 130
    except OSError as exc:
        print(f"Ошибка управления стендом: {exc}", file=sys.stderr)
        return 1


if __name__ == "__main__":
    sys.exit(main())
