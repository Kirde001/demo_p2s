#!/usr/bin/env python3
"""Удалить или восстановить прямую витрину стенда через административный SSH."""

import argparse
import os
from pathlib import PurePosixPath
import re
import select
import shlex
import socket
import struct
import subprocess
import sys


def cue_address():
    # Локальный abstract UNIX socket в Linux исчезает при закрытии процесса.
    return f"\0forma-dnya-direct-{os.getuid()}"


def same_user(connection):
    layout = "iII"  # Linux struct ucred: pid, uid, gid.
    data = connection.getsockopt(socket.SOL_SOCKET, socket.SO_PEERCRED, struct.calcsize(layout))
    return struct.unpack(layout, data)[1] == os.getuid()


def cue_operator():
    with socket.socket(socket.AF_UNIX, socket.SOCK_STREAM) as connection:
        connection.connect(cue_address())
        if not same_user(connection):
            return 1
        result = connection.recv(1)
        return result[0] if result else 1


def run_ssh(host, command):
    print(f"{host} · {shlex.join(command)}", flush=True)
    return subprocess.run(["ssh", "-t", "--", host, shlex.join(command)]).returncode


def operator_session(host, command):
    with socket.socket(socket.AF_UNIX, socket.SOCK_STREAM) as listener:
        listener.bind(cue_address())
        listener.listen(1)
        print(f"Готов к одному показу. Сервер: {host}, контейнер: direct. Ожидаю команду зрительского окна.", flush=True)
        while True:
            viewer, _ = listener.accept()
            if same_user(viewer):
                break
            viewer.close()
    with viewer:
        answer = input(f"Поступил запрос показа. Удалить direct на {host}? Введите direct: ")
        if select.select([viewer], [], [], 0)[0]:
            print("Зрительское окно закрыло запрос.", flush=True)
            return 1
        if answer.strip() == "direct":
            result = run_ssh(host, command)
            print(f"Код завершения SSH: {result}", flush=True)
        else:
            result = 1
            print("Удаление отменено.", flush=True)
        status = 128 - result if result < 0 else result
        viewer.sendall(bytes([status]))
        return status


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("action", choices=("remove", "restore", "operator", "cue"))
    args = parser.parse_args()

    if args.action in ("operator", "cue") and not sys.platform.startswith("linux"):
        parser.error("Режим двух терминалов работает на Linux.")
    if args.action == "cue":
        try:
            return cue_operator()
        except OSError:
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
