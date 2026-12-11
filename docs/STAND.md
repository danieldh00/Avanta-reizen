# Stand van de ombouw naar Laravel + Vue

Wordt in elke PR van de ombouw bijgewerkt, vóór de merge. Plan: omzetplan in de projectbestanden
(`plan/omzetplan-laravel-vue-2026-12-11.xlsx`); besluiten: `docs/adr/`.

## Nu
- Fase 0 (fundament), pakket 0.7 (inloggen + auditlog), deel 1 backend. Klaar: 0.1–0.4. 0.1: skelet van `backend/` (Laravel 13, alleen `/api` en `/up`) en `frontend/`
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
| 0.7 (deel 1) | Backend inloggen: gebruikers (uuid), Fortify headless + Sanctum SPA onder `/api/auth`, `/api/user`, ingelogd blijven per rol, append-only auditlog, `user:create`; migraties 0001–0003 | #186 |
| 0.6 | Schermopbouw: drie mockups, Daniël koos optie B (gedeeld scherm: lijst links, zijpaneel van 520 px rechts; onder 1024 px schermvullend, onder 720 px ingeklapt menu) | geen code |
| 0.7a | Componentenbibliotheek in `frontend/src/components/` (AppShell, PageHeader, FilterBar, DataList, SplitView, SidePanel, PanelTabs, invoervelden met MoneyInput in centen, ActionBar, ConfirmDialog, StatusBadge, meldingen, staten, ExportButton), elk met Vitest + axe; lintregel en conventietest tegen kale tabellen, invoer, knoppen en dialogen in views; voorbeeldpagina `/componenten` alleen in ontwikkeling | (deze PR) |

## Volgende
0.5 Docker en proxy ·
0.7 inloggen + auditlog · 0.8 Claude-inrichting.

## Snelheid (gemeten per fase)
Nog geen schermen om te meten; de eerste meting volgt bij 0.7 (loginscherm tegen het huidige inlogscherm, 60 ms RTT).
- Bundel na 0.3: 176 kB (59 kB gzip) voor Vue, router en Zod samen; na 0.1 was dat 90 kB (35 kB gzip). Zod is het
  grootste deel; bij 0.7 meten of `zod/mini` nodig is.

## Nog te doen binnen fase 0
- 0.7 deel 2: inlogscherm in de SPA en e2e-test van inloggen.
- Planner (`php artisan schedule:work` of cron) in de containers van `ops/`, zodat `audit:purge` dagelijks draait.
- Maximaal één dag ingelogd voor rollen met `gegevens.*`-rechten zodra er rollen zijn (fase 1).

## Open voor Daniël
- Afvinklijst GitHub-instellingen (`docs/GITHUB-INSTELLINGEN.md`): verplichte controles `backend`, `frontend`,
  `codeql`, `semgrep`, `guards`, `ops-images` in de ruleset van main, nadat ze één keer op main gedraaid hebben.
