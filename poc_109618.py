#!/usr/bin/env python3
"""Три команды для репетиции с прямой витриной и публикацией на VIP."""

import argparse
import os
from pathlib import Path
import subprocess
import sys


STOP_SCENE = "rm -r ./"
PREVIEW = "rm -r --preview /demo/catalog"
SCRIPTS = Path(__file__).resolve().parent / "scripts"
# Снимок DocumentRoot из образа витрины. Обе реплики работают и без сети.
PUBLIC_FILES = "favicon.svg  fonts  index.php  media  router.php  shop.css  shop.js"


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
        print("Управление стендом по SSH: удаление контейнера direct.", flush=True)
        return subprocess.run([sys.executable, str(SCRIPTS / "direct-container.py"), "remove"]).returncode
    print(f"Сценарий репетиции     {args.scene}", flush=True)
    return subprocess.run([sys.executable, str(SCRIPTS / "kali-show.py")]).returncode


if __name__ == "__main__":
    sys.exit(main())
