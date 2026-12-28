#!/bin/sh
# Smoke test of the strangler proxy: checks per path that the right stack answers, with the expected headers, and
# (with --containers) that the containers run unprivileged on a read-only root filesystem, that nginx serves the
# media volume under /api-media/ and that a back-up can be made and read back.
# --restore-test (after --containers) also puts that back-up back into the RUNNING database and media volume: only on
# a throwaway stack, everything written after the back-up is lost.
# Usage: ./smoke-test.sh [--containers [--restore-test]] [base-url]     default base-url: http://127.0.0.1:8080
set -u

containers=false
if [ "${1:-}" = "--containers" ]; then
  containers=true
  shift
fi
restore_test=false
if [ "${1:-}" = "--restore-test" ]; then
  restore_test=true
  shift
fi
base=${1:-http://127.0.0.1:${WEB_HOST_PORT:-8080}}
failures=0
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT

pass() { echo "ok    $1"; }
fail() { echo "FOUT  $1"; failures=$((failures + 1)); }

# fetch <path>: stores status in $status, headers in $tmp/headers, body in $tmp/body.
fetch() {
  status=$(curl -sS -o "$tmp/body" -D "$tmp/headers" -w '%{http_code}' "$base$1" 2>/dev/null) || status=000
}
header() { grep -i "^$1:" "$tmp/headers" | head -n 1 | cut -d: -f2- | tr -d '\r' | sed 's/^ *//'; }
expect() { # expect <description> <condition...>
  description=$1
  shift
  if "$@"; then pass "$description"; else fail "$description"; fi
}
body_has() { grep -q "$1" "$tmp/body"; }
header_has() { header "$1" | grep -qi "$2"; }
header_absent() { [ -z "$(header "$1")" ]; }
is_non_root_uid() { [ -n "$1" ] && [ "$1" != 0 ]; }

echo "Smoke test against $base"

fetch /up
expect "/up -> Laravel answers 200" [ "$status" = 200 ]
expect "/up -> nginx security headers" header_has X-Frame-Options DENY
expect "/up -> no X-Powered-By" header_absent X-Powered-By

fetch /api/status
expect "/api/status -> Laravel route answers 200" [ "$status" = 200 ]
expect "/api/status -> JSON body" body_has '"name"'

fetch /api/smoke-test-unknown
expect "/api/... -> Laravel answers 404" [ "$status" = 404 ]
expect "/api/... -> JSON, not HTML" header_has Content-Type application/json
expect "/api/... -> API content security policy" header_has Content-Security-Policy "default-src 'none'"

fetch /sanctum/csrf-cookie
expect "/sanctum/csrf-cookie -> Laravel answers 204" [ "$status" = 204 ]
expect "/sanctum/csrf-cookie -> sets XSRF-TOKEN" header_has Set-Cookie XSRF-TOKEN

fetch /api/health
expect "/api/health -> existing app answers 200" [ "$status" = 200 ]
expect "/api/health -> existing app is healthy" body_has '"ok":true'

fetch /
expect "/ -> existing app answers 200" [ "$status" = 200 ]
expect "/ -> HTML" header_has Content-Type text/html
expect "/ -> existing app's own security policy" header_has Content-Security-Policy "default-src"
expect "/ -> nginx version hidden" sh -c "! grep -qi '^server: nginx/' '$tmp/headers'"

fetch /app/inloggen/
expect "/app/inloggen/ -> existing CRM" [ "$status" = 200 ]
expect "/app/inloggen/ -> not the SPA shell" sh -c "[ \"$status\" != 000 ] && ! grep -q 'id=\"app\"' '$tmp/body'"

fetch /nieuw/
expect "/nieuw/ -> SPA shell" body_has 'id="app"'
expect "/nieuw/ -> SPA content security policy" header_has Content-Security-Policy "script-src 'self'"
expect "/nieuw/ -> not cached" header_has Cache-Control no-store

fetch /inloggen
expect "/inloggen -> SPA shell (login of the new stack)" body_has 'id="app"'

for path in /geen-toegang /wachtwoord-instellen /wachtwoord-herstellen /wachtwoord-vergeten /app /app/gebruikers /app/beheer/instellingen/organisatie/contact /app/paginas /app/paginas/ /app/paginas/nieuw /app/blog /app/blog/ /app/blog/nieuw /app/deelnemerslijsten /app/deelnemerslijsten/ /app/blog/00000000-0000-4000-8000-000000000000 /app/aanmeldingen /app/aanmeldingen/ /app/aanmeldingen/00000000-0000-4000-8000-000000000000 /app/berichten /app/betalingen /app/reizen /app/reizen/nieuw /app/faq /app/faq/categorieen /app/menus /app/lijstpaginas /app/doorverwijzingen /app/zoeken /app/infobrief /app/infobrief/00000000-0000-4000-8000-000000000000 /app/beheer/wachtrij /app/beheer/systeem /app/beheer/logboek /app/blog/categorieen-en-tags /app/blog/categorieen-en-tags/ /account /account/inloggen /account/registreren /account/bevestigen /account/wachtwoord-vergeten /account/wachtwoord-herstellen /account/reizen /account/gegevens /account/ /account/inloggen/ /account/reizen/ /account/gegevens/; do
  fetch "$path"
  expect "$path -> SPA shell" body_has 'id="app"'
done

for path in /betalen/00000000-0000-4000-8000-000000000000.abcdefghijklmnopqrstuv /betalen/00000000-0000-4000-8000-000000000000.abcdefghijklmnopqrstuv/klaar; do
  fetch "$path"
  expect "$path -> SPA shell (payment page of the visitor)" body_has 'id="app"'
done

fetch /app/paginas/12/
expect "/app/paginas/12/ -> still the existing CRM (numeric id of the old app)" sh -c "[ \"$status\" != 000 ] && ! grep -q 'id=\"app\"' '$tmp/body'"

fetch /sw.js
expect "/sw.js -> service worker of the SPA" body_has 'avanta-shell-'
expect "/sw.js -> not cached by the browser" header_has Cache-Control no-cache

fetch /nieuw/
asset=$(sed -n 's/.*src="\(\/spa-assets\/[^"]*\.js\)".*/\1/p' "$tmp/body" | head -n 1)
if [ -n "$asset" ]; then
  fetch "$asset"
  expect "$asset -> 200" [ "$status" = 200 ]
  expect "$asset -> cached immutable" header_has Cache-Control immutable
else
  fail "/nieuw/ -> no /spa-assets/*.js in the SPA shell"
fi

fetch /spa-assets/does-not-exist.js
expect "/spa-assets/ unknown file -> 404 from nginx" [ "$status" = 404 ]
expect "/spa-assets/ unknown file -> not cached for a year" header_absent Cache-Control

# Burst of 80 parallel requests: nginx must start answering 429 (limit 20/s, burst 40). An unknown path, so Laravel's
# own per-route throttle (e.g. on /api/status) is not used up for the next run.
limited=$(seq 1 80 | xargs -P 40 -I{} curl -s -o /dev/null -w '%{http_code}\n' "$base/api/smoke-test-burst" | grep -c '^429$' || true)
expect "/api/... -> rate limited under a burst ($limited x 429)" [ "$limited" -gt 0 ]

if $containers; then
  cd "$(dirname "$0")"
  for service in api worker scheduler web app backup; do
    uid=$(docker compose exec -T "$service" id -u 2>/dev/null | tr -d '\r')
    expect "$service runs as non-root (uid ${uid:-?})" is_non_root_uid "$uid"
    expect "$service has a read-only root filesystem" \
      sh -c "! docker compose exec -T $service sh -c 'touch /smoke-test' >/dev/null 2>&1"
  done

  # A one-off artisan command in the running api container (as the host tasks do) only reaches the database through
  # avanta-entrypoint, which turns the *_FILE secrets into environment variables; plain `exec` skips it.
  expect "api: artisan via exec + avanta-entrypoint reaches the database" \
    sh -c "docker compose exec -T api avanta-entrypoint php artisan migrate:status >/dev/null 2>&1"

  # The vault for sensitive fields has its master key (secret vault_master_key); without one this command fails.
  expect "api: the vault has a working master key" \
    sh -c "docker compose exec -T api avanta-entrypoint php artisan vault:rotate --dry-run >/dev/null 2>&1"

  # The public site calls the API for all its visitors: its fixed address is outside the limit per visitor.
  site_limited=$(docker compose exec -T app node -e "Promise.all(Array.from({ length: 80 }, () => fetch('http://web:${WEB_PORT:-8080}/api/smoke-test-burst').then((r) => r.status))).then((s) => console.log(s.filter((c) => c === 429).length))" 2>/dev/null | tr -d '\r')
  expect "app -> API calls of the public site are not rate limited (${site_limited:-?} x 429)" [ "$site_limited" = 0 ]

  # Access log: shortened addresses and no secret part of a payment link or of the preview of a draft.
  fetch /api/public/betalen/00000000-0000-4000-8000-000000000000.abcdefghijklmnopqrstuv
  fetch /voorbeeld/smoketestpreviewtoken/
  web_log=$(docker compose logs --no-log-prefix web 2>/dev/null)
  expect "web log -> payment token masked" sh -c "printf '%s' \"\$1\" | grep -q 'betalen/00000000-0000-4000-8000-000000000000.\*\*\*' && ! printf '%s' \"\$1\" | grep -q abcdefghijklmnopqrstuv" sh "$web_log"
  expect "web log -> preview token masked" sh -c "printf '%s' \"\$1\" | grep -q '/voorbeeld/\*\*\*/' && ! printf '%s' \"\$1\" | grep -q smoketestpreviewtoken" sh "$web_log"
  expect "web log -> addresses shortened" sh -c "! printf '%s' \"\$1\" | grep -Eq '^[0-9]+\.[0-9]+\.[0-9]+\.([1-9][0-9]*) - '" sh "$web_log"

  # Media: a file written by the API container (as Laravel would) is served read-only by nginx. Own directory, apart
  # from the real variants.
  docker compose exec -T api sh -c 'mkdir -p "$MEDIA_ROOT/_smoke-test" && printf "RIFF0000WEBP" > "$MEDIA_ROOT/_smoke-test/smoke-320.webp" \
    && printf "x" > "$MEDIA_ROOT/_smoke-test/.hidden" && chmod 0644 "$MEDIA_ROOT/_smoke-test/smoke-320.webp" "$MEDIA_ROOT/_smoke-test/.hidden"'
  fetch /api-media/_smoke-test/smoke-320.webp
  expect "/api-media/ file -> 200 from the media volume" [ "$status" = 200 ]
  expect "/api-media/ file -> image/webp" header_has Content-Type image/webp
  expect "/api-media/ file -> nosniff" header_has X-Content-Type-Options nosniff
  expect "/api-media/ file -> cached immutable" header_has Cache-Control immutable
  fetch /api-media/_smoke-test/
  expect "/api-media/ directory -> no listing ($status)" sh -c "[ $status = 404 ] || [ $status = 403 ]"
  fetch /api-media/_smoke-test/.hidden
  expect "/api-media/ hidden file -> 404" [ "$status" = 404 ]
  fetch /api-media/_smoke-test/missing.webp
  expect "/api-media/ unknown file -> 404" [ "$status" = 404 ]
  status=$(curl -s -o /dev/null -w '%{http_code}' -X POST "$base/api-media/_smoke-test/smoke-320.webp")
  expect "/api-media/ POST -> refused ($status)" [ "$status" = 403 ]
  expect "web cannot write the media volume" \
    sh -c "! docker compose exec -T web sh -c 'touch /srv/api-media/smoke-test' >/dev/null 2>&1"

  # SPA files of an earlier release stay available after an update.
  expect "web: files of this release are kept for later" \
    sh -c "docker compose exec -T web sh -c 'test -s /srv/spa-releases/current-release.txt && [ -n \"\$(ls /srv/spa-releases/spa-assets)\" ]'"
  docker compose exec -T web sh -c 'echo "earlier release" > /srv/spa-releases/spa-assets/smoke-test-old.js'
  fetch /spa-assets/smoke-test-old.js
  expect "/spa-assets/ -> file of an earlier release ($status)" body_has 'earlier release'
  docker compose exec -T web rm -f /srv/spa-releases/spa-assets/smoke-test-old.js
  fetch /spa-assets/smoke-test-old.js
  expect "/spa-assets/ -> unknown file is 404 ($status)" [ "$status" = 404 ]

  # Throwaway stack only: a table with about 700 kB of random text, so the dump is larger than a pipe buffer (as on a
  # real server) in the back-up, restore test and restore below.
  if $restore_test; then
    api_sql() { docker compose exec -T db psql -U avanta -d avanta_api -tAc "SET ROLE avanta_api; $1" | tail -n 1; }
    api_sql "CREATE TABLE smoke_test_filler AS SELECT gen_random_uuid()::text AS filler FROM generate_series(1, 20000)" >/dev/null
  fi

  # Back-up: make one now and check that both archives decrypt and contain the test file (writes nothing back).
  backup_output=$(docker compose exec -T backup avanta-backup now 2>&1)
  stamp=$(printf '%s\n' "$backup_output" | sed -n 's/.*back-up \([0-9]\{8\}-[0-9]\{6\}\) klaar.*/\1/p' | tail -n 1)
  expect "backup -> encrypted back-up made (${stamp:-none})" [ -n "$stamp" ]
  expect "backup -> no readable dump on the volume" \
    sh -c "! docker compose exec -T backup sh -c 'head -c 5 /backups/api-$stamp.dump.gpg' | grep -q PGDMP"
  expect "backup -> archives decrypt and contain the media file" \
    sh -c "docker compose exec -T backup avanta-backup verify '$stamp' | grep -q '_smoke-test/smoke-320.webp'"
  expect "backup -> restore test into the scratch database passes" \
    sh -c "docker compose exec -T backup avanta-backup restore-test >/dev/null 2>&1 && docker compose exec -T backup cat /backups/restore-test.json | grep -q '\"state\":\"geslaagd\"'"

  # The monitoring of the CRM sees that outcome.
  expect "api: reads the outcome of the back-up" \
    sh -c "docker compose exec -T api cat /backup-status/backup.json | grep -q '\"ok\":true'"
  expect "api: reads the outcome of the restore test" \
    sh -c "docker compose exec -T api cat /backup-status/restore-test.json | grep -q '\"state\":\"geslaagd\"'"
  expect "api: cannot change the outcome of the back-up" \
    sh -c "! docker compose exec -T api sh -c 'touch /backup-status/x' >/dev/null 2>&1"

  # Optional, destructive: put the back-up back into the running stack (see the header).
  if $restore_test; then
    docker compose exec -T api rm -f "/var/www/html/storage/app/media/_smoke-test/smoke-320.webp"
    # A table that is newer than the back-up (as after an update with a migration), pointing at a table in it.
    api_sql "CREATE TABLE smoke_test_newer (user_id uuid REFERENCES users (id))" >/dev/null
    docker compose stop api worker scheduler >/dev/null 2>&1
    expect "backup-restore -> database and media put back" \
      docker compose --profile restore run --rm -T backup-restore restore "$stamp"
    expect "backup-restore -> table newer than the back-up is gone" [ "$(api_sql "SELECT to_regclass('public.smoke_test_newer') IS NULL")" = t ]
    expect "backup-restore -> large table is complete" [ "$(api_sql "SELECT count(*) FROM smoke_test_filler")" = 20000 ]
    api_sql "DROP TABLE IF EXISTS smoke_test_filler" >/dev/null
    expect "migrate after the restore" docker compose run --rm -T migrate
    docker compose up -d --no-build --wait --wait-timeout 180 api worker scheduler web >/dev/null 2>&1
    owner=$(docker compose exec -T api stat -c %U /var/www/html/storage/app/media/_smoke-test/smoke-320.webp 2>/dev/null | tr -d '\r')
    expect "backup-restore -> media file back with its owner (${owner:-missing})" [ "$owner" = www-data ]
    # api can come back on another address; nginx looks it up again within 10 seconds (resolver ... valid=10s).
    for _ in 1 2 3 4 5 6 7 8 9 10; do
      fetch /up
      [ "$status" = 200 ] && break
      sleep 3
    done
    expect "/up -> Laravel healthy after the restore ($status)" [ "$status" = 200 ]
  fi
  # Remove only the test's own files; its directory name can never be a variant directory (two hex characters).
  docker compose exec -T api sh -c 'rm -f "$MEDIA_ROOT/_smoke-test/smoke-320.webp" "$MEDIA_ROOT/_smoke-test/.hidden"; rmdir "$MEDIA_ROOT/_smoke-test" 2>/dev/null || true'
fi

if [ "$failures" -gt 0 ]; then
  echo "$failures check(s) failed"
  exit 1
fi
echo "All checks passed"
