#!/bin/sh
# Resolves Docker secrets for Laravel: every FOO_FILE=/run/secrets/x becomes FOO=<contents of x>, then runs the
# command. Laravel itself only reads plain environment variables, so the secret never has to be in compose or .env.
set -eu

for name in $(env | sed -n 's/^\([A-Z][A-Z0-9_]*\)_FILE=.*$/\1/p'); do
  file=$(printenv "${name}_FILE")
  if [ ! -r "$file" ]; then
    echo "entrypoint: secret file for $name is not readable" >&2
    exit 1
  fi
  value=$(cat "$file")
  export "$name=$value"
  unset "${name}_FILE"
done

exec "$@"
