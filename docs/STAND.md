# Stand van de ombouw naar Laravel + Vue

Wordt in elke PR van de ombouw bijgewerkt, vóór de merge. Plan: omzetplan in de projectbestanden
(`plan/omzetplan-laravel-vue-2026-12-11.xlsx`); besluiten: `docs/adr/`.

## Nu
- Fase 0 (fundament), pakket 0.3 (kwaliteitspoorten frontend). Klaar: 0.1, 0.2. 0.1: skelet van `backend/` (Laravel 13, alleen `/api` en `/up`) en `frontend/`
  (Vue 3 + TypeScript strict + Vite), besluiten 0001–0010.
- De bestaande app in `app/` draait ongewijzigd; de nieuwe stack is nog niet uitgerold.

## Klaar
| Pakket | Wat | PR |
|---|---|---|
| 0.1 | Monorepo-skelet en ADR's | #178 |
| 0.1b | CI-jobs `backend` en `frontend`; Claude-reviews ook voor `backend/`, `frontend/`, `ops/` | #179 |
| 0.2 | Kwaliteitspoorten backend: PHPStan/Larastan level max, Pint (preset laravel), dekking minimaal 80%, conventietest (PostgreSQL, uuid, timestamptz, centen), migratienummering met `database/laatste-migratie.txt` | #180 |
| 0.3 | Kwaliteitspoorten frontend: ESLint strictTypeChecked + Vue, Prettier, Vitest met dekking minimaal 80%; één API-client (`api.request` met Zod-schema, CSRF/419, 401 naar inloggen, 422 naar veldfouten, `ApiContractError`), routes standaard privé (`meta.public`), veilige terugkeer na inloggen, `useSubmit`, haakje `router/dev-routes.ts` voor voorbeeldschermen | (deze PR) |

## Volgende
0.4 CI en vangrails · 0.5 Docker en proxy ·
0.6 mockup schermopbouw (3 opties) · 0.7a componentenbibliotheek · 0.7 inloggen + auditlog · 0.8 Claude-inrichting.

## Snelheid (gemeten per fase)
Nog geen schermen om te meten; de eerste meting volgt bij 0.7 (loginscherm tegen het huidige inlogscherm, 60 ms RTT).
- Bundel na 0.3: 176 kB (59 kB gzip) voor Vue, router en Zod samen; na 0.1 was dat 90 kB (35 kB gzip). Zod is het
  grootste deel; bij 0.7 meten of `zod/mini` nodig is.

## Open voor Daniël
- Ruleset van main: de nieuwe jobs `backend` en `frontend` als verplichte controle toevoegen (komt ook in de afvinklijst van 0.4).
- Na 0.4: afvinklijst GitHub-instellingen (`docs/GITHUB-INSTELLINGEN.md`).
- Na 0.6: keuze uit drie mockups voor de schermopbouw.
