#!/bin/bash
# Back-up of the new stack: the Laravel database (avanta_api) and the photo variants of the media library (the only
# copy, see ops/README.md). Every run writes two files to /backups, each encrypted with GnuPG
# (AES-256, integrity check) using the passphrase in BACKUP_KEY_FILE; nothing is written to disk unencrypted:
#   api-JJJJMMDD-UUMMSS.dump.gpg        pg_dump (custom format) of avanta_api
#   api-JJJJMMDD-UUMMSS-media.tar.gpg   tar of the media volume (a hard link to the previous one when no photo changed)
# Commands:
#   schedule        (default) one back-up at start when the newest is older than a day, then daily at BACKUP_AT
#   now             one back-up, then stop
#   list            the back-ups on the volume
#   verify STAMP    decrypt back-up STAMP and check both archives without writing anything (prints the media files)
#   restore STAMP   put back-up STAMP (JJJJMMDD-UUMMSS) back: database (emptied first, all or nothing) and media; service
#                   backup-restore, with api, worker and scheduler stopped (ops/README.md)
#   restore-test    put the newest back-up into the scratch database RESTORE_TEST_DB, compare the rows per table and
#                   the number of media files with the live ones, empty the scratch database again and write the
#                   outcome to /backups/restore-test.json; `schedule` runs it every RESTORE_TEST_EVERY_DAYS days
set -euo pipefail

backup_dir=/backups
media_dir=/media
keep_days="${BACKUP_KEEP_DAYS:-14}"
backup_at="${BACKUP_AT:-03:15}"
restore_test_db="${RESTORE_TEST_DB:-avanta_api_restoretest}"
restore_test_every_days="${RESTORE_TEST_EVERY_DAYS:-7}"
restore_test_file="$backup_dir/restore-test.json"
# Outcome of the last back-up and restore test for the monitoring of the CRM (read-only there): times and counts only.
status_dir="${BACKUP_STATUS_DIR:-/status}"
media_state_file="$backup_dir/.media-state"
# Pruning never leaves fewer complete back-ups than this, however old they are.
keep_minimum=3
# A table differs when its row count changed by more than both tolerances since the back-up (data keeps changing).
row_tolerance_pct=25
row_tolerance_min=20

count_differs() { # count_differs A B: true when A and B differ by more than both tolerances
  local difference=$(($1 > $2 ? $1 - $2 : $2 - $1)) largest=$(($1 > $2 ? $1 : $2))
  [ "$difference" -gt "$row_tolerance_min" ] && [ $((difference * 100)) -gt $((largest * row_tolerance_pct)) ]
}
export TZ="${TZ:-Europe/Amsterdam}"
export GNUPGHOME=/tmp/gnupg
export PGHOST="${PGHOST:-db}" PGDATABASE="${PGDATABASE:-avanta_api}" PGUSER="${PGUSER:-avanta_api}"

log() { echo "[backup] $(date '+%Y-%m-%d %H:%M:%S') $*"; }
die() { log "FOUT: $*" >&2; exit 1; }

# Reads the secrets from their files into this process only (never into the container environment or the log).
load_secrets() {
  [ -s "${BACKUP_KEY_FILE:-}" ] || die "BACKUP_KEY_FILE ontbreekt of is leeg"
  [ -s "${PGPASSWORD_FILE:-}" ] || die "PGPASSWORD_FILE ontbreekt of is leeg"
  PGPASSWORD="$(cat "$PGPASSWORD_FILE")"
  export PGPASSWORD
  mkdir -p -m 700 "$GNUPGHOME"
}

encrypt() { # encrypt OUTPUT: stdin -> OUTPUT (encrypted)
  gpg --batch --quiet --yes --pinentry-mode loopback --passphrase-file "$BACKUP_KEY_FILE" \
    --symmetric --cipher-algo AES256 --compress-algo none --output "$1"
}

decrypt() { # decrypt INPUT: INPUT -> stdout
  gpg --batch --quiet --pinentry-mode loopback --passphrase-file "$BACKUP_KEY_FILE" --decrypt "$1"
}

# publish_status OK: writes backup.json (did the last attempt succeed, when was the last complete back-up) and copies the
# outcome of the restore test. Readable for the other containers. A problem here never stops a back-up.
publish_status() {
  local newest last=""
  [ -d "$status_dir" ] || return 0
  newest="$(newest_stamp)"
  [ -z "$newest" ] || last="$(date -Iseconds -d "${newest:0:8} ${newest:9:2}:${newest:11:2}:${newest:13:2}")"
  printf '{"ok":%s,"lastSuccess":"%s"}\n' "$1" "$last" > "$status_dir/backup.json.part" \
    && chmod 644 "$status_dir/backup.json.part" && mv "$status_dir/backup.json.part" "$status_dir/backup.json" \
    || log "FOUT: stand voor de bewaking niet geschreven"
  [ ! -f "$restore_test_file" ] || install -m 644 "$restore_test_file" "$status_dir/restore-test.json" || true
}

# One back-up with its outcome for the monitoring.
backup_now() {
  if create_backup; then publish_status true; else publish_status false; return 1; fi
}

complete_stamps() { # stamps of the complete back-ups (database and media), oldest first
  local media stamp
  for media in "$backup_dir"/api-*-media.tar.gpg; do
    stamp="$(basename "$media" -media.tar.gpg)"
    stamp="${stamp#api-}"
    if [[ "$stamp" =~ ^[0-9]{8}-[0-9]{6}$ ]] && [ -f "$backup_dir/api-$stamp.dump.gpg" ]; then echo "$stamp"; fi
  done | sort
}

# Removes what is older than BACKUP_KEEP_DAYS, except the newest complete back-ups. By the date in the name: linked
# media archives share one modification time. Runs before a new back-up, so a full disk frees itself.
prune() {
  local limit kept file stamp
  limit="$(date -d "-$keep_days days" +%Y%m%d-%H%M%S)"
  kept=" $(complete_stamps | tail -n "$keep_minimum" | tr '\n' ' ')"
  for file in "$backup_dir"/api-*.gpg; do
    stamp="$(basename "$file" | sed -n 's/^api-\([0-9]\{8\}-[0-9]\{6\}\)[.-].*/\1/p')"
    [ -n "$stamp" ] && [[ "$stamp" < "$limit" ]] && [[ "$kept" != *" $stamp "* ]] || continue
    rm -f "$file" && log "verwijderd: $(basename "$file")"
  done
  find "$backup_dir" -maxdepth 1 -name '*.part' -type f -mmin +60 -delete
}

media_state() { # one hash over every media file (path, size, time, owner, mode) and the passphrase in use
  { find "$media_dir" -printf '%P %y %s %T@ %U:%G %m\n' | LC_ALL=C sort && sha256sum < "$BACKUP_KEY_FILE"; } | sha256sum | cut -d' ' -f1
}

# Writes the media archive. No photo changed since the newest back-up: a hard link to that archive (no extra space).
archive_media() { # archive_media OUTPUT STATE
  local previous
  previous="$(newest_stamp)"
  if [ -n "$previous" ] && [ "$(cat "$media_state_file" 2>/dev/null)" = "$previous $2" ] \
    && ln "$backup_dir/api-$previous-media.tar.gpg" "$1"; then
    log "media ongewijzigd sinds $previous"
    return 0
  fi
  tar --create --file=- --directory="$media_dir" . | encrypt "$1"
}

# Every step is checked explicitly: the scheduler calls this in an `||` list, where `set -e` does not apply.
# Files are written as .part and only get their final name when the whole pipeline succeeded.
create_backup() {
  local stamp dump media state
  prune
  stamp="$(date +%Y%m%d-%H%M%S)"
  dump="$backup_dir/api-$stamp.dump.gpg"
  media="$backup_dir/api-$stamp-media.tar.gpg"
  umask 077
  log "back-up $stamp: database"
  if ! pg_dump --format=custom --no-owner --no-acl | encrypt "$dump.part"; then
    rm -f "$dump.part"
    log "FOUT: pg_dump mislukt"
    return 1
  fi
  log "back-up $stamp: media"
  if ! state="$(media_state)" || ! archive_media "$media.part" "$state"; then
    rm -f "$dump.part" "$media.part"
    log "FOUT: media niet leesbaar of tar mislukt"
    return 1
  fi
  mv "$dump.part" "$dump" && mv "$media.part" "$media" && echo "$stamp $state" > "$media_state_file" || return 1
  log "back-up $stamp klaar ($(du -ch "$dump" "$media" | tail -n 1 | cut -f1))"
}

newest_is_recent() { # true when a complete back-up younger than a day exists
  [[ "$(newest_stamp)" > "$(date -d '-1 day' +%Y%m%d-%H%M%S)" ]]
}

last_attempt_failed() { grep -q '"ok":false' "$status_dir/backup.json" 2>/dev/null; }

seconds_until_next_run() {
  local next
  next="$(date -d "today $backup_at" +%s)"
  [ "$next" -gt "$(date +%s)" ] || next="$(date -d "tomorrow $backup_at" +%s)"
  echo $((next - $(date +%s)))
}

schedule() {
  # After a failed attempt a restart tries again at once; it never just reports that all is well.
  if newest_is_recent && ! last_attempt_failed; then publish_status true; else backup_now; fi || log "FOUT: back-up mislukt; volgende poging om $backup_at"
  while true; do
    sleep "$(seconds_until_next_run)" &
    wait $!
    backup_now || log "FOUT: back-up mislukt; volgende poging morgen om $backup_at"
    restore_test_due && { locked_restore_test || true; }
  done
}

# Table of contents of a dump. pg_restore --list stops after it; the rest is read too, or gpg fails with a broken pipe
# on every dump that is larger than the pipe buffer. Reading to the end also makes gpg check the whole file.
list_dump() { decrypt "$1" | { pg_restore --list && cat > /dev/null; }; }

# Puts a dump into a database in one transaction: schema public is emptied first, so tables that are newer than the
# back-up do not get in the way (pg_restore --clean only drops what is in the dump). COMMIT is only sent when decrypting
# and pg_restore both succeeded; otherwise psql reaches the end without it and everything is rolled back.
restore_database() { # restore_database DUMP DATABASE
  local contents
  contents="$(mktemp)"
  # The dump may create schema public itself; that entry is left out.
  if ! list_dump "$1" | sed '/ SCHEMA - public /d' > "$contents"; then
    rm -f "$contents"
    return 1
  fi
  {
    echo "BEGIN; SET LOCAL lock_timeout = '30s'; SET LOCAL client_min_messages = warning;"
    echo 'DROP SCHEMA IF EXISTS public CASCADE; CREATE SCHEMA public;'
    decrypt "$1" | pg_restore --no-owner --no-acl --use-list="$contents" --file=- && echo 'COMMIT;'
  } | psql --no-psqlrc --quiet --set=ON_ERROR_STOP=1 --dbname="$2" > /dev/null
  local result=$?
  rm -f "$contents"
  return "$result"
}

restore() {
  local stamp=$1 dump media
  [[ "$stamp" =~ ^[0-9]{8}-[0-9]{6}$ ]] || die "verwacht JJJJMMDD-UUMMSS, kreeg: $stamp"
  dump="$backup_dir/api-$stamp.dump.gpg"
  media="$backup_dir/api-$stamp-media.tar.gpg"
  [ -f "$dump" ] && [ -f "$media" ] || die "back-up $stamp is niet compleet op het volume (zie: list)"
  # Media archive first: a damaged one stops here, before the database changes.
  decrypt "$media" | tar --list --file=- > /dev/null || die "media-archief $stamp onleesbaar; er is niets veranderd"
  log "terugzetten $stamp: database"
  restore_database "$dump" "$PGDATABASE" || die "database niet teruggezet; de database is ongewijzigd"
  log "terugzetten $stamp: media (bestaande bestanden met dezelfde naam worden overschreven)"
  decrypt "$media" | tar --extract --file=- --directory="$media_dir" --same-owner --same-permissions
  log "terugzetten $stamp klaar"
}

verify() {
  local stamp=$1 dump media
  [[ "$stamp" =~ ^[0-9]{8}-[0-9]{6}$ ]] || die "verwacht JJJJMMDD-UUMMSS, kreeg: $stamp"
  dump="$backup_dir/api-$stamp.dump.gpg"
  media="$backup_dir/api-$stamp-media.tar.gpg"
  [ -f "$dump" ] && [ -f "$media" ] || die "back-up $stamp is niet compleet op het volume (zie: list)"
  list_dump "$dump" > /dev/null || die "database-archief $stamp onleesbaar"
  decrypt "$media" | tar --list --file=- || die "media-archief $stamp onleesbaar"
  log "back-up $stamp leesbaar"
}

newest_stamp() { # stamp of the newest complete back-up, empty when there is none
  complete_stamps | tail -n 1
}

# True when the last restore test failed (try again at the next daily run), is older than RESTORE_TEST_EVERY_DAYS or
# never ran.
restore_test_due() {
  grep -q '"state":"mislukt"' "$restore_test_file" 2>/dev/null \
    || [ -z "$(find "$restore_test_file" -mmin -$((restore_test_every_days * 1440 - 60)) -print 2>/dev/null)" ]
}

row_counts() { # row_counts DATABASE: "table count" per line for every table in schema public, sorted by table
  local query
  query="$(psql --no-psqlrc -At -d "$1" -c "SELECT string_agg(format('SELECT %L, count(*) FROM public.%I', table_name, table_name), ' UNION ALL ') FROM information_schema.tables WHERE table_schema = 'public' AND table_type = 'BASE TABLE'")" || return 1
  [ -n "$query" ] || return 0
  psql --no-psqlrc -At -F ' ' -d "$1" -c "$query" | sort
}

# Compares two row-count lists ("table count" per line) and prints at most ten differences as JSON objects.
row_differences() {
  awk -v pct="$row_tolerance_pct" -v min="$row_tolerance_min" '
    FNR == NR { if ($1 ~ /^[a-z0-9_]+$/) restored[$1] = $2 + 0; next }
    { if ($1 ~ /^[a-z0-9_]+$/) live[$1] = $2 + 0 }
    END {
      for (table in live) names[table] = 1
      for (table in restored) names[table] = 1
      count = 0
      for (table in names) {
        r = (table in restored) ? restored[table] : "null"
        l = (table in live) ? live[table] : "null"
        if (r != "null" && l != "null") {
          diff = r > l ? r - l : l - r
          big = r > l ? r : l
          if (diff <= min || diff * 100 <= big * pct) continue
        }
        if (count < 10) printf "%s{\"table\":\"%s\",\"restored\":%s,\"live\":%s}", (count ? "," : ""), table, r, l
        count++
      }
    }' "$1" "$2"
}

write_restore_result() { # write_restore_result STATE STAMP STARTED TABLES MEDIA_FILES DIFFERENCES MESSAGE
  umask 077
  printf '{"state":"%s","backup":"%s","started":"%s","finished":"%s","tables":%s,"mediaFiles":%s,"differences":[%s],"message":"%s"}\n' \
    "$1" "$2" "$3" "$(date -Iseconds)" "${4:-0}" "${5:-0}" "$6" "$7" > "$restore_test_file.part" \
    && mv "$restore_test_file.part" "$restore_test_file" \
    && [ -d "$status_dir" ] && install -m 644 "$restore_test_file" "$status_dir/restore-test.json"
  if [ "$1" = mislukt ]; then
    log "FOUT: hersteltest ${2:-zonder back-up} mislukt: $7"
  else
    log "hersteltest $2: $1${7:+ ($7)}"
  fi
}

empty_restore_test_db() { # removes every restored table, so no copy of the data stays behind
  psql --no-psqlrc --quiet -d "$restore_test_db" -c 'SET client_min_messages = warning; DROP SCHEMA IF EXISTS public CASCADE; CREATE SCHEMA public;' >/dev/null
}

# The weekly restore test: the newest back-up goes into a scratch database (never the live one), which is emptied again
# afterwards. Every failure is written to restore-test.json with state "mislukt" and returns 1.
restore_test() {
  local stamp started work restored live differences tables media_files live_files state message
  started="$(date -Iseconds)"
  stamp="$(newest_stamp)"
  # Never die here: in the scheduler that would also stop the daily back-ups.
  if [ "$restore_test_db" = "$PGDATABASE" ]; then
    write_restore_result mislukt "" "$started" 0 0 "" "RESTORE_TEST_DB mag niet de echte database zijn"
    return 1
  fi
  if [ -z "$stamp" ]; then
    write_restore_result mislukt "" "$started" 0 0 "" "geen back-up op het volume"
    return 1
  fi
  # Start from an empty scratch database: a run that was cut off (restart during pg_restore) leaves tables behind,
  # which would otherwise stay until a later run and count as differences.
  if ! empty_restore_test_db; then
    write_restore_result mislukt "$stamp" "$started" 0 0 "" "wegwerpdatabase $restore_test_db niet leeggemaakt voor het terugzetten"
    return 1
  fi
  work="$(mktemp -d)"
  log "hersteltest $stamp: database terugzetten in $restore_test_db"
  if ! restore_database "$backup_dir/api-$stamp.dump.gpg" "$restore_test_db"; then
    empty_restore_test_db || true
    rm -rf "$work"
    write_restore_result mislukt "$stamp" "$started" 0 0 "" "terugzetten van de database mislukt"
    return 1
  fi
  restored="$work/restored"
  live="$work/live"
  if ! row_counts "$restore_test_db" > "$restored" || ! row_counts "$PGDATABASE" > "$live"; then
    empty_restore_test_db || true
    rm -rf "$work"
    write_restore_result mislukt "$stamp" "$started" 0 0 "" "tellen van de rijen mislukt"
    return 1
  fi
  if ! empty_restore_test_db || [ -n "$(row_counts "$restore_test_db")" ]; then
    rm -rf "$work"
    write_restore_result mislukt "$stamp" "$started" 0 0 "" "wegwerpdatabase $restore_test_db niet leeggemaakt"
    return 1
  fi
  tables="$(wc -l < "$restored" | tr -d ' ')"
  differences="$(row_differences "$restored" "$live")"
  rm -rf "$work"
  log "hersteltest $stamp: media controleren"
  if ! media_files="$(decrypt "$backup_dir/api-$stamp-media.tar.gpg" | tar --list --file=- | { grep -v '/$' || true; } | wc -l | tr -d ' ')"; then
    # Do not link the next back-up to a damaged archive.
    rm -f "$media_state_file"
    write_restore_result mislukt "$stamp" "$started" "$tables" 0 "$differences" "media-archief onleesbaar"
    return 1
  fi
  live_files="$(find "$media_dir" -type f | wc -l | tr -d ' ')"
  state=geslaagd
  message=""
  if [ "$tables" -eq 0 ]; then
    state=mislukt
    message="de teruggezette database heeft geen tabellen"
  elif [ -n "$differences" ]; then
    state=waarschuwing
    message="aantal rijen wijkt sterk af van nu"
  elif count_differs "$media_files" "$live_files"; then
    state=waarschuwing
    message="aantal mediabestanden ($media_files) wijkt sterk af van nu ($live_files)"
  fi
  write_restore_result "$state" "$stamp" "$started" "$tables" "$media_files" "$differences" "$message"
  [ "$state" != mislukt ]
}

# One restore test at a time (the weekly one and a manual run share the scratch database).
locked_restore_test() {
  local lock_fd
  exec {lock_fd}> "$backup_dir/restore-test.lock"
  if ! flock -n "$lock_fd"; then
    log "hersteltest loopt al; deze keer overgeslagen"
    exec {lock_fd}>&-
    return 1
  fi
  restore_test
  local result=$?
  exec {lock_fd}>&-
  return "$result"
}

trap 'exit 0' TERM INT
command="${1:-schedule}"
case "$command" in
  schedule) load_secrets; schedule ;;
  now) load_secrets; backup_now ;;
  list) ls -l "$backup_dir" ;;
  verify) [ $# -eq 2 ] || die "gebruik: verify JJJJMMDD-UUMMSS"; load_secrets; verify "$2" ;;
  restore) [ $# -eq 2 ] || die "gebruik: restore JJJJMMDD-UUMMSS"; load_secrets; restore "$2" ;;
  restore-test) load_secrets; locked_restore_test ;;
  *) die "onbekend commando: $command (schedule, now, list, verify STAMP, restore STAMP, restore-test)" ;;
esac
