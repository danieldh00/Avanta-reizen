#!/bin/sh
# One-shot database setup, run by the db-init service before the apps start (idempotent, safe on every start).
#   - avanta_app : role of the existing Node app, owner of database "avanta" (deploy/apps01/app-rol.sql).
#   - avanta_api : role of the Laravel API, owner of its own database "avanta_api" (ops/db/api-role.sql).
# Neither role is a superuser. Passwords come from secret files and go to psql on stdin, never on a command line;
# statement logging is switched off for this session so they never end up in the database log.
set -eu

: "${PGHOST:?}" "${PGUSER:?}" "${APP_DB_PASSWORD_FILE:?}" "${API_DB_PASSWORD_FILE:?}"
export PGPASSWORD
PGPASSWORD=$(cat "$POSTGRES_PASSWORD_FILE")

quiet_session="SET log_statement = 'none'; SET log_min_duration_statement = -1; SET log_min_error_statement = 'panic'; SET log_error_verbosity = 'terse';"

app_password=$(cat "$APP_DB_PASSWORD_FILE")
{
  echo "$quiet_session"
  # \o keeps the result row (which repeats the password) out of the container log.
  echo "\\o /dev/null"
  echo "SELECT set_config('avanta.app_password', '$app_password', false);"
  echo "\\o"
  cat /init/app-rol.sql
} | psql -v ON_ERROR_STOP=1 --quiet --no-psqlrc -d avanta

api_password=$(cat "$API_DB_PASSWORD_FILE")
{
  echo "$quiet_session"
  echo "\\o /dev/null"
  echo "SELECT set_config('avanta.api_password', '$api_password', false);"
  echo "\\o"
  cat /init/api-role.sql
} | psql -v ON_ERROR_STOP=1 --quiet --no-psqlrc -d postgres

echo "db-init: roles avanta_app and avanta_api are up to date"
