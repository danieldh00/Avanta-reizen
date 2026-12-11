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
| `/spa-assets/…` (en tijdelijk `/assets/…`) | SPA-build, onveranderlijk gecachet |
| paden in `web/spa-paths.conf` (nu `/nieuw/`) | SPA (`index.html`, niet gecachet) |
| al het andere | bestaande app |

De SPA houdt de URL's van de oude schermen (`/app/…`, `/account/…`). Een scherm overzetten naar de SPA = een
`location` erbij in `web/spa-paths.conf` (voorbeeld staat in het bestand).
Terugdraaien = die regel weer weg.

**Vertrouwde proxy.** nginx neemt `X-Forwarded-For` alleen over van `TRUSTED_PROXY` (de tunnel of proxy ervoor) en
geeft de bestaande app alleen het echte adres van de bezoeker door. De bestaande app vertrouwt precies één adres:
het vaste adres van `web` op het interne netwerk (`WEB_PROXY_IP`). Laravel krijgt het adres via FastCGI
(`REMOTE_ADDR`) en heeft geen eigen proxy-instelling nodig.

## Geheimen

Alleen als bestanden in `ops/secrets/` (staat in `.gitignore`), nooit in compose of `.env`:
`postgres_password`, `app_db_password` (met `app_database_url`, de volledige verbindings-URL voor de bestaande app),
`api_db_password`, `app_key`. `./init-secrets.sh` maakt ze één keer aan en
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

## Testomgeving

Uitrollen op de testomgeving gaat alleen via een servertaak (Beheer > Servertaken), na akkoord van Daniël. Die
servertaak volgt in een aparte PR.

## Nog niet in dit pakket

- Image-build en smoke-test in CI: pakket 0.4 (kernthread).
- Sessies, cache en queue in de database: pakket 0.7. Tot dan staan ze op `file`/`sync` (`.env.example`).
