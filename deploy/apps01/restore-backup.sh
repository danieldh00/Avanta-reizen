#!/usr/bin/env bash
# Zet een versleutelde back-up terug in de database van deze stack (docs/DRAAIBOEK-VPS-VERHUIZING.md).
# Draait als root op de server met de stack (apps01 of een nieuwe VPS):
#   sudo bash /opt/apps/avanta/repo/deploy/apps01/restore-backup.sh avanta-JJJJMMDD-UUMMSS.dump.enc   (staat al op de server)
#   sudo bash /opt/apps/avanta/repo/deploy/apps01/restore-backup.sh /pad/naar/avanta-….dump.enc        (download of Drive)
# Stappen: (1) ontsleutelen in het datavolume (de tag wordt gecontroleerd; een andere hoofdsleutel of beschadiging stopt
# hier), (2) een veiligheidsback-up van de huidige stand (daarna pas: die ruimt back-ups ouder dan de bewaartermijn op,
# dus ook een oude back-up die net van Google Drive is gekomen), (3) app stoppen, (4) alles in één transactie
# terugzetten, (5) de ontsleutelde dump wissen en de app starten. Mislukt stap 4, dan blijft de database zoals hij was.
# Zonder vraag: HERSTEL_JA=1. Mislukt de veiligheidsback-up, dan stopt het script; alleen met
# ZONDER_VEILIGHEIDSBACKUP=1 gaat het toch door (bijv. een nieuwe server waar nog niets te bewaren is).
set -euo pipefail

BASE_DIR="${BASE_DIR:-/opt/apps/avanta}"
STACK_DIR="$BASE_DIR/repo/deploy/apps01"
die() { echo "FOUT: $*" >&2; exit 1; }
[ "$(id -u)" -eq 0 ] || die "draai dit als root (sudo)"
[ $# -eq 1 ] || die "gebruik: restore-backup.sh <naam of pad van de back-up>"
cd "$STACK_DIR"

source_arg="$1"
name="$(basename "$source_arg")"
[[ "$name" =~ ^avanta-[0-9]{8}-[0-9]{6}\.dump\.enc$ ]] || die "geen back-upnaam: $name (verwacht avanta-JJJJMMDD-UUMMSS.dump.enc)"
docker compose ps --status running --services | grep -qx app || die "de app draait niet; start eerst de stack (docker compose up -d)"

if [ -f "$source_arg" ]; then
  echo "Back-up naar het datavolume kopiëren..."
  # Als de gebruiker van de app wegschrijven (de container heeft geen rechten om eigenaren te wijzigen).
  docker compose exec -T app sh -c 'cat > "/data/backups/$1"' sh "$name" < "$source_arg"
fi
docker compose exec -T app test -f "/data/backups/$name" || die "$name staat niet in /data/backups (geef het volledige pad)"

if [ "${HERSTEL_JA:-}" != "1" ]; then
  echo "Dit vervangt ALLE gegevens in de database door die uit $name."
  read -r -p "Typ HERSTEL om door te gaan: " answer
  [ "$answer" = "HERSTEL" ] || die "afgebroken"
fi

# De ontsleutelde dump nooit laten staan, ook niet als het script halverwege stopt.
remove_dump() {
  docker compose exec -T app rm -f /data/backups/.herstel.dump /data/backups/.herstel.dump.part >/dev/null 2>&1 \
    || docker compose run --rm --no-deps -T --entrypoint rm app -f /data/backups/.herstel.dump /data/backups/.herstel.dump.part >/dev/null 2>&1 \
    || echo "Let op: verwijder /data/backups/.herstel.dump handmatig uit het datavolume." >&2
}
trap remove_dump EXIT

echo "1/5 Ontsleutelen en controleren..."
docker compose exec -T app rm -f /data/backups/.herstel.dump
docker compose exec -T app node src/backup/cli.js decrypt "$name" /data/backups/.herstel.dump

echo "2/5 Veiligheidsback-up van de huidige stand..."
if ! docker compose exec -T app node src/backup/cli.js create --update; then
  [ "${ZONDER_VEILIGHEIDSBACKUP:-}" = "1" ] \
    || die "veiligheidsback-up mislukt; er is niets veranderd. Alleen als er niets te bewaren is: ZONDER_VEILIGHEIDSBACKUP=1"
  echo "Waarschuwing: veiligheidsback-up mislukt; doorgaan omdat ZONDER_VEILIGHEIDSBACKUP=1." >&2
fi

echo "3/5 App stoppen..."
docker compose stop app

echo "4/5 Terugzetten (één transactie)..."
# Het schema public gaat eerst leeg: tabellen die nieuwer zijn dan de back-up staan anders in de weg (pg_restore --clean
# kent alleen wat in de back-up zit). COMMIT volgt pas als pg_restore helemaal klaar is; anders draait psql alles terug.
restore_sql='
set -o pipefail
url="${DATABASE_URL:-$(cat "$DATABASE_URL_FILE")}"
dump=/data/backups/.herstel.dump
list=/tmp/herstel.lijst
status=0
pg_restore --list "$dump" | sed "/ SCHEMA - public /d" > "$list" && {
  echo "BEGIN; SET LOCAL client_min_messages = warning; DROP SCHEMA IF EXISTS public CASCADE; CREATE SCHEMA public;"
  pg_restore --no-owner --no-acl --use-list="$list" --file=- "$dump" && echo "COMMIT;"
} | psql --no-psqlrc --quiet --set=ON_ERROR_STOP=1 "$url" > /dev/null || status=$?
rm -f "$dump" "$list"
exit $status'
status=0
docker compose run --rm --no-deps -T --entrypoint sh app -c "$restore_sql" || status=$?

echo "5/5 App starten..."
docker compose start app
port="$(sed -n 's/^APP_PORT=//p' .env)"; port="${port:-3400}"
for _ in $(seq 1 45); do
  curl -fsS "http://127.0.0.1:$port/api/health" >/dev/null 2>&1 && break
  sleep 2
done
curl -fsS "http://127.0.0.1:$port/api/health" >/dev/null 2>&1 || die "app niet gezond na het terugzetten; zie: docker compose logs --tail 50 app"
[ "$status" -eq 0 ] || die "terugzetten mislukt (code $status); de database is ongewijzigd en de app draait weer"
echo "Klaar: $name is teruggezet en de app is gezond."
