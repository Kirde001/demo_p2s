#!/usr/bin/env bash
# PHP2Shell demo stand — ostanovka i udalenie konteinerov
set -euo pipefail
docker rm -f forma-vuln forma-patched
echo "Konteinery ostanovleny. Ne zabydite: docker rmi php:8.3.35-apache (posle vystupleniya)."
