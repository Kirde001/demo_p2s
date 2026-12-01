#!/usr/bin/env python3
"""Экранный запуск репетиции магазина с клиентом scripts/kali-show.py."""

import argparse
import os
from pathlib import Path
import subprocess
import sys


STOP_SCENE = "rm -r ./"
PREVIEW = "rm -r --preview /demo/catalog"
CLIENT = Path(__file__).resolve().parent / "scripts" / "kali-show.py"
# Снимок DocumentRoot из образа витрины. Обе реплики работают и без сети.
PUBLIC_FILES = "favicon.svg  fonts  index.php  media  router.php  shop.css  shop.js"


def cue_operator():
    try:
        result = subprocess.run(
            ["ssh", "-nT", "-o", "BatchMode=yes", "-o", "ConnectTimeout=5",
             "-o", "StrictHostKeyChecking=yes", "-o", "ClearAllForwardings=yes",
             "-o", "ForwardAgent=no", "-o", "ForwardX11=no",
             "forma-demo-signal", "/usr/bin/logger -t forma-demo direct-scene"],
            timeout=10,
        )
    except (OSError, subprocess.TimeoutExpired) as exc:
        print(f"Не удалось отправить сигнал ведущему на Debian: {exc}", file=sys.stderr)
        return 1
    if result.returncode == 0:
        print("Сигнал отправлен. Остановку прямой витрины выполняет ведущий на Debian.")
    return result.returncode


def main():
    parser = argparse.ArgumentParser(description=__doc__, allow_abbrev=False)
    parser.add_argument("-u", required=True, metavar="URL", help="Адрес для показа в строке запуска")
    parser.add_argument("-c", dest="scene", required=True, choices=["id", "ls", STOP_SCENE, PREVIEW],
                        help="Выберите одну из реплик сценария")
    args = parser.parse_args()

    if args.scene == "id":
        print("uid=33(www-data) gid=33(www-data) groups=33(www-data)")
        return 0
    if args.scene == "ls":
        print(PUBLIC_FILES)
        return 0
    if args.scene == STOP_SCENE and os.environ.get("FORMA_ROUTE") == "direct":
        return cue_operator()
    print(f"Сценарий репетиции     {args.scene}", flush=True)
    return subprocess.run([sys.executable, str(CLIENT)]).returncode


if __name__ == "__main__":
    sys.exit(main())
