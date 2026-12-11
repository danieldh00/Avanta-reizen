# Stand van de ombouw naar Laravel + Vue

Wordt in elke PR van de ombouw bijgewerkt, vóór de merge. Plan: omzetplan in de projectbestanden
(`plan/omzetplan-laravel-vue-2026-12-11.xlsx`); besluiten: `docs/adr/`.

## Nu
- Fase 0 (fundament), pakket 0.8 (Claude-inrichting en structuurcheck M0). Klaar: 0.1–0.7. 0.1: skelet van `backend/` (Laravel 13, alleen `/api` en `/up`) en `frontend/`
  (Vue 3 + TypeScript strict + Vite), besluiten 0001–0010.
- De bestaande app in `app/` draait ongewijzigd; de nieuwe stack is nog niet uitgerold.

## Klaar
| Pakket | Wat | PR |
|---|---|---|
| 0.1 | Monorepo-skelet en ADR's | #178 |
| 0.1b | CI-jobs `backend` en `frontend`; Claude-reviews ook voor `backend/`, `frontend/`, `ops/` | #179 |
| 0.2 | Kwaliteitspoorten backend: PHPStan/Larastan level max, Pint (preset laravel), dekking minimaal 80%, conventietest (PostgreSQL, uuid, timestamptz, centen), migratienummering met `database/laatste-migratie.txt` | #180 |
| 0.3 | Kwaliteitspoorten frontend: ESLint strictTypeChecked + Vue, Prettier, Vitest met dekking minimaal 80%; één API-client (`api.request` met Zod-schema, CSRF/419, 401 naar inloggen, 422 naar veldfouten, `ApiContractError`), routes standaard privé (`meta.public`), veilige terugkeer na inloggen, `useSubmit`, haakje `router/dev-routes.ts` voor voorbeeldschermen | #181 |
| 0.4 | CI en vangrails: CodeQL (`frontend/`), Semgrep, `guards` (`tools/stack-guards.js`), `ops-images` (build, rooktest, Trivy), wekelijkse composer/npm audit, tags + GitHub Releases, fragment in `changes/` ook voor `backend/`/`frontend/`, `.githooks/pre-push`, afvinklijst `docs/GITHUB-INSTELLINGEN.md`; SPA-bestanden onder `/spa-assets/` | #183 |
| 0.4b | E2E: Playwright op 1440 en 375 px met axe (WCAG 2.2 AA) tegen Laravel en de gebouwde SPA, job `e2e` | #184 |
| 0.5 | Docker en strangler-proxy: API-image (PHP-FPM 8.5), web-image (nginx + SPA), `ops/docker-compose.yml` met de bestaande app erachter, smoke-test; testomgeving op één stack (`deploy/apps01`) | #182 |
| 0.6 | Schermopbouw: drie mockups, Daniël koos optie B (gedeeld scherm: lijst links, zijpaneel van 520 px rechts; onder 1024 px schermvullend, onder 720 px ingeklapt menu) | geen code |
| 0.7 (deel 1) | Backend inloggen: gebruikers (uuid), Fortify headless + Sanctum SPA onder `/api/auth`, `/api/user`, ingelogd blijven per rol, append-only auditlog met bewaartermijn (`audit:purge`), `user:create`; migraties 0001–0003 | #186 |
| 0.7a | Componentenbibliotheek in `frontend/src/components/` (AppShell, PageHeader, FilterBar, DataList, SplitView, SidePanel, PanelTabs, invoervelden met MoneyInput in centen, ActionBar, ConfirmDialog, StatusBadge, meldingen, staten, ExportButton), elk met Vitest + axe; lintregel en conventietest tegen kale tabellen, invoer, knoppen en dialogen in views; voorbeeldpagina `/componenten` alleen in ontwikkeling | #187 |
| 0.7 (deel 2) | Inlogscherm in de SPA (`/inloggen`, terug naar `?terug=`), uitloggen, Nederlandse meldingen van Laravel (`lang/nl`), CORS uit, limiet op `/sanctum/csrf-cookie`, e2e-test van inloggen | #189 |
| 0.8 (deel 1) | Claude-inrichting voor de nieuwe stack: `backend/CLAUDE.md`, `frontend/CLAUDE.md`, hooks (sandbox met `app_test` en `DB_*`, Pint/ESLint/Prettier na elke bewerking, migraties en `routes/web.php` bewaakt), skills `/nieuwe-route` en `/nieuw-scherm`, `/nieuwe-migratie` en `/pr-afronden` voor beide stacks; `.md` in een productmap vraagt geen releasenotes | (deze PR) |

## Volgende
0.8 deel 2: structuurcheck M0 (.xlsx in de projectbestanden).

## Snelheid (gemeten per fase)
- 0.7 inlogscherm: eerste keer laden 185 kB JS (63 kB gzip) in de hoofdbundel plus 9 kB (4 kB gzip) voor het
  scherm, de formulieronderdelen en `useSubmit`, 6 kB CSS en de lettertypen (55 kB, alleen bij het eerste bezoek).
  Inloggen zelf: twee verzoeken (CSRF-cookie, login) plus `/api/user`. Vergelijking met het huidige inlogscherm op
  60 ms RTT volgt op de testomgeving, zodra die de nieuwe stack draait (#182).
- Bundel na 0.3: 176 kB (59 kB gzip) voor Vue, router en Zod samen; na 0.1 was dat 90 kB (35 kB gzip). Zod is het
  grootste deel. Na 0.7 is de hoofdbundel 3 kB gzip groter; `zod/mini` is voorlopig niet nodig.

## Nog te doen binnen fase 0
- Maximaal één dag ingelogd voor rollen met `gegevens.*`-rechten zodra er rollen zijn (fase 1).
- Geen `trustProxies` in Laravel: nginx verwerkt `X-Forwarded-For` zelf (`real_ip`, alleen van de vertrouwde proxy) en
  geeft het echte adres als `REMOTE_ADDR` door. Met `trustProxies` zou Laravel de ruwe kop van de bezoeker lezen, en
  die is te vervalsen.

## Open voor Daniël
- Afvinklijst GitHub-instellingen (`docs/GITHUB-INSTELLINGEN.md`): verplichte controles `backend`, `frontend`,
  `codeql`, `semgrep`, `guards`, `ops-images` in de ruleset van main, nadat ze één keer op main gedraaid hebben.
