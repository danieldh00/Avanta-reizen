#!/usr/bin/env bash
# Vaste servertaken voor de Avanta-testomgeving op apps01: bediening VANAF DE PROXMOX-HOST (pve), als root.
#
#   bash servertaken.sh                  status (standaard): alleen lezen, met samenvatting
#   bash servertaken.sh status           idem
#   bash servertaken.sh logs [uren]      foutregels van de app (standaard 24 uur; geen persoonsgegevens, die logt de app niet)
#   bash servertaken.sh update           nu bijwerken naar de nieuwste commit van main (back-up, onderhoudsmodus, terugval)
#   bash servertaken.sh openstaand       voert alle nog openstaande servertaken uit (de afvinklijst in Beheer > Servertaken)
#                                        en onthoudt op de server welke gedaan zijn (met TASKS_REF=<volledige commit>)
#   bash servertaken.sh beheerder-herstel <e-mailadres>
#                                        weer toegang voor een beheerder die er niet meer in komt: tijdelijk wachtwoord,
#                                        tweestapsverificatie uit + activatiecode, sessies weg (app/src/crm/cli.js)
#   bash servertaken.sh nieuw-crm-beheerder <e-mailadres>
#                                        toegang tot het nieuwe CRM (/inloggen): nieuwe of bestaande gebruiker wordt
#                                        beheerder met een tijdelijk wachtwoord, tweestapsverificatie uit, sessies weg
#                                        (backend: php artisan user:admin-access)
#   bash servertaken.sh testdata [vullen|opnieuw|verwijderen]
#                                        verzonnen testdata in de database (standaard vullen; app/src/dev/seed/cli.js);
#                                        weigert op het productiedomein en als zoekmachines de site mogen indexeren
#   bash servertaken.sh sleutel-roteren  nieuwe hoofdsleutel: eerst een back-up, dan een nieuwe AVANTA_MASTER_KEY in .env
#                                        (de oude naar AVANTA_MASTER_KEY_PREVIOUS), app herstarten en alles opnieuw
#                                        versleutelen (app/src/security/key-rotation-cli.js); toont nooit een sleutel
#   bash servertaken.sh schijf           schijfruimte per onderdeel (Docker, back-ups, foto's, database, logs) en daarna,
#                                        na bevestiging de Docker-buildcache ouder dan 7 dagen (hele server) opruimen
#   bash servertaken.sh help             deze uitleg
#
# Het vaste commando voor Daniël staat in de app (Beheer > Systeem > Servertaken); het haalt de nieuwste commit van main
# op, pint dit script op die commit en geeft hem mee als TASKS_REF. Daniël typt dus nooit losse servercommando's.
#
# Servertaken (openstaand): de lijst staat in de app (app/src/system/host-tasks.js, `HOST_TASKS`); elke taak heeft
# hieronder een functie `hosttask_<id met underscores>` en een regel in HOST_TASK_IDS (een test bewaakt dat beide
# lijsten gelijk zijn). Wat gedaan is, staat in /opt/apps/avanta/update/status/host-tasks.json (de app vinkt dat af).
#
# Opties: --yes (of YES=1) = geen bevestigingsvraag. `update`, `openstaand` en `schijf` vragen eerst om bevestiging;
# `status` en `logs` wijzigen niets.
#
# Het script zoekt het gast-systeem apps01 zoals pve-setup.sh (LXC via `pct exec`, anders ssh als daniel@apps01 met
# `sudo -n`) en voert zichzelf daar uit (het eigen bestand gaat via stdin mee; er wordt niets op de server geïnstalleerd).
# Er gaan geen wachtwoorden of geheimen over de verbinding en geen geheimen in de uitvoer (.env wordt niet getoond).
#
# Instellingen (omgevingsvariabelen, allemaal optioneel):
#   APPS01_NAME (apps01)   APPS01_CTID (vaste LXC-id)   APPS01_SSH (ssh-doel, standaard daniel@apps01)
#   BASE_DIR (/opt/apps/avanta)   YES=1 (geen bevestigingsvraag)
set -euo pipefail

BASE_DIR="${BASE_DIR:-/opt/apps/avanta}"

# =====================================================================================================================
# Deel 1: draait OP DE SERVER (apps01). Het host-deel hieronder stuurt dit bestand met SERVERTAKEN_REMOTE=1 erheen.
# =====================================================================================================================
STACK_DIR="$BASE_DIR/repo/deploy/apps01"
STATUS_DIR="$BASE_DIR/update/status"
OK_COUNT=0; WARN_COUNT=0; FAIL_COUNT=0

log() { echo "[$(date '+%F %T')] $*"; }
ok() { OK_COUNT=$((OK_COUNT + 1)); printf '  [ OK ] %s\n' "$*"; }
warn() { WARN_COUNT=$((WARN_COUNT + 1)); printf '  [WARN] %s\n' "$*"; }
fail() { FAIL_COUNT=$((FAIL_COUNT + 1)); printf '  [FOUT] %s\n' "$*"; }
info() { printf '         %s\n' "$*"; }
section() { printf '\n== %s ==\n' "$*"; }
# Eén veld uit een JSON-bestand van update.sh (alleen vaste velden, geen geheimen).
json_field() { grep -oE "\"$2\":\"[^\"]*\"" "$1" 2>/dev/null | head -n1 | cut -d'"' -f4 || true; }
app_port() { local port; port="$(sed -n 's/^APP_PORT=//p' "$STACK_DIR/.env" 2>/dev/null | tail -n1)"; echo "${port:-3400}"; }
health_version() { curl -fsS -m 10 "http://127.0.0.1:$(app_port)/api/health" 2>/dev/null | grep -oE '"version":"[^"]*"' | head -n1 | cut -d'"' -f4 || true; }

# ---------- status ----------
remote_status() {
  section "Containers"
  local name state health restarts
  for name in avanta-app-1 avanta-db-1 avanta-api-1 avanta-web-1 avanta-worker-1 avanta-scheduler-1 avanta-backup-1; do
    if ! docker inspect "$name" >/dev/null 2>&1; then fail "$name bestaat niet"; continue; fi
    state="$(docker inspect -f '{{.State.Status}}' "$name")"
    health="$(docker inspect -f '{{if .State.Health}}{{.State.Health.Status}}{{else}}-{{end}}' "$name")"
    restarts="$(docker inspect -f '{{.RestartCount}}' "$name")"
    if [[ "$state" != running ]]; then fail "$name draait niet (status: $state)"
    elif [[ "$health" != healthy && "$health" != "-" ]]; then fail "$name is $health"
    elif (( restarts > 0 )); then warn "$name draait, maar is $restarts keer herstart"
    else ok "$name draait${health:+ ($health)}"; fi
  done

  section "Via nginx en de tunnel"
  local web_port path aliased
  web_port="$(sed -n 's/^WEB_PORT=//p' "$STACK_DIR/.env" 2>/dev/null | tail -n1)" || web_port=""
  for path in /api/health /up /; do
    if docker exec avanta-web-1 wget -q -O /dev/null "http://127.0.0.1:${web_port:-3400}$path" 2>/dev/null; then
      ok "nginx -> $path antwoordt"
    else
      fail "nginx -> $path antwoordt niet (zie: logs)"
    fi
  done
  # De tunnel stuurt naar de alias avanta-app; die hoort alleen bij nginx (avanta-web-1).
  aliased="$(docker ps -q | xargs -r docker inspect -f '{{.Name}} {{range .NetworkSettings.Networks}}{{.Aliases}}{{end}}' 2>/dev/null \
    | grep -E '[[ ]avanta-app[] ]' | cut -d' ' -f1 | tr -d / | tr '\n' ' ')" || aliased=""
  if [[ "$aliased" == "avanta-web-1 " ]]; then ok "tunnelalias avanta-app hoort bij avanta-web-1"
  else fail "tunnelalias avanta-app hoort bij: ${aliased:-geen enkele container} (verwacht: avanta-web-1)"; fi

  section "App en updates"
  local version
  version="$(health_version)"
  if [[ -n "$version" ]]; then ok "/api/health antwoordt (versie $version)"; else fail "/api/health antwoordt niet"; fi
  if [[ -f "$STATUS_DIR/status.json" ]]; then
    local current available
    current="$(json_field "$STATUS_DIR/status.json" currentCommit)"; available="$(json_field "$STATUS_DIR/status.json" availableCommit)"
    if [[ -n "$available" && "$available" != "$current" ]]; then
      warn "nieuwere versie klaar: $(json_field "$STATUS_DIR/status.json" available) (${available:0:7}); de timer of 'servertaken.sh update' installeert hem"
    else
      ok "draait de nieuwste commit (${current:0:7}, gecontroleerd $(json_field "$STATUS_DIR/status.json" checkedAt))"
    fi
  else
    warn "nog geen update-status ($STATUS_DIR/status.json); de timer schrijft die binnen een kwartier"
  fi
  if [[ -f "$STATUS_DIR/run.json" ]]; then
    case "$(json_field "$STATUS_DIR/run.json" state)" in
      geslaagd) ok "laatste uitrol geslaagd ($(json_field "$STATUS_DIR/run.json" version), $(json_field "$STATUS_DIR/run.json" finishedAt))" ;;
      bezig) warn "er loopt een uitrol: $(json_field "$STATUS_DIR/run.json" step)" ;;
      "") ;;
      *) fail "laatste uitrol: $(json_field "$STATUS_DIR/run.json" state) - $(json_field "$STATUS_DIR/run.json" message)" ;;
    esac
  fi
  [[ -f "$BASE_DIR/.failed-commit" ]] && warn "commit $(head -c 7 "$BASE_DIR/.failed-commit") faalde eerder en wordt door de timer overgeslagen"
  [[ -f "$STATUS_DIR/maintenance.json" ]] && warn "onderhoudsmodus van de update staat aan (schrijven wordt geweigerd)"
  local unit
  for unit in avanta-update.timer avanta-update-now.path avanta-restore-test.timer avanta-restore-test-now.path; do
    if systemctl is-active --quiet "$unit" 2>/dev/null; then ok "$unit actief"; else fail "$unit is niet actief"; fi
  done
  [[ -d "$BASE_DIR/update/request" && "$(stat -c %u "$BASE_DIR/update/request")" == 1000 ]] && ok "aanvraagmap voor de app in orde" || fail "aanvraagmap $BASE_DIR/update/request ontbreekt of heeft de verkeerde eigenaar"

  section "Database"
  if docker exec avanta-db-1 pg_isready -U avanta -d avanta >/dev/null 2>&1; then ok "PostgreSQL accepteert verbindingen"; else fail "PostgreSQL accepteert geen verbindingen"; fi
  local migration
  migration="$(docker exec avanta-db-1 psql -U avanta -d avanta -Atc 'SELECT max(id) FROM schema_migrations' 2>/dev/null | tr -cd '0-9' || true)"
  [[ -n "$migration" ]] && info "laatste migratie: $migration"

  section "Server"
  local use_pct mem_available
  use_pct="$(df --output=pcent / 2>/dev/null | tail -n1 | tr -dc '0-9')"
  if [[ -z "$use_pct" ]]; then warn "schijfgebruik niet te bepalen"
  elif (( use_pct >= 95 )); then fail "schijf ${use_pct}% vol"
  elif (( use_pct >= 85 )); then warn "schijf ${use_pct}% vol"
  else ok "schijf ${use_pct}% vol"; fi
  mem_available="$(free -m | awk '/^Mem:/{print $7}')"
  if (( mem_available < 300 )); then fail "weinig geheugen vrij: ${mem_available} MB"
  elif (( mem_available < 800 )); then warn "geheugen krap: ${mem_available} MB"
  else ok "geheugen: ${mem_available} MB beschikbaar"; fi
  info "belasting: $(cut -d' ' -f1-3 /proc/loadavg), $(nproc) CPU's"

  section "Back-ups"
  local newest age_hours
  newest="$(docker exec avanta-app-1 node src/backup/cli.js list 2>/dev/null | head -n1 | cut -f1 || true)"
  if [[ "$newest" =~ ^avanta-([0-9]{8})-([0-9]{6})\.dump\.enc$ ]]; then
    age_hours=$(( ($(date -u +%s) - $(date -u -d "${BASH_REMATCH[1]} ${BASH_REMATCH[2]:0:2}:${BASH_REMATCH[2]:2:2}" +%s)) / 3600 ))
    if (( age_hours > 30 )); then fail "laatste back-up is ${age_hours} uur oud ($newest)"; else ok "laatste back-up ${age_hours} uur oud ($newest)"; fi
  else
    fail "geen back-up gevonden"
  fi

  section "Samenvatting"
  printf '  %d in orde, %d waarschuwing(en), %d fout(en)\n' "$OK_COUNT" "$WARN_COUNT" "$FAIL_COUNT"
  if (( FAIL_COUNT > 0 )); then echo "  Stand: AANDACHT NODIG"; return 1
  elif (( WARN_COUNT > 0 )); then echo "  Stand: werkt, met opmerkingen"
  else echo "  Stand: alles in orde"; fi
}

# ---------- logs ----------
remote_logs() {
  local hours="${1:-24}"
  [[ "$hours" =~ ^[0-9]{1,4}$ ]] || { echo "FOUT: geef het aantal uren als getal (bijv. logs 48)." >&2; return 2; }
  # nginx (web): alleen zijn eigen foutregels (geen toegangslog), zonder adres en verzoek van de bezoeker.
  (cd "$STACK_DIR" && {
    docker compose logs --no-color --since "${hours}h" app 2>&1
    docker compose logs --no-color --since "${hours}h" web 2>&1 | grep -E '\[(error|crit|alert|emerg)\]' \
      | sed -E -e 's/client: [^,]*/client: -/' -e 's/request: "[^"]*"/request: -/' -e 's/referrer: "[^"]*"/referrer: -/' \
        -e 's#upstream: "([a-z]+://[^/"]*)[^"]*"#upstream: "\1"#' || true
  }) | grep -iE 'fout|error|mislukt|waarschuwing|warn|\[traag\]' | tail -n 200 | cut -c1-400 \
    || echo "Geen foutregels in de laatste ${hours} uur."
}

# ---------- beheerder-herstel ----------
# Toont het tijdelijke wachtwoord en de activatiecode alleen in deze terminal; ze komen niet in een bestand of log.
remote_beheerder_herstel() {
  local email="${1:-}"
  [[ "$email" =~ ^[^[:space:]@]+@[^[:space:]@]+$ ]] || { echo "FOUT: geef het e-mailadres van de beheerder (beheerder-herstel naam@voorbeeld.nl)." >&2; return 2; }
  (cd "$STACK_DIR" && docker compose exec -T app node src/crm/cli.js beheerder-herstel "$email")
}

# ---------- nieuw-crm-beheerder ----------
# Toegang tot het nieuwe CRM (eigen database, eigen gebruikers): het tijdelijke wachtwoord staat alleen in deze terminal.
remote_nieuw_crm_beheerder() {
  local email="${1:-}"
  [[ "$email" =~ ^[^[:space:]@]+@[^[:space:]@]+$ ]] || { echo "FOUT: geef het e-mailadres van de beheerder (nieuw-crm-beheerder naam@voorbeeld.nl)." >&2; return 2; }
  # Through avanta-entrypoint: `exec` skips the image's entrypoint, and only that turns the *_FILE secrets (database
  # password, APP_KEY) into the environment Laravel reads.
  (cd "$STACK_DIR" && docker compose exec -T api avanta-entrypoint php artisan user:admin-access "$email")
}

# ---------- testdata ----------
# Verzonnen testdata (wachtlijstpunt W00). De app zelf weigert op productie; het wachtwoord van de testgebruikers staat
# alleen in deze terminal.
remote_testdata() {
  local mode="${1:-vullen}"
  [[ "$mode" =~ ^(vullen|opnieuw|verwijderen)$ ]] || { echo "FOUT: kies vullen, opnieuw of verwijderen." >&2; return 2; }
  (cd "$STACK_DIR" && docker compose exec -T app node src/dev/seed/cli.js "$mode" --testomgeving)
}

# ---------- sleutel-roteren ----------
# Nieuwe hoofdsleutel (P7.5, A13). Volgorde: back-up met de huidige sleutel, kopie van .env, nieuwe sleutel in .env met
# de oude vooraan in AVANTA_MASTER_KEY_PREVIOUS, app opnieuw aanmaken, wachten op de health-check (anders .env terug),
# dan alles opnieuw versleutelen. De app leest in de tussentijd met de vorige sleutels, dus er is geen onderhoudsvenster.
# Geen sleutel in de uitvoer: Daniël zet de nieuwe sleutel daarna zelf in de wachtwoordkluis (draaiboek §1).
remote_sleutel_roteren() {
  local env_file="$STACK_DIR/.env" current previous new copy tmp
  current="$(sed -n 's/^AVANTA_MASTER_KEY=//p' "$env_file" 2>/dev/null | tail -n1)"
  [[ "$current" =~ ^[0-9a-fA-F]{64}$ ]] || { echo "FOUT: geen geldige AVANTA_MASTER_KEY in $env_file; niets veranderd." >&2; return 1; }
  previous="$(sed -n 's/^AVANTA_MASTER_KEY_PREVIOUS=//p' "$env_file" | tail -n1)"
  log "Back-up maken met de huidige sleutel"
  (cd "$STACK_DIR" && docker compose exec -T app node src/backup/cli.js create) || { echo "FOUT: back-up mislukt; niets veranderd." >&2; return 1; }
  copy="$env_file.voor-sleutelrotatie-$(date '+%Y%m%d-%H%M%S')"
  cp -p -- "$env_file" "$copy" && chmod 600 -- "$copy"
  new="$(od -An -tx1 -N32 /dev/urandom | tr -d ' \n')"
  [[ "$new" =~ ^[0-9a-f]{64}$ ]] || { echo "FOUT: nieuwe sleutel maken mislukt; niets veranderd." >&2; return 1; }
  tmp="$(mktemp "$STACK_DIR/.env.XXXXXX")"; chmod 600 -- "$tmp"
  # grep geeft 1 als er geen regels over zijn (mag), 2 bij een leesfout: dan niets vervangen.
  local status=0
  grep -v -e '^AVANTA_MASTER_KEY=' -e '^AVANTA_MASTER_KEY_PREVIOUS=' "$env_file" > "$tmp" || status=$?
  if (( status > 1 )) || [[ ! -s "$tmp" ]]; then
    rm -f -- "$tmp"; echo "FOUT: $env_file lezen mislukt; niets veranderd." >&2; return 1
  fi
  printf 'AVANTA_MASTER_KEY=%s\nAVANTA_MASTER_KEY_PREVIOUS=%s\n' "$new" "$current${previous:+,$previous}" >> "$tmp"
  mv -f -- "$tmp" "$env_file"
  log "App opnieuw starten met de nieuwe sleutel"
  (cd "$STACK_DIR" && docker compose up -d app) >/dev/null
  local version="" i
  for i in $(seq 1 45); do version="$(health_version)"; [[ -n "$version" ]] && break; sleep 2; done
  if [[ -z "$version" ]]; then
    echo "FOUT: de app start niet met de nieuwe sleutel; .env wordt teruggezet." >&2
    cp -p -- "$copy" "$env_file"
    (cd "$STACK_DIR" && docker compose up -d app) >/dev/null || true
    return 1
  fi
  log "Gegevens opnieuw versleutelen (versie $version)"
  (cd "$STACK_DIR" && docker compose exec -T app node src/security/key-rotation-cli.js herversleutelen) || {
    echo "FOUT: niet alles is opnieuw versleuteld (zie hierboven). De app werkt gewoon door met de vorige sleutel erbij; draai dit commando later opnieuw." >&2
    return 1
  }
  echo
  echo "Klaar. Zet de nieuwe sleutel nu in de wachtwoordkluis (draaiboek §1, zelfde regel als eerst). De vorige sleutel"
  echo "blijft in AVANTA_MASTER_KEY_PREVIOUS staan: nodig voor back-ups van vóór vandaag. Kopie van de oude .env: $copy"
}

# ---------- update ----------
# Alleen lezen. Uitgangscode 10 = er staat een nieuwere commit klaar; 0 = niets te doen.
remote_update_check() {
  local track current target
  track="$(sed -n 's/^AVANTA_TRACK=//p' "$STACK_DIR/.env" 2>/dev/null | tail -n1)"; track="${track:-main}"
  git -C "$BASE_DIR/repo" fetch -q --prune origin || { echo "FOUT: ophalen van GitHub mislukt." >&2; return 1; }
  # Wat er echt draait (zie update.sh); de werkkopie alleen als dat bestand er nog niet is.
  current="$(head -c 40 "$BASE_DIR/.installed-commit" 2>/dev/null || true)"
  [[ "$current" =~ ^[0-9a-f]{40}$ ]] || current="$(git -C "$BASE_DIR/repo" rev-parse HEAD)"
  target="$(git -C "$BASE_DIR/repo" rev-parse "origin/$track")"
  echo "Draait: ${current:0:7} (versie $(health_version)); nieuwste op $track: ${target:0:7}."
  [[ "$current" == "$target" ]] && { echo "Er is niets nieuws: niets te doen."; return 0; }
  return 10
}
# Zet een aanvraag klaar zoals de knop Nu updaten (dus ook als automatisch bijwerken uit staat) en start de service.
remote_update_run() {
  local target request_tmp
  target="$(git -C "$BASE_DIR/repo" rev-parse "origin/$(sed -n 's/^AVANTA_TRACK=//p' "$STACK_DIR/.env" 2>/dev/null | tail -n1 | grep . || echo main)")"
  [[ -d "$BASE_DIR/update/request" ]] || { echo "FOUT: $BASE_DIR/update/request ontbreekt; draai eerst 'servertaken.sh openstaand'." >&2; return 1; }
  # Veilig schrijven: tijdelijk bestand in de root-eigen statusmap, dan rename (een symlink van de app wordt vervangen, nooit gevolgd).
  request_tmp="$(mktemp "$STATUS_DIR/.tmp.XXXXXX")"
  printf '{"id":"%s","commit":"%s","requestedAt":"%s","byName":"servertaken.sh"}\n' "$(cat /proc/sys/kernel/random/uuid)" "$target" "$(date -u '+%Y-%m-%dT%H:%M:%SZ')" > "$request_tmp"
  chown 1000:1000 -- "$request_tmp"; chmod 644 -- "$request_tmp"
  mv -T -f -- "$request_tmp" "$BASE_DIR/update/request/request.json"
  log "Update starten (bouwen, onderhoudsmodus, back-up, wisselen, controle, terugval)"
  systemctl start avanta-update.service || true
  echo "Uitrol: $(json_field "$STATUS_DIR/run.json" state) - $(json_field "$STATUS_DIR/run.json" message)"
  echo "Draait nu: $(health_version)."
  [[ "$(json_field "$STATUS_DIR/run.json" state)" == "geslaagd" ]] || { echo "De update is niet gelukt; zie: servertaken.sh status en journalctl -u avanta-update" >&2; return 1; }
}

# ---------- servertaken (openstaand) ----------
# Alle taken, oudste eerst. Zelfde id's als HOST_TASKS in app/src/system/host-tasks.js (een test bewaakt dat).
HOST_TASK_IDS=(
  001-updaten-vanuit-app-inrichten
  003-staging-verwijderen
  004-testomgeving-overstappen
)
LEDGER="$STATUS_DIR/host-tasks.json"
hosttask_function() { printf 'hosttask_%s' "${1//-/_}"; }
ledger_done_ids() { grep -oE '"[0-9]{3}-[a-z0-9-]{1,80}":"[^"]*"' "$LEDGER" 2>/dev/null | cut -d'"' -f2 || true; }
ledger_time() {
  local at
  at="$(grep -oE "\"$1\":\"[^\"]*\"" "$LEDGER" 2>/dev/null | head -n1 | cut -d'"' -f4 || true)"
  printf '%s' "${at:-$(date -u +%Y-%m-%dT%H:%M:%SZ)}"
}
# Schrijft het logboek opnieuw met de gedane id's (+ eventueel één nieuwe), in één keer (tijdelijk bestand + mv).
ledger_write() { # [nieuwe id]
  local now_text entries="" id tmp
  mkdir -p "$STATUS_DIR"
  now_text="$(date -u +%Y-%m-%dT%H:%M:%SZ)"
  for id in $(ledger_done_ids); do
    [[ "$id" != "${1:-}" ]] && entries+="${entries:+,}\"$id\":\"$(ledger_time "$id")\""
  done
  [[ -n "${1:-}" ]] && entries+="${entries:+,}\"$1\":\"$now_text\""
  tmp="$(mktemp "$STATUS_DIR/.tmp.XXXXXX")"
  printf '{"done":{%s},"checkedAt":"%s"}\n' "$entries" "$now_text" > "$tmp"
  chmod 644 "$tmp"
  mv -f "$tmp" "$LEDGER"
}
pending_host_tasks() {
  local done_ids id
  done_ids="$(ledger_done_ids)"
  for id in "${HOST_TASK_IDS[@]}"; do grep -qx -- "$id" <<<"$done_ids" || echo "$id"; done
}
# De commit waarop de taken draaien (40 tekens): een root-script op de server loopt nooit mee met een branch.
need_tasks_ref() {
  [[ "${TASKS_REF:-}" =~ ^[0-9a-f]{40}$ ]] || { echo "FOUT: geef TASKS_REF=<volledige commit van 40 tekens> mee (het vaste commando uit de app doet dat zelf)." >&2; exit 2; }
}
# Haalt een bestand uit de repo op TASKS_REF en controleert de syntaxis.
fetch_task_file() { # <doel> <pad in de repo>
  curl -fsSL -m 60 "${TASKS_BASE:-https://raw.githubusercontent.com/danieldh00/Avanta-reizen}/$TASKS_REF/$2" -o "$1" || { echo "FOUT: ophalen van $2 mislukt." >&2; return 1; }
  bash -n "$1" || { echo "FOUT: $2 is geen geldig script." >&2; return 1; }
}

# Taak 001: bijwerken via de gewone updateservice en controleren dat updaten vanuit de app is ingericht; lukt dat niet,
# dan install.sh van TASKS_REF draaien (zelfde als de automatische update). Veilig herhaalbaar.
hosttask_001_updaten_vanuit_app_inrichten() {
  local ready=1 dir
  systemctl start avanta-update.service || true
  for check in "systemctl is-active --quiet avanta-update-now.path" "test -d $BASE_DIR/update/status" "test \"\$(stat -c %u $BASE_DIR/update/request)\" = 1000"; do
    bash -c "$check" 2>/dev/null || ready=0
  done
  if [[ "$ready" == 0 ]]; then
    log "Nog niet ingericht; install.sh van ${TASKS_REF:0:10} draaien."
    dir="$(mktemp -d)"
    fetch_task_file "$dir/install.sh" deploy/apps01/install.sh || { rm -rf "$dir"; return 1; }
    bash "$dir/install.sh" "$TASKS_REF" || { rm -rf "$dir"; return 1; }
    rm -rf "$dir"
  fi
  systemctl is-active --quiet avanta-update-now.path || { echo "FOUT: avanta-update-now.path is niet actief." >&2; return 1; }
  echo "Updaten vanuit de app is ingericht (avanta-update-now.path actief, mappen in $BASE_DIR/update)."
}

# Taak 003: de stagingomgeving van de gestopte ombouw naar Vue weghalen (docs/VUE-OMBOUW.md): timer en service, de
# containers, volumes en het netwerk van het compose-project avanta-staging, het image en de map. Raakt de
# testomgeving (project avanta) en het netwerk van cloudflared niet; de buildcache ruimt de taak schijf op. Veilig
# herhaalbaar: wat er niet is, wordt overgeslagen. Op een server zonder staging doet de taak niets.
STAGING_DIR="${STAGING_DIR:-/opt/apps/avanta-staging}"
STAGING_LABEL="label=com.docker.compose.project=avanta-staging"
hosttask_003_staging_verwijderen() {
  local ids
  # Zonder bereikbare Docker zou een lege lijst als "weg" tellen; dan liever stoppen.
  docker info >/dev/null 2>&1 || { echo "FOUT: Docker is niet bereikbaar; er is niets verwijderd." >&2; return 1; }
  systemctl disable --now avanta-staging-update.timer >/dev/null 2>&1 || true
  systemctl stop avanta-staging-update.service >/dev/null 2>&1 || true
  rm -f /etc/systemd/system/avanta-staging-update.timer /etc/systemd/system/avanta-staging-update.service /usr/local/sbin/avanta-staging-update
  systemctl daemon-reload || true
  # Alleen wat Docker Compose aan het project avanta-staging hangt (label), nooit iets van de testomgeving.
  ids="$(docker ps -aq --filter "$STAGING_LABEL")"
  [[ -n "$ids" ]] && docker rm -f $ids >/dev/null || true
  ids="$(docker volume ls -q --filter "$STAGING_LABEL")"
  [[ -n "$ids" ]] && docker volume rm $ids >/dev/null || true
  ids="$(docker network ls -q --filter "$STAGING_LABEL")"
  [[ -n "$ids" ]] && docker network rm $ids >/dev/null || true
  docker image rm avanta-reizen-staging:local >/dev/null 2>&1 || true
  docker image prune -f --filter label=nl.avantareizen.stack=avanta-staging >/dev/null || true
  [[ -d "$STAGING_DIR" ]] && rm -rf --one-file-system -- "$STAGING_DIR" || true
  # Eindcontrole: een fout van docker telt als "niet weg", nooit als succes.
  if ! ids="$(docker ps -aq --filter "$STAGING_LABEL" && docker volume ls -q --filter "$STAGING_LABEL" \
    && docker network ls -q --filter "$STAGING_LABEL")" || [[ -n "$ids" ]] || [[ -e "$STAGING_DIR" ]] \
    || systemctl list-unit-files avanta-staging-update.timer 2>/dev/null | grep -q avanta-staging; then
    echo "FOUT: staging is niet helemaal weg (timer, containers, volumes, netwerk of $STAGING_DIR)." >&2
    return 1
  fi
  echo "Staging is weg: timer, service, containers, volumes, image en $STAGING_DIR. De testomgeving draait door."
  echo "Nog met de hand: in Cloudflare de hostname van staging in de tunnel en de Access-applicatie van staging verwijderen."
}

# Taak 004: de testomgeving in één keer volledig op de nieuwe stack (docs/adr/0011, docs/stand/overstap-*.md). Vier
# stappen, elk veilig herhaalbaar: (1) de WordPress-import in de Laravel-database (reizen, reisleiders, pagina's, blog,
# foto's; wat in het nieuwe CRM is aangepast of verwijderd blijft zo; stopt als te veel pagina's niet te lezen zijn), (2) de gebruikers met wachtwoord en tweestapsverificatie en de instellingen uit het
# oude CRM (wat hier al is ingesteld blijft staan), eerst als droogloop met aantallen en dan echt (via een pipe tussen de containers: de geheimen komen nooit in een
# bestand, log of terminal), (3) controle dat de API inhoud heeft, (4) de publieke site op de API zetten
# (SITE_API_URL in .env, app opnieuw aanmaken, controle van de pagina's; bij een fout gaat .env terug). Alleen de testomgeving:
# de productiesite avantareizen.nl is geen onderdeel.
OVERSTAP_API_URL="http://web:3400/api/public"
hosttask_004_testomgeving_overstappen() {
  local env_file="$STACK_DIR/.env" backup status commands i
  systemctl start avanta-update.service || true
  docker info >/dev/null 2>&1 || { echo "FOUT: Docker is niet bereikbaar; er is niets veranderd." >&2; return 1; }
  # De taak draait op de nieuwste commit, maar de containers moeten die ook draaien (de update hierboven kan nog bezig zijn).
  commands="$(cd "$STACK_DIR" && docker compose exec -T api avanta-entrypoint php artisan list --raw 2>/dev/null || true)"
  grep -q '^avanta:import-node-accounts ' <<<"$commands" \
    || { echo "FOUT: de nieuwe stack draait nog niet op de nieuwste versie. Wacht tot de update klaar is en draai het commando opnieuw." >&2; return 1; }
  (cd "$STACK_DIR" && docker compose exec -T app test -f src/crm/export-accounts.js) \
    || { echo "FOUT: de oude app draait nog niet op de nieuwste versie. Wacht tot de update klaar is en draai het commando opnieuw." >&2; return 1; }

  log "Stap 1 van 4: WordPress-import in de nieuwe stack (kan een kwartier duren; foto's volgen op de achtergrond)"
  (cd "$STACK_DIR" && docker compose exec -T api avanta-entrypoint php artisan avanta:import-wordpress) \
    || { echo "FOUT: de WordPress-import is mislukt of niet volledig (zie hierboven). De site staat niet om; draai het commando opnieuw als het probleem opgelost is." >&2; return 1; }

  log "Stap 2 van 4: gebruikers, wachtwoorden en instellingen uit het oude CRM (eerst een droogloop)"
  (cd "$STACK_DIR" && set -o pipefail \
    && docker compose exec -T app node src/crm/export-accounts.js \
    | docker compose exec -T api avanta-entrypoint php artisan avanta:import-node-accounts --dry-run) \
    || { echo "FOUT: de droogloop van de overzetting is mislukt. Er is niets overgezet." >&2; return 1; }
  (cd "$STACK_DIR" && set -o pipefail \
    && docker compose exec -T app node src/crm/export-accounts.js \
    | docker compose exec -T api avanta-entrypoint php artisan avanta:import-node-accounts) \
    || { echo "FOUT: de overzetting is mislukt (zie hierboven); draai het commando opnieuw." >&2; return 1; }

  log "Stap 3 van 4: controleren dat de API inhoud heeft"
  (cd "$STACK_DIR" && docker compose exec -T app node -e "fetch('$OVERSTAP_API_URL/reizen?limiet=1').then((r) => r.json()).then((j) => process.exit(j.items && j.items.length ? 0 : 1), () => process.exit(1))") \
    || { echo "FOUT: de API geeft geen reizen terug; de site blijft op de eigen database." >&2; return 1; }

  log "Stap 4 van 4: de publieke site op de API zetten"
  if grep -qx "SITE_API_URL=$OVERSTAP_API_URL" "$env_file"; then
    echo "De publieke site staat al op de API."
  else
    backup="$env_file.voor-overstap-$(date '+%Y%m%d-%H%M%S')"
    cp -p -- "$env_file" "$backup"
    grep -q '^SITE_API_URL=' "$env_file" || echo 'SITE_API_URL=' >> "$env_file"
    sed -i "s|^SITE_API_URL=.*|SITE_API_URL=$OVERSTAP_API_URL|" "$env_file"
    (cd "$STACK_DIR" && docker compose up -d app) >/dev/null
    status=""
    for i in $(seq 1 45); do
      status="$(docker inspect -f '{{.State.Health.Status}}' avanta-app-1 2>/dev/null || true)"
      [[ "$status" == healthy ]] && break
      sleep 2
    done
    if [[ "$status" != healthy ]] || ! (cd "$STACK_DIR" && docker compose exec -T app node -e "Promise.all(['/', '/reis/', '/contact/'].map((p) => fetch('http://web:3400' + p).then((r) => r.status))).then((s) => process.exit(s.every((c) => c === 200) ? 0 : 1), () => process.exit(1))"); then
      echo "FOUT: de site werkt niet op de API; .env gaat terug naar de vorige stand en de app wordt opnieuw gestart." >&2
      cp -p -- "$backup" "$env_file"
      (cd "$STACK_DIR" && docker compose up -d app) >/dev/null || true
      return 1
    fi
  fi
  echo
  echo "Klaar: de testomgeving draait volledig op de nieuwe stack. Gebruikers loggen in met hun oude wachtwoord (bij het eerste"
  echo "inloggen wordt dat vernieuwd); wie tweestapsverificatie had, gebruikt dezelfde authenticator-app."
  echo "Nog met de hand: de herstelcodes van tweestapsverificatie zijn niet overgegaan (nieuwe maken onder Mijn account),"
  echo "en instellingen die de nieuwe stack nog niet kent staan in de uitvoer hierboven onder \"Zonder tegenhanger\"."
}

# Toont wat er openstaat. Uitgangscode 10 = er is iets te doen (two_step vraagt dan om bevestiging).
remote_openstaand_check() {
  local pending id
  need_tasks_ref
  pending="$(pending_host_tasks)"
  if [[ -z "$pending" ]]; then ledger_write; echo "Alle servertaken zijn gedaan. Niets te doen."; return 0; fi
  echo "Openstaande servertaken (uit commit ${TASKS_REF:0:10}):"
  for id in $pending; do echo "  - $id"; done
  return 10
}
# Voert de openstaande taken één voor één uit en legt elke gelukte taak vast. Bij een fout stopt het (de rest blijft open).
remote_openstaand_run() {
  local id
  need_tasks_ref
  for id in $(pending_host_tasks); do
    echo; echo "== Taak $id =="
    if "$(hosttask_function "$id")"; then
      ledger_write "$id"; echo "Taak $id gedaan en vastgelegd."
    else
      echo "FOUT: taak $id is mislukt; de overige taken zijn niet uitgevoerd. Draai het commando opnieuw als het probleem opgelost is." >&2
      return 1
    fi
  done
  echo; echo "Alle servertaken zijn gedaan."
}

# ---------- schijf ----------
# Bewaartijd van de Docker-buildcache: wat een week niet gebruikt is, mag weg (een volgende build maakt het opnieuw).
BUILD_CACHE_KEEP="168h"
# Grootte van een map, leesbaar (of "?" als de map ontbreekt).
dir_size() { du -sh "$1" 2>/dev/null | cut -f1 || echo "?"; }
# Eén regel uit `docker system df` (Images, Containers, Local Volumes, Build Cache): grootte en vrij te maken ruimte.
docker_df_line() { docker system df --format '{{.Type}}|{{.Size}}|{{.Reclaimable}}' 2>/dev/null | awk -F'|' -v t="$1" '$1==t {print $2 " (vrij te maken: " $3 ")"}'; }

# Toont waar de ruimte zit. Uitgangscode 10 = er is buildcache of een oud Avanta-image om op te ruimen.
remote_schijf_check() {
  local root_line volume mountpoint cache_size old_images
  section "Schijf"
  root_line="$(df -h --output=size,used,avail,pcent / 2>/dev/null | tail -n1)"
  info "hele schijf (grootte, gebruikt, vrij, % vol): ${root_line:-onbekend}"
  section "Docker (alle stacks op deze server)"
  info "images:        $(docker_df_line Images)"
  info "containers:    $(docker_df_line Containers)"
  info "volumes:       $(docker_df_line 'Local Volumes')"
  info "buildcache:    $(docker_df_line 'Build Cache')"
  info "Docker totaal: $(dir_size /var/lib/docker)"
  section "Avanta"
  # Alleen de volumes van de eigen containers (niet die van andere stacks op deze server).
  for volume in $(docker inspect -f '{{range .Mounts}}{{if .Name}}{{.Name}} {{end}}{{end}}' avanta-app-1 avanta-db-1 2>/dev/null || true); do
    mountpoint="$(docker volume inspect -f '{{.Mountpoint}}' "$volume" 2>/dev/null || true)"
    [[ -n "$mountpoint" ]] && info "volume $volume: $(dir_size "$mountpoint")"
  done
  info "back-ups (in de app):      $(docker exec avanta-app-1 du -sh /data/backups 2>/dev/null | cut -f1 || echo '?')"
  info "foto's (in de app):        $(docker exec avanta-app-1 du -sh /data/media 2>/dev/null | cut -f1 || echo '?')"
  info "repo en updatebestanden:   $(dir_size "$BASE_DIR")"
  section "Systeem"
  info "systeemlogboek (journal):  $(journalctl --disk-usage 2>/dev/null | grep -oE '[0-9.]+[KMGT]?B?' | head -n1 || echo '?')"
  info "/var/log:                  $(dir_size /var/log)"
  info "/tmp:                      $(dir_size /tmp)"

  cache_size="$(docker system df --format '{{.Type}}|{{.Size}}' 2>/dev/null | awk -F'|' '$1=="Build Cache" {print $2}')"
  old_images="$(docker images -q --filter dangling=true --filter label=nl.avantareizen.stack=avanta 2>/dev/null | wc -l)"
  if [[ -z "$cache_size" || "$cache_size" == "0B" ]] && (( old_images == 0 )); then
    echo; echo "Geen buildcache of oude Avanta-images om op te ruimen. Niets te doen."
    return 0
  fi
  echo; echo "Op te ruimen: de buildcache van de hele server die 7 dagen niet gebruikt is (nu ${cache_size:-0B} in totaal, ook van andere stacks) en ${old_images} ongebruikt(e) Avanta-image(s) zonder naam."
  return 10
}

# Ruimt de oude buildcache op (`docker builder prune` kent geen label: dit geldt voor alle stacks op de server) en de
# ongebruikte Avanta-images zonder naam; volumes, draaiende containers en images in gebruik blijven staan.
remote_schijf_run() {
  local before after
  before="$(df --output=avail -B1M / 2>/dev/null | tail -n1 | tr -dc '0-9')"
  log "Buildcache ouder dan 7 dagen opruimen."
  docker builder prune -f --filter "until=$BUILD_CACHE_KEEP" >/dev/null
  log "Ongebruikte Avanta-images zonder naam opruimen."
  docker image prune -f --filter label=nl.avantareizen.stack=avanta >/dev/null
  after="$(df --output=avail -B1M / 2>/dev/null | tail -n1 | tr -dc '0-9')"
  if [[ -n "$before" && -n "$after" ]]; then
    echo "Klaar: $(( after - before )) MB vrijgemaakt; nu $(df -h --output=avail / | tail -n1 | tr -d ' ') vrij."
  else
    echo "Klaar."
  fi
}

remote_main() {
  exec </dev/null
  [[ -d "$BASE_DIR/repo" ]] || { echo "FOUT: $BASE_DIR/repo bestaat niet op de server (zet BASE_DIR)." >&2; exit 1; }
  command -v docker >/dev/null || { echo "FOUT: docker niet gevonden op de server." >&2; exit 1; }
  local action="${1:-status}"; shift || true
  case "$action" in
    status) remote_status ;;
    logs) remote_logs "$@" ;;
    update-check) remote_update_check ;;
    update-run) remote_update_run ;;
    openstaand-check) remote_openstaand_check ;;
    openstaand-run) remote_openstaand_run ;;
    beheerder-herstel) remote_beheerder_herstel "$@" ;;
    nieuw-crm-beheerder) remote_nieuw_crm_beheerder "$@" ;;
    testdata) remote_testdata "$@" ;;
    sleutel-roteren) remote_sleutel_roteren ;;
    schijf-check) remote_schijf_check ;;
    schijf-run) remote_schijf_run ;;
    *) echo "Onbekende opdracht: $action" >&2; exit 2 ;;
  esac
}

if [[ "${SERVERTAKEN_REMOTE:-}" == "1" ]]; then
  remote_main "$@"
  exit $?
fi

# =====================================================================================================================
# Deel 2: draait OP DE PROXMOX-HOST. Zoekt apps01 en voert dit bestand daar uit.
# =====================================================================================================================
NAME="${APPS01_NAME:-apps01}"
die() { echo "FOUT: $*" >&2; exit 1; }
usage() { sed -n '2,23p' "$0" | sed 's/^# \{0,1\}//'; exit 2; }

ARGS=()
for argument in "$@"; do
  case "$argument" in
    -y | --yes) YES=1 ;;
    -h | --help) usage ;;
    *) ARGS+=("$argument") ;;
  esac
done
ACTION="${ARGS[0]:-status}"
case "$ACTION" in
  status | logs | update | openstaand | beheerder-herstel | nieuw-crm-beheerder | testdata | sleutel-roteren | schijf) ;;
  *) usage ;;
esac
[[ $(id -u) -eq 0 ]] || die "Draai dit als root op de Proxmox-host."

# ---------- Gast-systeem zoeken: LXC (pct exec) of ssh (zoals pve-setup.sh) ----------
MODE=""; GUEST_ID="${APPS01_CTID:-}"; SSH_TARGET="${APPS01_SSH:-}"
if [[ -z "$SSH_TARGET" && -z "$GUEST_ID" ]] && command -v pct >/dev/null; then
  GUEST_ID="$(pct list 2>/dev/null | awk -v n="$NAME" 'NR>1 && $NF==n {print $1; exit}')"
fi
if [[ -n "$GUEST_ID" ]]; then MODE="pct"; echo "Server: LXC $GUEST_ID ($NAME), via pct exec"
else MODE="ssh"; SSH_TARGET="${SSH_TARGET:-daniel@$NAME}"; echo "Server: $SSH_TARGET, via ssh"; fi
SUDO=()
[[ "$MODE" == "ssh" && "${SSH_TARGET%%@*}" != "root" ]] && SUDO=(sudo -n)

# Voert dit bestand op de server uit met een opdracht (het bestand gaat via stdin mee).
remote() { # <opdracht> [argumenten...]
  local environment=(SERVERTAKEN_REMOTE=1 "BASE_DIR=$BASE_DIR")
  [[ -n "${TASKS_REF:-}" ]] && environment+=("TASKS_REF=$TASKS_REF")
  if [[ "$MODE" == "pct" ]]; then
    pct exec "$GUEST_ID" -- env "${environment[@]}" bash -s -- "$@" <"$0"
  else
    local command_line
    printf -v command_line '%q ' "${SUDO[@]}" env "${environment[@]}" bash -s -- "$@"
    # shellcheck disable=SC2029  # bewust: de opdracht wordt hier opgebouwd en op de server uitgevoerd
    ssh -o ConnectTimeout=15 -o ServerAliveInterval=30 "$SSH_TARGET" "$command_line" <"$0"
  fi
}

# Vraagt om bevestiging (met --yes/YES=1 niet). Zonder terminal en zonder --yes: afbreken.
confirm() { # <tekst>
  [[ "${YES:-}" == "1" ]] && return 0
  echo; echo -e "$1"
  local answer
  printf "Typ 'ja' om door te gaan: " >&2
  { read -r answer </dev/tty; } 2>/dev/null || die "Geen terminal om te bevestigen; gebruik --yes."
  [[ "$answer" == "ja" ]] || { echo "Afgebroken; niets veranderd."; exit 0; }
}

# Voert check + (na bevestiging) uitvoering uit. Check-uitgangscode 10 = er is iets te doen.
two_step() { # <naam> <bevestigingstekst>
  local code=0
  remote "$1-check" || code=$?
  case "$code" in
    0) exit 0 ;;
    10) ;;
    *) exit "$code" ;;
  esac
  confirm "$2"
  remote "$1-run"
}

case "$ACTION" in
  status) remote status ;;
  logs) remote logs "${ARGS[@]:1}" ;;
  update) two_step update "De nieuwste versie wordt gebouwd en na een back-up gestart (ca. een minuut onderhoudsmodus). Lukt het niet, dan zet update.sh de vorige versie terug." ;;
  beheerder-herstel)
    [[ "${ARGS[1]:-}" =~ ^[^[:space:]@]+@[^[:space:]@]+$ ]] || die "Geef het e-mailadres van de beheerder: beheerder-herstel naam@voorbeeld.nl"
    confirm "Beheerder ${ARGS[1]} krijgt een nieuw tijdelijk wachtwoord; de tweestapsverificatie gaat uit (met een nieuwe activatiecode) en alle sessies van deze beheerder worden beëindigd."
    remote beheerder-herstel "${ARGS[1]}" ;;
  nieuw-crm-beheerder)
    [[ "${ARGS[1]:-}" =~ ^[^[:space:]@]+@[^[:space:]@]+$ ]] || die "Geef het e-mailadres van de beheerder: nieuw-crm-beheerder naam@voorbeeld.nl"
    confirm "${ARGS[1]} wordt beheerder in het nieuwe CRM (/inloggen) met een tijdelijk wachtwoord; bestaat het account al, dan gaan de tweestapsverificatie en alle sessies ervan uit. Het oude CRM verandert niet."
    remote nieuw-crm-beheerder "${ARGS[1]}" ;;
  testdata)
    TESTDATA_MODE="${ARGS[1]:-vullen}"
    [[ "$TESTDATA_MODE" =~ ^(vullen|opnieuw|verwijderen)$ ]] || die "Kies: testdata vullen, testdata opnieuw of testdata verwijderen."
    case "$TESTDATA_MODE" in
      vullen) confirm "Er komt verzonnen testdata in de database van de testomgeving: reizen, reisleiders, personen, aanmeldingen, betalingen, blog, FAQ, pagina's en één testgebruiker per rol (<rol>@example.com)." ;;
      opnieuw) confirm "De bestaande testdata (test-slugs en @example.com-adressen) wordt verwijderd en opnieuw aangemaakt; andere gegevens blijven staan. De testgebruikers krijgen een nieuw wachtwoord." ;;
      verwijderen) confirm "Alle testdata (test-slugs en @example.com-adressen) wordt verwijderd; andere gegevens blijven staan." ;;
    esac
    remote testdata "$TESTDATA_MODE" ;;
  sleutel-roteren)
    confirm "Er komt een nieuwe hoofdsleutel. Eerst wordt een back-up gemaakt, daarna start de app opnieuw (enkele seconden) en worden alle versleutelde gegevens opnieuw versleuteld. Zet daarna de nieuwe sleutel in de wachtwoordkluis."
    remote sleutel-roteren ;;
  schijf) two_step schijf "De Docker-buildcache van de hele server die 7 dagen niet gebruikt is (ook die van andere stacks) en ongebruikte Avanta-images zonder naam worden verwijderd. Volumes (database, foto's, back-ups), images in gebruik en draaiende containers blijven staan; een volgende build maakt de cache opnieuw (eenmalig trager)." ;;
  openstaand) two_step openstaand "De openstaande servertaken worden nu uitgevoerd (ze staan hierboven; de app kan daarbij even herstarten). Elke gelukte taak wordt afgevinkt in de app." ;;
esac
