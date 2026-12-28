#!/bin/sh
# Creates the secret files for ops/docker-compose.yml once (existing files are never overwritten), in SECRETS_DIR
# (default ops/secrets/).
# The directory is only accessible to its owner; the files are world-readable inside it, because the containers run as
# their own unprivileged users and Docker mounts the files as they are.
set -eu

dir="${SECRETS_DIR:-$(cd "$(dirname "$0")" && pwd)/secrets}"
mkdir -p "$dir"
chmod 700 "$dir"

create() {
  name=$1
  shift
  if [ -s "$dir/$name" ]; then
    echo "exists:  $name"
    return
  fi
  ( umask 022 && "$@" > "$dir/$name" )
  echo "created: $name"
}

hex_secret() { openssl rand -hex 32 | tr -d '\n'; }
laravel_key() { printf 'base64:%s' "$(openssl rand -base64 32 | tr -d '\n')"; }

create postgres_password hex_secret
create app_db_password hex_secret
create api_db_password hex_secret
create app_key laravel_key
# Passphrase of the back-ups of the new stack; keep a copy in the password vault, without it a back-up is unreadable.
create backup_key hex_secret
# Shared secret between the public site (Node) and the API: the site proves who it is, the API trusts its visitor address.
create site_token hex_secret
# Master key of the vault (sensitive fields of participants, 64 hex characters); without it those fields are unreadable.
create vault_master_key hex_secret
# The existing app reads its whole connection URL from a file (DATABASE_URL_FILE), built from its role's password.
app_database_url() { printf 'postgres://avanta_app:%s@db:5432/avanta' "$(cat "$dir/app_db_password")"; }
create app_database_url app_database_url
