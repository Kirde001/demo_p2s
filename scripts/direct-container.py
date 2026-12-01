#!/usr/bin/env python3
"""Удалить или восстановить прямую витрину стенда через административный SSH."""

import argparse
import os
from pathlib import PurePosixPath
import re
import shlex
import subprocess
import sys


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("action", choices=("remove", "restore"))
    args = parser.parse_args()

    host = os.environ.get("FORMA_ADMIN_SSH", "")
    if not re.fullmatch(r"(?:[a-zA-Z0-9_][a-zA-Z0-9_.-]*@)?[a-zA-Z0-9_:][a-zA-Z0-9_.:-]*", host):
        parser.error("В FORMA_ADMIN_SSH укажите пользователя@сервер или имя из ~/.ssh/config.")
    file_name = os.environ.get("FORMA_COMPOSE_FILE", "/root/demo_p2s/compose.yaml")
    compose_file = PurePosixPath(file_name)
    if not compose_file.is_absolute() or not file_name.isprintable():
        parser.error("В FORMA_COMPOSE_FILE укажите абсолютный путь к compose.yaml на сервере.")

    command = ["sudo", "docker", "compose", "--project-directory", str(compose_file.parent), "-f", file_name]
    if args.action == "remove":
        if not sys.stdin.isatty():
            parser.error("Для интерактивного удаления direct запустите команду в терминале Kali.")
        command.extend(["rm", "--stop", "direct"])
    else:
        command.extend(["up", "-d", "--no-deps", "--wait", "direct"])
    print(f"{host} · {shlex.join(command)}", flush=True)
    try:
        return subprocess.run(["ssh", "-t", "--", host, shlex.join(command)]).returncode
    except OSError as exc:
        print(f"Не удалось запустить SSH: {exc}", file=sys.stderr)
        return 1


if __name__ == "__main__":
    sys.exit(main())
