# Stand van de ombouw naar Laravel + Vue

Wordt in elke PR van de ombouw bijgewerkt, vóór de merge. Plan: omzetplan in de projectbestanden
(`plan/omzetplan-laravel-vue-2026-12-11.xlsx`); besluiten: `docs/adr/`.

## Nu
- Fase 0 (fundament), pakket 0.1: skelet van `backend/` (Laravel 13, alleen `/api` en `/up`) en `frontend/`
  (Vue 3 + TypeScript strict + Vite), besluiten 0001–0010.
- De bestaande app in `app/` draait ongewijzigd; de nieuwe stack is nog niet uitgerold.

## Klaar
| Pakket | Wat | PR |
|---|---|---|
| 0.1 | Monorepo-skelet en ADR's | #178 |
| 0.1b | CI-jobs `backend` (Pint, PHPUnit op PostgreSQL, composer audit) en `frontend` (vue-tsc, build, npm audit); Claude-reviews ook voor `backend/`, `frontend/`, `ops/` | (deze PR) |
| 0.5 | Docker en strangler-proxy: app-image (PHP-FPM 8.5), web-image (nginx + SPA), `ops/docker-compose.yml` met oude app erachter, smoke-test | (deze PR) |

## Volgende
CI-jobs `backend` en `frontend` + reviews ook voor de nieuwe mappen · 0.2 kwaliteitspoorten backend · 0.3 kwaliteitspoorten frontend · 0.4 CI en vangrails · 0.5 Docker en proxy ·
0.6 mockup schermopbouw (3 opties) · 0.7a componentenbibliotheek · 0.7 inloggen + auditlog · 0.8 Claude-inrichting.

## Snelheid (gemeten per fase)
Nog geen schermen om te meten; de eerste meting volgt bij 0.7 (loginscherm tegen het huidige inlogscherm, 60 ms RTT).

## Open voor Daniël
- Ruleset van main: de nieuwe jobs `backend` en `frontend` als verplichte controle toevoegen (komt ook in de afvinklijst van 0.4).
- Na 0.4: afvinklijst GitHub-instellingen (`docs/GITHUB-INSTELLINGEN.md`).
- Na 0.6: keuze uit drie mockups voor de schermopbouw.
