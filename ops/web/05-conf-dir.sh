#!/bin/sh
# Runs before the official 20-envsubst-on-templates.sh: the rendered config goes to /tmp (tmpfs, read-only root).
set -eu
mkdir -p "${NGINX_ENVSUBST_OUTPUT_DIR:-/tmp/conf.d}"
