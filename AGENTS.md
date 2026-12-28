# AGENTS.md — Avanta Reizen

Korte ingang voor AI-agents. Details: `CLAUDE.md` (volledig werkgeheugen), `app/src/<map>/CLAUDE.md` (bestanden per map),
`backend/CLAUDE.md` en `frontend/CLAUDE.md` (nieuwe stack: Laravel-API en Vue-SPA, stand in `docs/STAND.md`),
`docs/ARCHITECTUUR.md` (modules en parallel werken), `README.md` (overzicht).
**Projectthread?** De hooks draaien daar niet vanzelf: volg eerst `CLAUDE.md`, *Eerst in een projectthread*.
**Eén bron voor de regels:** staat iets in beide, dan geldt `CLAUDE.md`; dit bestand is de snelle kaart.

## Kaart van de codebase
| Pad | Inhoud |
|---|---|
| `app/src/server.js` | Express-app, beveiligingskoppen, statisch, `/media` |
| `app/src/services.js` | alle gedeelde diensten (`createServices`) en achtergrondtaken (`startBackgroundTasks`) |
| `app/src/site/` | publieke routes, queries, HTML-weergave (escaping via `html\`…\``) |
| `app/src/booking/` | aanmeldformulier → tabel `bookings`; aanmeldingen in het CRM (`crm-routes.js`) |
| `app/src/crm/` | schil van `/app/` (`routes.js`), toegang, gebruikers, rechten, opmaak; modules koppelen via `<module>/index.js` |
| `app/src/persons/`, `app/src/payments/` | personen/deelnemers/AVG-opschoning en betalingen in het CRM |
| `app/src/database/` | `db.js`, `migrations.js` (lader), `migrations/NNN-korte-naam.js` (één bestand per migratie, positioneel) |
| `app/src/security/` | versleuteling gevoelige velden, rate limit |
| `app/src/beheer/` | Beheer `/app/beheer/`: instellingen en secties per groep (`instellingen/<groep>.js`), opslag (`settings.js`), zoeken (`indeling.js`), routes |
| `app/tools/import-wordpress.js` | import van www.avantareizen.nl |
| `app/test/` | `node --test`, één `<onderwerp>.test.js` per module of scherm; DB-tests met `TEST_DATABASE_URL` |
| `app/package.json`, `app/CHANGELOG.md` | versie en changelog (beide automatisch, nooit zelf) |
| `backend/` | nieuwe Laravel-API: `app/Domains/<Onderwerp>/` (routes, modellen, commando's), migraties `NNNN_naam.php`; zie `backend/CLAUDE.md` |
| `frontend/` | nieuwe Vue-SPA: `src/api/` (Zod-clients), `src/components/` (bibliotheek), `src/views/`, `e2e/`; zie `frontend/CLAUDE.md` |
| `changes/` | releasenotes-fragmenten (zie `changes/README.md`) |
| `tools/release-notes.js` | verwerkt fragmenten na de merge; controleert PR's (`--pull-request`) |
| `tests/` | `node --test` voor de hulpmiddelen |
| `docs/` | `WERKWIJZE.md` (projectonafhankelijk), `AVANTA-CONTEXT.md` (product), `ARCHITECTUUR.md` (modules, kernbestanden, parallel werken), `CLAUDE-sjabloon.md` |
| `.claude/` | `agents/` (verkenners `map`, `callers`, `tests`, `design`), `skills/` (`/nieuwe-migratie` (beide stacks), `/nieuwe-route` en `/nieuw-scherm` (nieuwe stack), `/nieuw-crm-scherm` (oude app), `/servertaak`, `/pr-afronden`, `/claude-code-setup` van Anthropic, bron in `BRON.md`), `settings.json` met hooks in `hooks/`: sandbox klaarzetten bij de start (PostgreSQL op 5433, `npm ci` in `app/` en `frontend/`, `composer install`, `TEST_DATABASE_URL` en `DB_*`), harde regels afvangen vóór een commando of schrijfactie (ook releasenotes vóór `git push`, migraties op main, geen `backend/routes/web.php`), na elke bewerking ESLint (`app/`), ESLint + Prettier (`frontend/`) of Pint (`backend/`) |
| `.github/workflows/` | `ci.yml` (ook jobs `backend`, `frontend`), `e2e.yml`, `codeql.yml`, `semgrep.yml`, `zap.yml`, `guards.yml`, `images.yml`, `version.yml`, `release.yml`, `claude-review.yml`, `security.yml` |

## Commando's
```sh
cd app && TEST_DATABASE_URL=postgres://…/avanta_test npm test   # app-tests (wist de testdatabase)
npm run lint && npm run typecheck                                # ESLint en JSDoc-typecontrole (in app/)
DATABASE_URL=postgres://… PORT=3400 node src/server.js           # site op http://localhost:3400/
node --test "tests/*.test.js"                                    # releasescript (root)
node tools/release-notes.js --check                              # fragmenten controleren
node tools/stack-guards.js                                       # vangrails nieuwe stack
cd backend && php artisan test && vendor/bin/pint --test         # nieuwe backend (zie backend/CLAUDE.md)
cd frontend && npm run lint && npm run test:coverage             # nieuwe SPA (zie frontend/CLAUDE.md)
```

## Werkwijze en PR
- Algemene werkwijze: `docs/WERKWIJZE.md`; Avanta-context: `docs/AVANTA-CONTEXT.md`. **Wie de werkwijze verandert,
  werkt `docs/WERKWIJZE.md` bij in dezelfde PR.**
- Nooit rechtstreeks op `main`. Branch vers vanaf `origin/main` (`feature/<naam>` of `claude/<naam>`), één
  onderwerp per PR; een heel pakket (API en scherm) in één PR mag.
- Volgorde: wijzigen → geraakte tests → `changes/<naam>.md` (als `app/`, `backend/` of `frontend/` wijzigt) → `README.md` bij features/setup →
  push → draft-PR → *ready for review* → CI groen + verplichte **Claude code review** en **Claude security review** →
  bevindingen oplossen vóór auto-merge.
- **Versie en `app/CHANGELOG.md` nooit zelf aanraken**; `release.yml` doet dat na de merge. Alleen docs/CI zonder
  effect: PR-label `geen-releasenotes`.
- Geen verwijzingen naar andere projecten in bestanden, commits of PR-teksten (test `tests/geen-andere-projecten.test.js`).
- Geen modelnamen/-ID's in commits, PR's, code of docs. Geen secrets in repo of chat.

## Zuinig werken (vaste werkwijze)
1. **Gerichte opdracht**: lees alleen de genoemde bestanden en hun directe afhankelijkheden; geen brede greps. Zoek
   definities, aanroepen en samenhang eerst met **Graphify** (`graphify def|callers|importers|outline|query`, zie
   `CLAUDE.md`, *Graphify*); pas bij een leeg antwoord met `rg`. Tekst-, SQL- en migratie-inhoud direct met `rg`
   (niet `graphify query`), en PHP-callers altijd nog met `rg` controleren (statische calls en `app()` mist graphify).
2. **Reviews alleen waar het telt**: `claude-review.yml` slaat docs/tests-only over en `.md`-bestanden tellen niet als code
   (alleen `guards` draait dan: root-tests en releasenotes); concept-PR's worden niet
   gereviewd. Werk in een **draft-PR** tot het werk klaar is. Een nieuwe push annuleert een lopende review.
3. **Lokaal eerst alleen de geraakte tests**, pas daarna pushen.
4. **Eén afgebakend onderwerp per PR**; een heel pakket met API en scherm in één PR mag als dat sneller is.
5. **Na de merge afronden**: één korte afsluitende melding met de uitkomst; geen extra verificatierondes, tenzij Daniël erom vraagt.
6. **Simpele klussen** (tekst, releasenotes, kleine fixes) mogen op een lichter model.
7. Projectgeheugen compact houden: geen lijsten met afgeronde PR-nummers.
8. **Verkenners** (`.claude/agents/`): breed zoeken (`map`), aanroepen vinden (`callers`), tests draaien (`tests`) en de
   design-controle draaien (`design`)
   via deze subagents (`map`, `callers` en `tests` draaien op het lichtste model, Daniëls keuze 25-12); de hoofdsessie schrijft de code en beslist.
9. **Skills** (`.claude/skills/`): `/nieuwe-migratie`, `/nieuw-crm-scherm`, `/servertaak` en `/pr-afronden` volgen de vaste stappen; gebruik ze
   in plaats van de regels zelf bij elkaar te zoeken. De hooks in `.claude/settings.json` weigeren `pkill -f`, pushen
   naar main, `app/CHANGELOG.md`, het versienummer, een migratie die al op main staat, verwijzingen naar andere
   projecten en een `git push` zonder releasenotes bij een wijziging in `app/`, `backend/` of
   `frontend/` (`tests/claude-hooks.test.js`); in een projectthread draaien ze niet en houd je je er zelf aan.
