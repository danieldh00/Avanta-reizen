# Avanta Reizen — werkgeheugen

> Korte ingang voor agents: `AGENTS.md` (kaart, commando's, kernregels). Dit bestand is het volledige werkgeheugen; bij
> tegenspraak geldt dit bestand. Vaste werkwijze om verbruik te besparen: sectie *Zuinig werken* in `AGENTS.md`.

> **Werkwijze en context:** de algemene werkwijze (projectonafhankelijk) staat in
> `docs/WERKWIJZE.md`; de Avanta-specifieke context (product, bedrijfsregels, omgeving) in `docs/AVANTA-CONTEXT.md`;
> de indeling in modules, de gedeelde kernbestanden en de regels voor parallel werken in `docs/ARCHITECTUUR.md`.

## Product
Avanta Reizen: christelijke, avontuurlijke groepsreizen (kamperen, verre reizen, jeugd/jongeren/plus). Fase 1: de
publieke website nabouwen (zelfde URL's, huisstijl en content als www.avantareizen.nl). Fase 2: CRM achter de site.
Details en open vragen: `docs/AVANTA-CONTEXT.md` en `docs/OPZET-WEBSITE.md`.

## Branchmodel
- **`main`** is de productie- en defaultbranch; `release.yml` verwerkt daar de releasenotes.
- **Nooit rechtstreeks op `main` werken.** Elke taak in een eigen branch `feature/<naam>` of `claude/<naam>` (de door
  de sessie toegewezen `claude/...`-branch telt als zodanig), altijd vers vanaf `main`:
  ```sh
  git fetch origin main
  git checkout -B claude/<naam> origin/main
  ```
- Werkwijze per taak: wijzigen → geraakte tests → releasenotes-bestand `changes/<naam>.md` (als `app/` is gewijzigd;
  **geen** versie-bump, geen `CHANGELOG.md`) → `README.md` bijwerken (bij features/setup) → `git push -u origin <branch>`
  → **draft-PR** naar `main` → klaar: *ready for review* → CI groen (`ci.yml` + `version.yml`) → **Claude-review**
  (`claude-review.yml`: jobs *Claude code review* en *Claude security review*, de verplichte controles; opmerkingen
  oplossen of met reden beantwoorden) → auto-merge. Na het mergen de branch verwijderen.
- **Harde regel: nooit mergen zonder geslaagde Claude code review én security review** op de huidige head. Geen
  admin-merge, geen bypass van de ruleset. Wat de workflow zelf bewust overslaat (docs/tests-only, `.md`-bestanden) valt erbuiten.
- **PR-grootte** (Daniël 12-12): redelijk grote PR's mogen, bijvoorbeeld een heel pakket met API en scherm in één PR, als dat
  sneller gaat; tests, review en kwaliteit blijven gelijk.
- **Nummering bij parallelle threads** (Daniël 12-12): migraties en ADR's krijgen vaste blokken per domein in
  `docs/omzetting/migratienummers.md` (gaten mogen; nooit "het volgende vrije" nemen; blokken deelt de coördinator uit).
  Conflict in `laatste-migratie.txt` of de ADR-index: hoogste waarde houden, eigen nummer nooit verschuiven. Gedeelde
  lijsten (menu, routes, `spa-paths.conf`, inventaris): beide regels houden. Rebase op `main` vlak voor de merge; een
  migratie met data of op gedeelde tabellen draait als enige. Eén domein per map; twee threads nooit in hetzelfde bestand.
  Geldt voor de nieuwe stack (`backend/`); `app/` houdt zijn eigen nummering.
- Loopt `main` voor op je branch: `git fetch origin main && git rebase origin/main` vlak voor de merge.
- **Versie en releasenotes zijn automatisch**: een PR verandert `version` in `app/package.json` en `app/CHANGELOG.md`
  **niet**. Elke PR die `app/` wijzigt voegt één bestand `changes/<korte-naam>.md` toe (formaat: `changes/README.md`).
  Na de merge geeft `release.yml` (`tools/release-notes.js`) elk fragment het volgende versienummer (patch + 1, na x.y.9
  de volgende minor; `bump: minor` kan; `bump: major` alleen op Daniëls woord), werkt beide bestanden bij, verwijdert het
  fragment en commit naar `main` met `[skip ci]`. De PR-check `version-must-increase` bewaakt dat; alleen docs/CI zonder
  effect: label `geen-releasenotes`. Voor de push naar de beschermde `main` is het secret `RELEASE_PUSH_TOKEN` nodig
  (beheerder-PAT) met *Repository admin* als bypass in de ruleset.
- **Kosten van de Claude-review** zijn begrensd: docs/tests-only wordt overgeslagen, en `.md`-bestanden (docs,
  `changes/`, README's, `CLAUDE.md`, `AGENTS.md`, skills) tellen niet als code: een PR met alleen `.md`
  draait alleen `guards` (root-tests in `tests/` en de controle van de releasenotes), geen app-tests en geen review; de
  andere verplichte controles slagen dan zonder werk; wijzig `claude-review.yml` alleen in een eigen PR (de review slaat
  zichzelf dan over, `guards` bewaakt dat); concept-PR's worden niet
  gereviewd, een volgende push wordt alleen op het nieuwe deel beoordeeld; het model komt uit de repository-variabelen
  `CLAUDE_REVIEW_MODEL` (eerste review) en `CLAUDE_REVIEW_MODEL_PUSH` (per push). De reviews draaien op het
  Claude-abonnement (secret `CLAUDE_CODE_OAUTH_TOKEN`, aanmaken met `claude setup-token`).

- **Twee stacks naast elkaar**: `app/` (Node, server-gerenderd) draait tot de overstap; de eerste Vue-poging binnen
  `app/` is op 25-11-2026 teruggedraaid (`docs/VUE-OMBOUW.md`) en komt daar niet terug. Sinds 11-12-2026 bouwt Daniëls
  ombouw de nieuwe stack in `backend/` (Laravel-API) en `frontend/` (Vue-SPA) voor CRM, Beheer en reizigersaccount;
  de publieke site blijft voorlopig server-gerenderd (`docs/adr/0004`). Regels per stack: `backend/CLAUDE.md` en
  `frontend/CLAUDE.md`; stand: `docs/STAND.md` (alleen de kernthread werkt hem bij) plus één bestand per PR in
  `docs/stand/` (geen merge-conflicten tussen parallelle PR's).

## Stack en mappen
Node 22 + Express 5 (routes met een patroon per parameter via `routePath`, `app/src/route-path.js`), server-gerenderde HTML, PostgreSQL 17 (enige database), geen CDN's. Eén bouwstap, alleen in het image: `app/tools/minify-public.js`
(esbuild, ontwikkelafhankelijkheid) verkleint de publieke CSS en JS; de bron in `app/public/` blijft leesbaar en lokaal
en in de tests draait de app op die bron.
Per map onder `app/src/` staat een eigen `CLAUDE.md` met de bestanden van die map; een feature-PR werkt dát bestand bij,
niet deze tabel (alleen een nieuwe map krijgt hier een regel).
| Pad | Inhoud |
|---|---|
| `app/src/server.js` | Express-app, beveiligingskoppen (CSP zonder inline `<style>`, noindex tot go-live), statische bestanden, `/media` |
| `app/src/services.js` | `createServices` (alle gedeelde diensten per module: instellingen, logboek, mail, back-ups, bewaking, betalingen, …; ook op `app.locals`) en `startBackgroundTasks` (timers en planners; een nieuwe achtergrondtaak komt hier) |
| `app/src/database/` | pool, transacties en migraties (één bestand per migratie); details per bestand: `app/src/database/CLAUDE.md` |
| `app/src/site/` | publieke website: routes, queries, weergave, SEO, doorverwijzingen; details per bestand: `app/src/site/CLAUDE.md` |
| `app/src/contact/` | contactformulier op `/contact/` en de berichten in het CRM (`/app/berichten/`); details per bestand: `app/src/contact/CLAUDE.md` |
| `app/src/booking/` | aanmeldformulier en de aanmeldingen in het CRM; details per bestand: `app/src/booking/CLAUDE.md` |
| `app/src/account/` | `/account/`: registreren, inloggen, Mijn reizen; details per bestand: `app/src/account/CLAUDE.md` |
| `app/src/export/` | eigen .xlsx-schrijver; gebruik hem voor elke Excel-export; details per bestand: `app/src/export/CLAUDE.md` |
| `app/src/infobrief/` | infobrief aan de deelnemers van een vertrek: opstellen, voorbeeld, testmail, versturen in de achtergrond, verzendoverzicht (recht `infobrief`); details per bestand: `app/src/infobrief/CLAUDE.md` |
| `app/src/crm/` | schil van `/app/`: toegang, gebruikers, rechten, 2FA, opmaak, overzicht; details per bestand: `app/src/crm/CLAUDE.md` |
| `app/src/persons/` | deelnemers, samenvoegen, inzage en wissen, deelnemerslijsten, AVG-opschoning; details per bestand: `app/src/persons/CLAUDE.md` |
| `app/src/payments/` | betalingen, overzicht, herinneringen, online betalen; details per bestand: `app/src/payments/CLAUDE.md` |
| `app/src/beheer/` | `/app/beheer/` (recht `systeem`): instellingen per groep en systeemschermen; details per bestand: `app/src/beheer/CLAUDE.md` |
| `app/src/system/` | updates, onderhoudsmodus, servertaken, logboek, bewaking; details per bestand: `app/src/system/CLAUDE.md` |
| `app/src/backup/` | versleutelde back-ups, Google Drive, hersteltest; details per bestand: `app/src/backup/CLAUDE.md` |
| `app/src/media/` | fotobibliotheek (recht `media`); details per bestand: `app/src/media/CLAUDE.md` |
| `app/src/trips/` | reizen, reistypes en landen, reisleiders (recht `reizen`); details per bestand: `app/src/trips/CLAUDE.md` |
| `app/src/cms/` | pagina's in blokken, menu's, blog, FAQ (recht `content`); details per bestand: `app/src/cms/CLAUDE.md` |
| `app/src/mail/` | mailer, opmaak en meldingen aan kantoor; details per bestand: `app/src/mail/CLAUDE.md` |
| `app/src/shared/` | kleine hulpfuncties voor meerdere modules: tekstinvoer, datums in Europe/Amsterdam, omgeving van de opdrachtregel; details per bestand: `app/src/shared/CLAUDE.md` |
| `app/src/security/` | kluis, limieten, netguard, captcha, CSP; details per bestand: `app/src/security/CLAUDE.md` |
| `app/src/types/` | alleen typen (`.d.ts`, geen code, geen bouwstap) voor `npm run typecheck`: `express.d.ts` (velden die de eigen middleware op `req` zet: `user`, `session`, `pending`, `customer`) en `database.d.ts` (`AvantaDb`, `AvantaDbClient`: gebruik die in JSDoc in plaats van `{query: Function}`) |
| `app/src/dev/seed/` | testdata voor de testomgeving (alleen via `servertaken.sh testdata`); details per bestand: `app/src/dev/seed/CLAUDE.md` |
| `app/public/` | `css/site.css` (huisstijl van de huidige site via `--av-*`-variabelen, breekpunten 1024/768), `css/crm.css` (opmaak van het CRM en Beheer, bouwstenen voor lijsten uit `crm/ui.js`, alleen daar geladen na `site.css`; breekpunt 800), `js/site.js` (kop, mobiel menu, zoekvenster), `js/rich-editor.js` + `js/rich-text-clean.js` (teksteditor van het CRM op elk `textarea.cms-richtext`), `images/theme/` (texturen uit het oude thema), fonts en logo lokaal |
| `app/tools/import-wordpress.js` | import van de huidige site (`tools/import/parse.js`, `sanitize.js`) |
| `app/tools/design-check/` | design-controle met Playwright op 1440/375: `seed.js` (testgegevens), `check.js` (`--full` of `--paths=`), `changed-screens.js` (gewijzigde bestanden → schermen voor de CI-job `design`; nieuwe module met schermen = regel in `SCREEN_RULES`), `ci-summary.js` (samenvatting bij de job), `page-checks.js` (metingen in de browser), `accessibility.js` (axe, `--axe`), `report.js` (.xlsx), `overview.js` (schermafbeeldingen per soort scherm), `login.js`, `credentials.js` (alleen lokaal), `guards.js` (alleen lokale database en app) |
| `app/tools/typecheck.js` | `npm run typecheck`: `tsc` foutloos plus `noImplicitAny` per bestand binnen `app/typecheck-baseline.json` (alleen omlaag, `npm run typecheck:update`) |
| `app/tools/minify-public.js` | verkleint `public/css` en `public/js` bij het bouwen van het image (Dockerfile, stap `minify`); niet in de draaiende app |
| `app/tools/layout-compare.js` | DOM-meting nieuw tegen live op 1440/375 (referentie `test/fixtures/layout-live.json`, test met `LAYOUT_BASE_URL`) |
| `app/test/` | `node --test`, één `<onderwerp>.test.js` per module of scherm (bijv. `payments.test.js`, `cms-faq.test.js`); `units.test.js` zonder database, de rest met PostgreSQL via `TEST_DATABASE_URL`; `helpers/`, `fixtures/` |
| `changes/`, `tools/`, `tests/` | releasenotes-fragmenten en het releasescript (root) |
| `backend/`, `frontend/` | nieuwe stack in opbouw (Laravel-API en Vue-SPA, strangler naast `app/`); eigen werkgeheugen in `backend/CLAUDE.md` en `frontend/CLAUDE.md`, besluiten in `docs/adr/`, stand in `docs/STAND.md`. Code, identifiers en codecommentaar daar in het Engels; docs en UI-teksten in het Nederlands |

Regels:
- **HTML altijd via `html\`…\``** (escapet alles); `raw()` alleen voor HTML die bij de import door `sanitizeHtml` is gegaan.
- **SQL altijd met `$1`-parameters**, nooit tekst plakken; geen `SELECT *`.
- **Gevoelige velden** (`sensitive: true` in `booking/fields.js`: kerkgenootschap, medische bijzonderheden, geboortedatum,
  paspoort) alleen versleuteld opslaan via `vault.seal`, per blok bij de persoon (`persons/persons.js`, AAD
  `persons:<blok>:<id>`); art. 9-velden alleen met eigen toestemmingsvinkje (`consentFor`, tabel `consents`). Hoofdsleutel: `AVANTA_MASTER_KEY` of `DATA_DIR/master-key`.
- **Invoercontrole van formulieren** met Zod: één schema per formulier, gemaakt uit de velddefinitie met
  `schemaFromFields` (`shared/form-schema.js`), regels over meer velden met `superRefine`, controleren met `parseForm` (`parseFormAsync` bij een wachtende controle,
  zoals `newPasswordRule` voor een nieuw wachtwoord); eigen meldingen per veld via `messages`;
  het type van de waarden via `z.infer` in JSDoc. Geen losse controle per veld ernaast schrijven. Waarden uit de
  querystring via `queryText`/`allowedKey` (`shared/text.js`).
- Openbare formulieren: limiet (`createRateLimiter`), herkomstcontrole, honeypot en ondertekend tijdstempel; plus
  `captchaField`/`captcha.check` (`security/captcha.js`, actie per formulier) als laatste controle.
- Nieuwe migratie: een nieuw bestand `app/src/database/migrations/NNN-korte-naam.js` met het eerstvolgende nummer, en de bestandsnaam ervan in `migrations/laatste-migratie.txt` (geeft met opzet een git-conflict als twee takken hetzelfde nummer nemen; dan rebasen en je eigen bestand hernummeren; `migrations.js` zelf niet wijzigen); een migratie op `main` verandert nooit meer. Elke migratie werkt ook met de vorige versie van de code: eerst toevoegen, weghalen/hernoemen/verplicht maken pas in een latere release (`docs/ARCHITECTUUR.md` §3, test `migrations-compatible.test.js`).
  De laatste migratie staat in `migrations/laatste-migratie.txt`; een nieuwe neemt het volgende nummer. Eén migratie-PR tegelijk.
- **Instellingen** altijd in `FIELDS` van hun groep (`beheer/instellingen/<groep>.js`, samen `SETTING_FIELDS`) met een sectie in `GROUP` van hetzelfde bestand, nooit een
  eigen tabel of losse env-variabele; geheimen als `type: 'secret'`. Waarden synchroon via `settings.get(key)` (geladen
  door de middleware in `server.js`); wijzigen alleen via `settings.update` met audit in dezelfde transactie.
- URL's gelijk houden aan de oude site (`/reis/<slug>/`, `/reisleider/<slug>/`, `/reis-categorie/<slug>/`, `/<blog-slug>/`,
  pagina's op hun volledige pad); oude varianten krijgen een 301.
- **Noindex tot go-live**: indexeren staat uit (Beheer > Vindbaarheid > Zoekmachines, `seoIndexing`; `SITE_INDEXABLE`
  is alleen de startwaarde); pas op Daniëls woord aan. Site-instellingen per verzoek uit `res.locals.site`
  (`site/site-settings.js`): basisadres, naam, titels, contact; nooit `req.headers.host` of een vaste `SITE_URL` in code.
- Afbeeldingen staan in `DATA_DIR/media` (niet in git); de import zet ze daar neer.

## Checklist voor elke nieuwe feature (zonder dat Daniël erom vraagt)
- **Documentatie**: `README.md` bijwerken bij features, instellingen, installatie of reviewproces; fragment
  `changes/<naam>.md` bij elke wijziging in `app/`.
- **Tests** verplicht, ook voor randgevallen; dezelfde database als productie in de tests.
- **Beveiliging** (ASVS L2 + AVG): rechten op de server afdwingen (frontend verbergt alleen), id's uit de URL altijd
  samen met eigenaar/tenant opzoeken, parameters in SQL altijd gebonden, invoer server-side saneren, elk openbaar of
  duur endpoint een limiet, uploads op inhoud controleren. Tests per nieuwe route: andere eigenaar → 404, ontbrekend
  recht → 403. Nooit tokens of persoonsgegevens in logs, audit of frontend.
- **AVG-documenten**: verandert een PR iets aan persoonsgegevens (veld, koppeling, bewaartermijn), werk dan ook
  `docs/avg/` bij (verwerkingsregister, verwerkers, DPIA, tekstvoorstel privacyverklaring).
- **Queries**: geen `SELECT *`, geen N+1, index op nieuwe filters van groeiende tabellen.
- **UI**: netjes uitgelijnd op 1440 en 375 px. CI controleert dat met Playwright op de schermen die de PR raakt (job
  `design`, faalt bij ernst hoog; uitsneden en .xlsx in het artefact `design-controle`), met toegankelijkheid via axe
  (WCAG 2.1 AA, `--axe`). Lokaal: `tools/design-check/` met `--paths=` (en `--axe`) voor de geraakte schermen;
  schermafbeeldingen alleen als uitsnede van een bevinding.
- **Externe koppeling**: instelling in de app, status en logboek zichtbaar, nooit tokens in de uitvoer.
- Noem in de PR-beschrijving kort hoe aan de checklist is voldaan.

## Codestijl
- Beschrijvende namen (geen namen van één letter behalve `i`/`j`/`x`/`y`, geen cryptische afkortingen). Maatstaf voor
  namen, lengte van functies en bestanden, opbouw van een routebestand en commentaar: `docs/WERKWIJZE.md`, *Leesbare
  code*; ESLint bewaakt namen, diepte, parameters en callbacks overal, en complexiteit (20) en bestandslengte (600)
  in `app/src/` en `app/tools/`.
- Elke functie een `/** … */`-blok in het Nederlands (wat, `@param`, `@returns`); elk bestand een kopcommentaar.
- **Lint en typecontrole**: `npm run lint` (ESLint, `app/eslint.config.js`) moet schoon zijn. Elk bestand onder
  `app/src/` en `app/tools/` begint met `// @ts-check` (de test `test/ts-check.test.js` bewaakt het, `@ts-nocheck`
  mag niet); `npm run typecheck` controleert ze op hun JSDoc. Typ in JSDoc met `any` of een echte vorm, niet met
  `object` (daar kun je geen velden van lezen). `npm run typecheck` (`tools/typecheck.js`) bewaakt ook `noImplicitAny`
  per bestand tegen `app/typecheck-baseline.json`: nieuwe code krijgt types, een bestand mag er niet meer meldingen bij
  krijgen; daalt het aantal, dan faalt de controle tot je dat vastlegt met `npm run typecheck:update` (SC07). Uitzondering op een regel alleen met
  `// eslint-disable-next-line <regel>` en de reden erboven.
- **Dekking**: CI draait `npm run test:coverage` met een drempel (regels 95%, takken 85%, functies 93%); nieuwe code
  krijgt tests zodat de dekking niet zakt.
- Bestandsnamen in kebab-case. Geen losse bestanden (screenshots, exports) in de root; die horen in de projectbestanden.

## Harde regels
- UI-teksten, commentaar, changelog en docs in het **Nederlands**; tijden in Europe/Amsterdam.
- Exports: **Excel (.xlsx), geen CSV**, tenzij expliciet anders gevraagd.
- **Geen verwijzingen naar andere projecten** (namen, repository's, bestandspaden, containernamen) in code,
  commentaar, docs, changelog, commits of PR-teksten; ook niet als bron van een aanpak. De test
  `tests/geen-andere-projecten.test.js` bewaakt de bestanden.
- Geen modelnamen/-ID's in commits, PR's, code of docs. Nooit secrets, wachtwoorden of persoonsgegevens in repo,
  chat of geheugen.
- **Servertaken**: geef Daniël nooit losse servercommando's in de chat; zie `docs/WERKWIJZE.md`, *Servertaken en scripts*.
  Heeft een PR iets op de server nodig dat `install.sh` (draait bij elke update) niet zelf doet: één regel in
  `HOST_TASKS` (`app/src/system/host-tasks.js`) én in `tasks` van `backend/config/host-tasks.php` (nieuwe stack, zelfde
  id), plus een functie `hosttask_<id>` + id in `deploy/apps01/servertaken.sh`;
  Daniël draait dan het vaste commando uit Beheer > Servertaken.
- **Structuurcheck bij elke grote mijlpaal**: draai de skill `/structuurcheck` (typecontrole, architectuur, tests,
  beveiliging, beheer) zonder dat Daniël erom vraagt. Een grote mijlpaal is: de afronding van een pakket uit het
  vervolgplan, een nieuwe minor-versie (bijv. 0.36 → 0.37), een migratie die een nieuw domein of nieuwe tabellen met
  persoonsgegevens toevoegt, en altijd vóór de livegang (`docs/GO-LIVE.md`). Bevindingen gaan als .xlsx naar de
  projectbestanden (`audit/`); fixen pas na Daniëls akkoord.
- Ruwe bestanden van GitHub altijd op een vaste commit-SHA, nooit op een branch.
- **Nooit `pkill -f`** in de cloud-sandbox; stop een testserver op poortnummer (`kill $(lsof -ti tcp:<poort>)`).

## Lokaal draaien en testen
```sh
cd app && npm install
DATABASE_URL=postgres://… DATA_DIR=/tmp/avanta node tools/import-wordpress.js   # content + afbeeldingen van de huidige site
DATABASE_URL=postgres://… DATA_DIR=/tmp/avanta PORT=3400 node src/server.js     # http://localhost:3400/
TEST_DATABASE_URL=postgres://…/avanta_test npm test                              # tests (wist de testdatabase!)
npm run lint && npm run typecheck                                                # ESLint en JSDoc-typecontrole
TEST_DATABASE_URL=postgres://…/avanta_test npm run test:coverage                 # tests met dekkingsdrempel (zoals CI)
cd .. && node --test "tests/*.test.js"                                           # releasescript
kill $(lsof -ti tcp:3400)                                                        # testserver stoppen (nooit pkill -f)
```
In de cloud-sandbox: lokale PostgreSQL 16 in `/usr/lib/postgresql/16/bin` (poort 5433); Node's `fetch` door de proxy met
`NODE_USE_ENV_PROXY=1 NODE_EXTRA_CA_CERTS=/root/.ccr/ca-bundle.crt`. Docker is daar niet beschikbaar; CI bouwt en
smoketest het image. Layout controleren met `tools/design-check/check.js --paths=…` op 1440 en 375 px (zie README, design-controle).

## Graphify (code-graph voor sessies)
Hulpmiddel in de sessie: Graphify (`graphifyy`, vaste versie in `.claude/hooks/graphify-start.sh`) bouwt bij sessiestart een kennisgraaf van de code (SessionStart-hook, geen model, geen sleutel; installatie van uv en graphifyy via PyPI, op vaste versie; de hook slaat CI over). Het zit niet in het product.
- `graphify def NAAM`, `graphify callers NAAM`, `graphify importers BESTAND`, `graphify outline BESTAND`, `graphify query "vraag"` geven file:line zonder brede greps. Leeg antwoord: val terug op `rg`.
- Zoek tekst-, SQL- of migratie-inhoud direct met `rg`, niet met `graphify query` (gemeten: zes keer duurder). `graphify callers` mist PHP-aanroepen via statische calls en `app()`: controleer PHP-callers altijd met `rg`.
- `graphify-out/` staat in `.gitignore` en wordt nooit gecommit. Na elke Edit/Write werkt de PostToolUse-hook
  `.claude/hooks/graphify-update.sh` de graaf op de achtergrond bij (ongeveer 1 seconde, faalt stil).
- Sturing: `.claude/hooks/graphify-guard.sh` geeft bij Grep/Read een hint met graph-treffers (blokkeert nooit). Docs: `graphify section "<kopje>"`. Geen `graphify claude install`.
- De subagents `callers` en `map` zoeken eerst met graphify (Bash alleen voor `graphify`), daarna met Grep.

## Extern zoeken en research: Firecrawl
- Gebruik standaard de Firecrawl-connector voor externe data en research: zoeken op het web, pagina's lezen, gestructureerde data (Alexandria), developer-docs, papers en wetgeving. Dus niet WebSearch, WebFetch of de `web-fetch`-agent.
- Zijn de Firecrawl-tools deferred, laad ze eerst met ToolSearch (zoekterm `firecrawl`). Geef subagents die extern zoeken dezelfde instructie mee.
- Alleen terugvallen op andere webtools als Firecrawl ontbreekt, faalt of niet geschikt is (pagina achter een login, lokale pagina). Meld dat in één regel.
- Zet nooit klantnamen, persoonsgegevens, interne hostnamen of secrets in zoekopdrachten of in `objective`.
