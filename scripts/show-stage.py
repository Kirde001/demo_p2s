"""Подготовить или завершить репетицию на хосте Docker Compose."""

import argparse
from datetime import datetime, timezone
from pathlib import Path
import re
import subprocess
import sys
import time


ROOT = Path(__file__).resolve().parents[1]
WINDOW_SECONDS = 120
OUTAGE_SECONDS = 60
# Это квитанция PHP из журнала direct, опубликованная после успешного GET.
RECEIPT = re.compile(
    r'\{"method":"GET","path":"/demo/check","status":200,"origin_receipt":"([a-f0-9]{16})"\}'
)


def compose(*args, include_stderr=False):
    return subprocess.run(
        ["docker", "compose", *args], cwd=ROOT, timeout=10,
        check=True, stdout=subprocess.PIPE, stderr=subprocess.STDOUT if include_stderr else None,
        text=True, encoding="utf-8", errors="replace",
    ).stdout


def set_duration(seconds):
    # Оба значения задаёт ведущий на Debian. В HTTP нет операции управления таймером.
    code = (
        '$dir = getenv("FORMA_DATA_DIR");'
        'if (!$dir || !is_dir($dir)) { exit(1); }'
        '$path = $dir . "/rehearsal-until";'
        'exit(touch($path, time() + (int)$argv[1]) ? 0 : 1);'
    )
    compose("exec", "-T", "--user", "www-data", "direct", "php", "-r", code, "--", str(seconds))


def wait_for_direct():
    since = datetime.now(timezone.utc).isoformat(timespec="microseconds")
    deadline = time.monotonic() + WINDOW_SECONDS
    print("Сцена готова. В течение двух минут запустите команду на прямой Kali.", flush=True)
    while time.monotonic() < deadline:
        log = compose("logs", "--no-color", "--since", since, "--tail", "300", "direct", include_stderr=True)
        match = RECEIPT.search(log.replace(r'\"', '"'))
        if match:
            set_duration(OUTAGE_SECONDS)
            print(f"Квитанция {match[1]}. На прямой витрине включён простой на {OUTAGE_SECONDS} с.")
            return 0
        time.sleep(0.7)
    print("Время ожидания вышло. Простой не включён.", file=sys.stderr)
    return 1


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("action", choices=["arm", "reset"])
    args = parser.parse_args()
    try:
        if args.action == "reset":
            set_duration(0)
            print("Учебный простой прямой витрины завершён.")
            return 0
        return wait_for_direct()
    except KeyboardInterrupt:
        print("Ожидание прервано.", file=sys.stderr)
    except FileNotFoundError:
        print("Запустите эту команду на Debian с Docker Compose.", file=sys.stderr)
    except (subprocess.CalledProcessError, subprocess.TimeoutExpired) as error:
        print(f"Не удалось связаться с сервисом direct через Docker Compose ({type(error).__name__}).", file=sys.stderr)
    return 1


if __name__ == "__main__":
    sys.exit(main())
