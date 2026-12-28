#!/usr/bin/env bash
# SessionStart-hook: maakt een cloud-sandbox in één keer klaar om te testen.
#
# Draait alleen in de cloud (CLAUDE_CODE_REMOTE=true); lokaal doet het niets. Stappen, elk alleen als het nog nodig is:
#   1. een eigen PostgreSQL 16-cluster op poort 5433 (map /tmp/avanta-pg, gebruiker postgres) met de databases
#      avanta en avanta_test (oude app) en app_test (nieuwe backend);
#   2. `npm ci` in app/ en frontend/ als node_modules ontbreekt of ouder is dan package-lock.json, en
#      `composer install` in backend/ als vendor/ ontbreekt (mag mislukken als de sandbox downloads weigert);
#   3. TEST_DATABASE_URL, DATABASE_URL, DB_HOST/DB_PORT/DB_USERNAME voor Laravel en de proxy-instellingen voor Node in
#      CLAUDE_ENV_FILE, zodat elk volgend commando van de sessie ze heeft.
# Een fout stopt de sessie niet: de hook meldt hem en gaat door (exit 0), zodat Claude het zelf kan oplossen.
set -uo pipefail

if [ "${CLAUDE_CODE_REMOTE:-}" != "true" ]; then
  exit 0
fi

PROJECT_DIR="${CLAUDE_PROJECT_DIR:-$(cd "$(dirname "$0")/../.." && pwd)}"
# De pre-push-controle van de repo (.githooks): houdt onder meer elke push naar main tegen, hoe die ook geschreven is.
git -C "$PROJECT_DIR" config core.hooksPath .githooks || echo "SessionStart: core.hooksPath niet gezet" >&2
PG_BIN=/usr/lib/postgresql/16/bin
PG_DATA=/tmp/avanta-pg
PG_PORT=5433
PG_LOG=/tmp/avanta-pg.log

# Voert een PostgreSQL-programma uit als gebruiker postgres (initdb weigert root).
as_postgres() {
  if [ "$(id -u)" = "0" ]; then
    su postgres -s /bin/bash -c "$*"
  else
    bash -c "$*"
  fi
}

# 1. PostgreSQL
if [ -x "$PG_BIN/pg_ctl" ]; then
  if [ ! -f "$PG_DATA/PG_VERSION" ]; then
    mkdir -p "$PG_DATA" && chown postgres:postgres "$PG_DATA" 2>/dev/null
    as_postgres "$PG_BIN/initdb -D $PG_DATA -U postgres --auth=trust -E UTF8 --locale=C.UTF-8" >/dev/null \
      || echo "SessionStart: initdb mislukt" >&2
  fi
  if ! as_postgres "$PG_BIN/pg_ctl -D $PG_DATA status" >/dev/null 2>&1; then
    touch "$PG_LOG" && chown postgres:postgres "$PG_LOG" 2>/dev/null
    as_postgres "$PG_BIN/pg_ctl -D $PG_DATA -l $PG_LOG -o '-p $PG_PORT -k /tmp' -w start" >/dev/null \
      || echo "SessionStart: PostgreSQL start niet, zie $PG_LOG" >&2
  fi
  for database in avanta avanta_test app_test; do
    as_postgres "$PG_BIN/psql -h /tmp -p $PG_PORT -U postgres -tAc \"SELECT 1 FROM pg_database WHERE datname='$database'\"" 2>/dev/null \
      | grep -q 1 || as_postgres "$PG_BIN/createdb -h /tmp -p $PG_PORT -U postgres $database" 2>/dev/null
  done
else
  echo "SessionStart: geen PostgreSQL 16 in $PG_BIN" >&2
fi

# 2. Afhankelijkheden van de app
if [ ! -d "$PROJECT_DIR/app/node_modules" ] || [ "$PROJECT_DIR/app/package-lock.json" -nt "$PROJECT_DIR/app/node_modules" ]; then
  (cd "$PROJECT_DIR/app" && npm ci --no-audit --no-fund --no-update-notifier --loglevel=error >/dev/null) \
    && touch "$PROJECT_DIR/app/node_modules" \
    || echo "SessionStart: npm ci in app/ mislukt" >&2
fi

# 2b. Afhankelijkheden van de nieuwe stack
if [ -f "$PROJECT_DIR/frontend/package-lock.json" ] \
  && { [ ! -d "$PROJECT_DIR/frontend/node_modules" ] || [ "$PROJECT_DIR/frontend/package-lock.json" -nt "$PROJECT_DIR/frontend/node_modules" ]; }; then
  (cd "$PROJECT_DIR/frontend" && npm ci --no-audit --no-fund --no-update-notifier --loglevel=error >/dev/null) \
    && touch "$PROJECT_DIR/frontend/node_modules" \
    || echo "SessionStart: npm ci in frontend/ mislukt" >&2
fi
if [ -f "$PROJECT_DIR/backend/composer.lock" ] && [ ! -d "$PROJECT_DIR/backend/vendor" ] && command -v composer >/dev/null; then
  if php -r 'exit(PHP_VERSION_ID >= 80500 ? 0 : 1);' 2>/dev/null; then
    (cd "$PROJECT_DIR/backend" && composer install --no-interaction --no-progress --quiet) \
      || echo "SessionStart: composer install in backend/ mislukt (downloads geweigerd?); zie backend/README.md" >&2
  else
    echo "SessionStart: backend/ vraagt PHP 8.5, hier staat $(php -r 'echo PHP_VERSION;' 2>/dev/null || echo 'geen PHP'); composer install overgeslagen. Backendtests draaien dan alleen in CI." >&2
  fi
fi

# 3. Omgeving voor de rest van de sessie
if [ -n "${CLAUDE_ENV_FILE:-}" ]; then
  {
    echo "export TEST_DATABASE_URL=postgres://postgres@127.0.0.1:$PG_PORT/avanta_test"
    echo "export DATABASE_URL=postgres://postgres@127.0.0.1:$PG_PORT/avanta"
    echo "export DB_HOST=127.0.0.1 DB_PORT=$PG_PORT DB_USERNAME=postgres DB_PASSWORD="
    echo "export NODE_USE_ENV_PROXY=1"
    [ -f "$HOME/.ccr/ca-bundle.crt" ] && echo "export NODE_EXTRA_CA_CERTS=$HOME/.ccr/ca-bundle.crt"
  } >> "$CLAUDE_ENV_FILE"
fi

echo "Sandbox klaar: PostgreSQL op poort $PG_PORT (avanta, avanta_test, app_test), afhankelijkheden in app/, frontend/ en backend/ geïnstalleerd."
exit 0
