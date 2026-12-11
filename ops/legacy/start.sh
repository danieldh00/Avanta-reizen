#!/bin/sh
# Starts the existing Node app behind the strangler proxy. Builds DATABASE_URL from the secret file, so the password
# is not in compose or .env, and trusts exactly the web container as proxy (its fixed address on the internal network).
set -eu

: "${LEGACY_DB_PASSWORD_FILE:?}" "${WEB_PROXY_IP:?}"
password=$(cat "$LEGACY_DB_PASSWORD_FILE")
export DATABASE_URL="postgres://avanta_app:${password}@db:5432/avanta"
export TRUST_PROXY="$WEB_PROXY_IP"
unset LEGACY_DB_PASSWORD_FILE password

exec node src/server.js
