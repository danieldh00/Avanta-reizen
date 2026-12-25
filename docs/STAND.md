# Stand van de ombouw naar Laravel + Vue

Alleen de kernthread werkt dit bestand bij (secties *Nu*, *Volgende*, *Open voor Daniël*), zodat parallelle PR's
hier geen conflicten geven. Elke andere PR van de ombouw zet zijn stand in een eigen bestand in `docs/stand/`
(werkwijze: `docs/stand/README.md`); dat bestand conflicteert nooit. Plan: omzetplan in de projectbestanden
(`plan/omzetplan-laravel-vue-2026-12-11.xlsx`); besluiten: `docs/adr/`.

## Nu
- Kern: structuurcheck M0 afgerond (op de punten na die met hun fase meekomen). Klaar: 1.1 rollen en rechten, 1.1b CRM-schil, 1.2 gebruikersbeheer, 1.3 wachtwoord en Mijn account, 1.4 auditlog, 3.6 tweestapsverificatie. De kluis voor gevoelige velden (cast `SealedJson`, sleutelrotatie) kwam met de mensen-thread in #203 (`docs/stand/2.B1-kluis.md`). Fase 0 klaar (0.1–0.8; 0.5 Docker en proxy in eigen PR). 0.1: skelet van `backend/` (Laravel 13, alleen `/api` en `/up`) en `frontend/`
  (Vue 3 + TypeScript strict + Vite), besluiten 0001–0010.
- De bestaande app in `app/` draait ongewijzigd; de nieuwe stack is nog niet uitgerold.
- Overstap testomgeving (Daniël 12-12, productie valt erbuiten): servertaak `004-testomgeving-overstappen` zet de testomgeving
  in één keer volledig op de nieuwe stack (WordPress-import, gebruikers en instellingen één op één uit het oude CRM, de
  publieke site op de API met de formulieren, alle klare schermen in `ops/web/spa-paths.conf`). Stand per onderdeel:
  `docs/stand/overstap-*.md`; besluit: `docs/adr/0011`.

## Klaar
Tot en met 1.1 in deze tabel (bevroren; kern-PR's blijven hier); daarna één bestand per PR in `docs/stand/`.

| Pakket | Wat | PR |
|---|---|---|
| 0.1 | Monorepo-skelet en ADR's | #178 |
| 0.1b | CI-jobs `backend` en `frontend`; Claude-reviews ook voor `backend/`, `frontend/`, `ops/` | #179 |
| 0.2 | Kwaliteitspoorten backend: PHPStan/Larastan level max, Pint (preset laravel), dekking minimaal 80%, conventietest (PostgreSQL, uuid, timestamptz, centen), migratienummering met `database/laatste-migratie.txt` | #180 |
| 0.3 | Kwaliteitspoorten frontend: ESLint strictTypeChecked + Vue, Prettier, Vitest met dekking minimaal 80%; één API-client (`api.request` met Zod-schema, CSRF/419, 401 naar inloggen, 422 naar veldfouten, `ApiContractError`), routes standaard privé (`meta.public`), veilige terugkeer na inloggen, `useSubmit`, haakje `router/dev-routes.ts` voor voorbeeldschermen | #181 |
| 0.4 | CI en vangrails: CodeQL (`frontend/`), Semgrep, `guards` (`tools/stack-guards.js`), `ops-images` (build, rooktest, Trivy), wekelijkse composer/npm audit, tags + GitHub Releases, fragment in `changes/` ook voor `backend/`/`frontend/`, `.githooks/pre-push`, afvinklijst `docs/GITHUB-INSTELLINGEN.md`; SPA-bestanden onder `/spa-assets/` | #183 |
| 0.4b | E2E: Playwright op 1440 en 375 px met axe (WCAG 2.2 AA) tegen Laravel en de gebouwde SPA, job `e2e` | #184 |
| 0.6 | Schermopbouw: drie mockups, Daniël koos optie B (gedeeld scherm: lijst links, zijpaneel van 520 px rechts; onder 1024 px schermvullend, onder 720 px ingeklapt menu) | geen code |
| 0.7 (deel 1) | Backend inloggen: gebruikers (uuid), Fortify headless + Sanctum SPA onder `/api/auth`, `/api/user`, ingelogd blijven per rol, append-only auditlog met bewaartermijn (`audit:purge`), `user:create`; migraties 0001–0003 | #186 |
| 0.7a | Componentenbibliotheek in `frontend/src/components/` (AppShell, PageHeader, FilterBar, DataList, SplitView, SidePanel, PanelTabs, invoervelden met MoneyInput in centen, ActionBar, ConfirmDialog, StatusBadge, meldingen, staten, ExportButton), elk met Vitest + axe; lintregel en conventietest tegen kale tabellen, invoer, knoppen en dialogen in views; voorbeeldpagina `/componenten` alleen in ontwikkeling | #187 |
| 0.7 (deel 2) | Inlogscherm in de SPA (`/inloggen`, terug naar `?terug=`), uitloggen, Nederlandse meldingen van Laravel (`lang/nl`), CORS uit, limiet op `/sanctum/csrf-cookie`, e2e-test van inloggen | #189 |
| 0.8 (deel 1) | Claude-inrichting voor de nieuwe stack: `backend/CLAUDE.md`, `frontend/CLAUDE.md`, hooks (sandbox met `app_test` en `DB_*`, Pint/ESLint/Prettier na elke bewerking, migraties en `routes/web.php` bewaakt), skills `/nieuwe-route` en `/nieuw-scherm`, `/nieuwe-migratie` en `/pr-afronden` voor beide stacks; `.md` in een productmap vraagt geen releasenotes | #190 |
| 0.8 (deel 2) | Structuurcheck M0 (`audit/structuurcheck-m0-nieuwe-stack-2026-12-11.xlsx` in de projectbestanden): 14 punten; back-up, 2FA en kluis-cast krijgen een eigen fase, kleine punten gaan mee in passende PR's | geen code |
| 1.1 | Rollen en rechten: dezelfde 5 rollen en 18 rechten als het huidige CRM (`Role`, `Permission`), kolom `users.role` (migratie 0004), één Gate per recht (`can:<recht>` op een route), `/api/user` geeft rol en rechten; SPA: `meta.permission` op een route, scherm "Geen toegang", menu via `visibleNav`; serviceproviders van domeinen worden vanzelf geladen | #191 |
| 1.1b | CRM-schil op `/app` (`CrmLayout`: menu per recht, kruimelpad, uitloggen) met overzichtsscherm; routes en menu per domein vanzelf geladen (`src/views/<domein>/routes.ts`, `nav.ts`); backend: disks `media` en `media-incoming` voor de fotobibliotheek | #193 |
| 1.2 | Gebruikersbeheer: `/api/gebruikers` (lijst, uitnodigen per mail via de queue, naam en rol wijzigen, blokkeren met einde van alle sessies, nieuwe uitnodiging), beschermingen (eigen rol, zichzelf blokkeren, laatste beheerder), `/api/auth/uitnodiging` met wachtwoordregels; migratie 0006 (`blocked_at`, `last_login_at`, `password_reset_tokens`); scherm Gebruikers (lijst + zijpaneel) en `/wachtwoord-instellen`; e2e als beheerder | #197 |
| 1.3 | Wachtwoord en Mijn account: `/api/auth/wachtwoord-vergeten` (zelfde antwoord voor elk adres, geen link voor geblokkeerden) en `/api/auth/wachtwoord-herstellen` (broker `users`, 60 minuten), `/api/account` (naam), `/api/account/wachtwoord` (met huidig wachtwoord, andere sessies eindigen) en `/api/account/overal-uitloggen`; beveiligingsmail na elk nieuw wachtwoord; `UserSessions` beëindigt sessies en remember-token (ook bij blokkeren en uitnodiging); schermen `/wachtwoord-vergeten`, `/wachtwoord-herstellen` en `/app/account`. "Ingelogd blijven" per rol bestond al (0.7, `docs/adr/0007`) | #200 |
| 1.4 | Auditlog: `/api/auditlog` (filters op gebruiker, actie, soort record, record, periode in Amsterdam, zoeken; 50 per pagina), `/api/auditlog/keuzes`, `/api/auditlog.xlsx` (OpenSpout, max. 50.000 regels, export zelf geaudit, limiet 10 per 10 minuten), recht `gebruikers` zoals in het huidige CRM; `AuditLabels` (omschrijving per actie, per domein geregistreerd), `Identity\UserDirectory` (id en naam voor andere domeinen); scherm `/app/auditlog` met zijpaneel; PHP-extensie `zip` in het API-image | #204 |
| 3.6 | Tweestapsverificatie (TOTP en herstelcodes via Fortify, migratie 0010), verplicht per instelling (niemand, bijzondere gegevens, iedereen) met middleware `RequireTwoFactor`, uitzetten door een beheerder, auditlog en mail; tweede stap in het inlogscherm, blok in Mijn account | #208 |

## Volgende
Structuurcheck M0: klaar zijn M0-01 hersteltest (#213; de kopie buiten de server wacht op de hostingkeuze, besluit
Daniël 12-12), M0-02 (1.1), M0-03 (3.6), M0-04 (#203), M0-05 API-contract (voorbeeldantwoorden in `contracts/`,
gecontroleerd door backend en SPA; verplicht voor nieuwe routes via `/nieuwe-route`), M0-07 foutregistratie in de SPA
(#215), M0-10, M0-11, M0-12 en M0-14 (#211). Nog: M0-06 (e2e per scherm), M0-08 (bewaking, fase 3.3) en M0-09
(wachtrijtabellen, migratie 0013 in fase 3.1) gaan mee met de pakketten die ze brengen.

Pakket 3.7 (overige Beheer-schermen, kern): vindbaarheid en captcha (#220), livegang-controle en servertaken
(`docs/stand/3.7-*.md`); de "Nu updaten"-knoppen van de huidige app komen niet terug. Regels in de livegang-controle
voor mail, bewaking, reisleidervenster, HSTS en homepage komen met hun eigen pakket (`GoLiveChecklist` per domein).

Migraties: 0001–0012 staan op main. Uitgegeven: 0013 wachtrijtabellen, 0016 opschoonrondes en 0017 logboek en
bewaking (achtergrondtaken-thread), 0014 aanmeldingen en `users.guide_id` (mensen-thread), 0015 FAQ, menu's en
lijstpagina's (CMS-thread), 0018 pagina's, berichten en doorverwijzingen (inhoud-thread, 2.A7). Nieuwe nummers
komen uit het blok van het domein in `docs/omzetting/migratienummers.md`; één migratie-PR tegelijk.

## Snelheid (gemeten per fase)
Tot en met 1.1 hieronder; nieuwe metingen in het bestand van de PR in `docs/stand/` (kopje *Snelheid*).
- 1.1b CRM-schil: hoofdbundel 187 kB (63 kB gzip), schil 1,3 kB en overzicht 0,3 kB los geladen (plus de gedeelde
  AppShell-onderdelen).
- 0.7 inlogscherm: eerste keer laden 185 kB JS (63 kB gzip) in de hoofdbundel plus 9 kB (4 kB gzip) voor het
  scherm, de formulieronderdelen en `useSubmit`, 6 kB CSS en de lettertypen (55 kB, alleen bij het eerste bezoek).
  Inloggen zelf: twee verzoeken (CSRF-cookie, login) plus `/api/user`. Vergelijking met het huidige inlogscherm op
  60 ms RTT volgt op de testomgeving, zodra die de nieuwe stack draait (#182).
- Bundel na 0.3: 176 kB (59 kB gzip) voor Vue, router en Zod samen; na 0.1 was dat 90 kB (35 kB gzip). Zod is het
  grootste deel. Na 0.7 is de hoofdbundel 3 kB gzip groter; `zod/mini` is voorlopig niet nodig.

## Vaste afspraken
- "Ingelogd blijven" alleen voor rollen zonder `gegevens.*`-rechten (redacteur, boekhouding; sinds 1.1).
- Geen `trustProxies` in Laravel: nginx verwerkt `X-Forwarded-For` zelf (`real_ip`, alleen van de vertrouwde proxy) en
  geeft het echte adres als `REMOTE_ADDR` door. Met `trustProxies` zou Laravel de ruwe kop van de bezoeker lezen, en
  die is te vervalsen.

## Open voor Daniël
- Tweestapsverificatie staat standaard op "niet verplicht". Vóór de livegang: Beheer > Instellingen > Toegang en
  beveiliging op "gebruikers met rechten op bijzondere gegevens" (of "iedereen") zetten (`docs/adr/0007`).
- Na de merge van #182 (Docker en proxy) schakelt de testomgeving binnen 15 minuten zelf om naar één stack.
  Controleer daarna dat de site en `/inloggen` (nieuw inlogscherm) werken; het oude CRM blijft op `/app/inloggen/`.
