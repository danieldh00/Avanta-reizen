#!/bin/bash
# Back-up of the new stack: the Laravel database (avanta_api) and the photo variants of the media library (the only
# copy, see ops/README.md). Every run writes two files to /backups, each encrypted with GnuPG
# (AES-256, integrity check) using the passphrase in BACKUP_KEY_FILE; nothing is written to disk unencrypted:
#   api-JJJJMMDD-UUMMSS.dump.gpg        pg_dump (custom format) of avanta_api
#   api-JJJJMMDD-UUMMSS-media.tar.gpg   tar of the media volume
# Commands:
#   schedule        (default) one back-up at start when the newest is older than a day, then daily at BACKUP_AT
#   now             one back-up, then stop
#   list            the back-ups on the volume
#   verify STAMP    decrypt back-up STAMP and check both archives without writing anything (prints the media files)
#   restore STAMP   put back-up STAMP (JJJJMMDD-UUMMSS) back: database (--clean) and media; service backup-restore
set -euo pipefail

backup_dir=/backups
media_dir=/media
keep_days="${BACKUP_KEEP_DAYS:-14}"
backup_at="${BACKUP_AT:-03:15}"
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

# Every step is checked explicitly: the scheduler calls this in an `||` list, where `set -e` does not apply.
# Files are written as .part and only get their final name when the whole pipeline succeeded.
create_backup() {
  local stamp dump media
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
  if ! tar --create --file=- --directory="$media_dir" . | encrypt "$media.part"; then
    rm -f "$dump.part" "$media.part"
    log "FOUT: media niet leesbaar of tar mislukt"
    return 1
  fi
  mv "$dump.part" "$dump" && mv "$media.part" "$media" || return 1
  find "$backup_dir" -maxdepth 1 -name 'api-*.gpg' -type f -mtime +"$keep_days" -print -delete | sed 's/^/[backup] verwijderd: /'
  find "$backup_dir" -maxdepth 1 -name '*.part' -type f -mmin +60 -delete
  log "back-up $stamp klaar ($(du -ch "$dump" "$media" | tail -n 1 | cut -f1))"
}

newest_is_recent() { # true when a complete back-up younger than a day exists
  [ -n "$(find "$backup_dir" -maxdepth 1 -name 'api-*-media.tar.gpg' -type f -mmin -1440 -print -quit)" ]
}

seconds_until_next_run() {
  local next
  next="$(date -d "today $backup_at" +%s)"
  [ "$next" -gt "$(date +%s)" ] || next="$(date -d "tomorrow $backup_at" +%s)"
  echo $((next - $(date +%s)))
}

schedule() {
  newest_is_recent || create_backup || log "FOUT: back-up mislukt; volgende poging om $backup_at"
  while true; do
    sleep "$(seconds_until_next_run)" &
    wait $!
    create_backup || log "FOUT: back-up mislukt; volgende poging morgen om $backup_at"
  done
}

restore() {
  local stamp=$1 dump media
  [[ "$stamp" =~ ^[0-9]{8}-[0-9]{6}$ ]] || die "verwacht JJJJMMDD-UUMMSS, kreeg: $stamp"
  dump="$backup_dir/api-$stamp.dump.gpg"
  media="$backup_dir/api-$stamp-media.tar.gpg"
  [ -f "$dump" ] && [ -f "$media" ] || die "back-up $stamp is niet compleet op het volume (zie: list)"
  log "terugzetten $stamp: database"
  decrypt "$dump" | pg_restore --clean --if-exists --no-owner --no-acl --single-transaction --dbname="$PGDATABASE"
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
  decrypt "$dump" | pg_restore --list > /dev/null || die "database-archief $stamp onleesbaar"
  decrypt "$media" | tar --list --file=- || die "media-archief $stamp onleesbaar"
  log "back-up $stamp leesbaar"
}

trap 'exit 0' TERM INT
command="${1:-schedule}"
case "$command" in
  schedule) load_secrets; schedule ;;
  now) load_secrets; create_backup ;;
  list) ls -l "$backup_dir" ;;
  verify) [ $# -eq 2 ] || die "gebruik: verify JJJJMMDD-UUMMSS"; load_secrets; verify "$2" ;;
  restore) [ $# -eq 2 ] || die "gebruik: restore JJJJMMDD-UUMMSS"; load_secrets; restore "$2" ;;
  *) die "onbekend commando: $command (schedule, now, list, verify STAMP, restore STAMP)" ;;
esac
