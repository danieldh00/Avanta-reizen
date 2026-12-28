# ops/: containers voor de nieuwe stack

Pakket 0.5 van de ombouw (zie `docs/adr/0003-strangler-via-een-proxy.md`). Eén nginx staat vóór beide stacks: de
Laravel-API met de Vue-SPA en de bestaande Node-app in `app/`. Alles draait op één origin.

| Service | Image | Wat |
|---|---|---|
| `web` | `ops/web/Dockerfile` (nginx, niet-root) | SPA-build, beveiligingskoppen, proxy naar `api` en `app` |
| `api` | `ops/app/Dockerfile` (PHP-FPM 8.5, www-data) | Laravel-API; healthcheck op `/up` via FastCGI |
| `worker` | zelfde als `api` | `php artisan queue:work` |
| `scheduler` | zelfde als `api` | `php artisan schedule:work` |
| `migrate` | zelfde als `api` | eenmalig: `php artisan migrate --force` vóór `api`, `worker` en `scheduler` |
| `db-init` | postgres 17 | eenmalig: rollen `avanta_app` (oude app) en `avanta_api` (nieuwe stack), geen superuser |
| `app` | `app/Dockerfile` | de bestaande Node-app, vertrouwt alleen `web` als proxy |
| `db` | postgres 17 | databases `avanta` (oude app) en `avanta_api` (nieuwe stack) |

De bestaande app houdt tot de overstap (fase 4) de servicenaam `app` en haar volume, zodat de scripts van de
testomgeving en een terugrol naar een oudere commit haar ongewijzigd terugvinden. Daarna kan Laravel die naam krijgen.

Alle containers behalve `db` draaien met een alleen-lezen bestandssysteem, zonder Linux-capabilities en met
`no-new-privileges`. Elk basisimage staat vast op een digest.

## Routering (nginx)

| Pad | Naar |
|---|---|
| `/api`, `/api/…`, `/sanctum/…`, `/up` | Laravel (`api`, FastCGI) |
| `/api/health` | bestaande app (healthcheck van bewaking en scripts) |
| `/spa-assets/…` | SPA-build, onveranderlijk gecachet; bestanden van eerdere releases nog 14 dagen uit het volume `web-assets` (`web/06-keep-assets.sh`), voor een tabblad dat tijdens een update openstond |
| paden in `web/spa-paths.conf` (nu `/inloggen`, de wachtwoordschermen, `/nieuw/` en alle klare CRM-schermen onder `/app/`) | SPA (`index.html`, niet gecachet) |
| `/api-media/…` | fotovarianten van de nieuwe mediabibliotheek, alleen-lezen uit het volume `api-media` (nooit PHP) |
| al het andere | bestaande app |

De SPA houdt de URL's van de oude schermen (`/app/…`, `/account/…`). Een scherm overzetten naar de SPA = een
`location` erbij in `web/spa-paths.conf` (voorbeeld staat in het bestand).
Terugdraaien = die regel weer weg.

**Vertrouwde proxy.** nginx neemt `X-Forwarded-For` alleen over van `TRUSTED_PROXY` (de tunnel of proxy ervoor) en
geeft de bestaande app alleen het echte adres van de bezoeker door. De bestaande app vertrouwt precies één adres:
het vaste adres van `web` op het interne netwerk (`WEB_PROXY_IP`). Laravel krijgt het adres via FastCGI
(`REMOTE_ADDR`) en heeft geen eigen proxy-instelling nodig.

**Limieten.** Laravel-paden: 20 verzoeken per seconde per adres (uitschieters tot 40). De publieke site vraagt de API
namens al haar bezoekers op en valt daarbuiten: nginx herkent haar aan het vaste adres `SITE_APP_IP`. Op alles wat naar
de bestaande app gaat geldt een eigen limiet per bezoeker (20 per seconde, uitschieters tot 200).

**Logboek.** Het toegangslog bevat ingekorte IP-adressen (/24 en /48), geen querystrings en geen geheim deel van
betaallinks. Alle services bewaren hoogstens 5 × 10 MB containerlog (`x-logging` in `docker-compose.yml`).

## Geheimen

Alleen als bestanden in `ops/secrets/` (staat in `.gitignore`), nooit in compose of `.env`:
`postgres_password`, `app_db_password` (met `app_database_url`, de volledige verbindings-URL voor de bestaande app),
`api_db_password`, `app_key`, `backup_key` (wachtwoord van de back-ups van de nieuwe stack), `site_token` (gedeeld geheim van de publieke site en de API, header `X-Avanta-Site-Token`),
`vault_master_key` (hoofdsleutel van de kluis voor gevoelige velden, `docs/beveiliging/SLEUTELBELEID.md`). Bewaar `app_key`,
`backup_key` en `vault_master_key` ook in de wachtwoordkluis. `./init-secrets.sh` maakt ze één keer aan en
overschrijft nooit iets. De bestaande app leest `DATABASE_URL_FILE` zelf. Het API-image zet elke `NAAM_FILE` bij het starten om in `NAAM` (`app/entrypoint.sh`), zodat
Laravel gewoon zijn omgevingsvariabelen leest.

## Lokaal draaien

```sh
cd ops
cp .env.example .env          # alleen als je iets wilt aanpassen
./init-secrets.sh
docker compose up -d --build
./smoke-test.sh --containers  # routering, koppen, niet-root en alleen-lezen per container
```

De site staat dan op http://127.0.0.1:8080/. Stoppen: `docker compose down` (met `-v` gaan ook de databases weg).

## Media en back-up

- **Media.** Laravel schrijft fotovarianten in `MEDIA_ROOT` (`storage/app/media`, eigen volume `api-media`, gedeeld
  door `api` en `worker`); nginx serveert ze alleen-lezen onder `MEDIA_URL` (`/api-media/`). Bestanden moeten
  leesbaar zijn voor nginx: schijf `media` met zichtbaarheid *public* (0644/0755). Uploads die op de worker wachten
  staan in `storage/app/media-incoming` op het gedeelde volume `api-storage` (privé, niet in de back-up).
  `/media/` blijft tot de overstap van de bestaande app.
- **Back-up** (service `backup`, `backup/backup.sh`): dagelijks om `BACKUP_AT` (standaard 03:15) en bij het starten
  als de nieuwste ouder is dan een dag. Per keer twee bestanden in het volume `api-backups`: `pg_dump` van
  `avanta_api` en een tar van `api-media`, elk direct versleuteld met GnuPG (AES-256) met `backup_key`; nooit
  onversleuteld op schijf. Is er sinds de vorige keer geen foto veranderd, dan is de tar een harde link naar de vorige
  (geen extra ruimte). Bewaard: `BACKUP_KEEP_DAYS` dagen (standaard 14) en altijd minstens de nieuwste drie; opruimen
  gebeurt vóór de nieuwe back-up. `update.sh` maakt er ook een vóór elke update.
  - Nu een back-up: `docker compose exec backup avanta-backup now`; overzicht: `… avanta-backup list`.
  - Terugzetten (overschrijft alles van na de back-up; ook een back-up van vóór een migratie kan):
    1. `docker compose stop api worker scheduler`
    2. `docker compose --profile restore run --rm backup-restore restore JJJJMMDD-UUMMSS`: database leeg en gevuld in één
       transactie (mislukt het, dan blijft ze zoals ze was), media met de oorspronkelijke eigenaar
    3. `docker compose run --rm migrate` (migraties van na de back-up)
    4. `docker compose up -d`
  - Controleren zonder iets terug te zetten: `… avanta-backup verify JJJJMMDD-UUMMSS` (de rooktest doet dit elke
    run). `./smoke-test.sh --containers --restore-test` zet ook terug, alleen voor een wegwerpstack (CI doet dat).
  - Zonder `backup_key` is een back-up onleesbaar: bewaar een kopie in de wachtwoordkluis.
  - **Hersteltest** (`… avanta-backup restore-test`, en vanzelf elke `RESTORE_TEST_EVERY_DAYS` dagen, standaard 7,
    na de dagelijkse back-up): de nieuwste back-up gaat in de wegwerpdatabase `avanta_api_restoretest` (nooit in
    `avanta_api`; `db/api-role.sql` maakt hem aan), daarna worden de rijen per tabel en het aantal mediabestanden
    vergeleken met nu en wordt de wegwerpdatabase weer leeggemaakt. Uitslag in `/backups/restore-test.json`
    (`geslaagd`, `waarschuwing` bij een verschil van meer dan 25% en meer dan 20 rijen of bestanden, `mislukt`); een
    mislukte test staat als `FOUT:` in het log. De rooktest draait hem elke run.
  - **Uitslag in Beheer**: na elke poging schrijft de back-up `backup.json` (gelukt of niet, tijd van de nieuwste complete
    back-up) en een kopie van `restore-test.json` in het volume `api-backup-status`. De api, worker en scheduler lezen dat
    alleen-lezen (`BACKUP_STATUS_DIR`); de bewaking meldt een te oude of mislukte back-up en een mislukte of overgeslagen
    hersteltest (later dan `RESTORE_TEST_EVERY_DAYS` + 2 dagen)
    (Beheer > Systeem). In dat volume staan alleen tijden, aantallen en namen van tabellen, nooit de back-up zelf.
  - Nog niet: een kopie buiten de server (keuze bij de hostingkeuze, besluit 12-12-2026).

## Testomgeving

`deploy/apps01/docker-compose.yml` breidt elke service hier uit; `deploy/apps01/install.sh` (draait bij elke update)
maakt de geheimen en start de hele stack. Op de testomgeving zijn op de server op dezelfde manier `backup` en
`backup-restore` beschikbaar.

## Nog niet in dit pakket

- Image-build en smoke-test in CI: pakket 0.4 (kernthread).
- Cache en queue in de database: pakket 0.7. Tot dan staan ze op `file`/`sync` (`.env.example`); sessies staan al in de database.
