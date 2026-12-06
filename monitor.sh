#!/usr/bin/env bash
set -u
command -v curl >/dev/null || { echo 'curl is required' >&2; exit 1; }
url=https://forma.usergate/
args=()
if [[ -n ${1:-} ]]; then args+=(--resolve "forma.usergate:443:$1"); fi
log=${LOG_FILE:-monitor-forma.log}
exec 3>>"$log" || exit 1
emit() {
    local line="$(date -Ins) $*"
    printf '%s\n' "$line"
    printf '%s\n' "$line" >&3 || exit 1
}
trap 'exit 0' INT TERM
emit "START $url VIP=${1:-DNS}"
failures=0
while :; do
    start=$(date +%s%3N)
    result=$(curl -q --noproxy '*' -sS --max-time 2 -o /dev/null \
        -w '%{http_code} IP=%{remote_ip} time=%{time_total}s' "${args[@]}" "$url" 2>&1)
    rc=$?
    end=$(date +%s%3N)
    if (( rc == 0 )) && [[ $result == [23][0-9][0-9]* ]]; then
        state=UP
        if (( failures )); then
            state="RECOVERED failures=$failures since_first_failed_probe=$((end-down))ms"
            failures=0
        fi
    else
        if (( failures == 0 )); then down=$start; fi
        ((failures+=1))
        state="DOWN failures=$failures since_first_failed_probe=$((end-down))ms"
    fi
    emit "$state curl=$rc HTTP=${result//$'\n'/ }"
    delay=$((1000-end+start))
    if (( delay > 0 )); then sleep "$(printf '%d.%03d' "$((delay/1000))" "$((delay%1000))")"; fi
done
