---
titel: CI en vangrails voor de nieuwe stack
---

## Changelog
- Nieuwe stack (Laravel + Vue): CodeQL op `frontend/` (`codeql.yml`, verplichte controle), Semgrep op `backend/` en
  `frontend/` (`semgrep.yml`), vangrails `tools/stack-guards.js` (`guards.yml`: één API-client, geen web-routes,
  `env()` alleen in config, geen IP-adressen of modelnamen), images bouwen, rooktest en Trivy voor `ops/`
  (`images.yml`), wekelijkse `composer audit` en `npm audit` (`security.yml`).
- Releases: na elke nieuwe versie een git-tag `v<versie>` met GitHub Release (`release.yml`); een wijziging in
  `backend/` of `frontend/` vraagt nu ook om een fragment in `changes/`.
- `.githooks/pre-push` draait vóór een push de snelle controles van de geraakte delen; `docs/GITHUB-INSTELLINGEN.md`
  is de afvinklijst voor de repo-instellingen.
- Vue-SPA: gebouwde bestanden onder `/spa-assets/`, zodat nginx ze naast de oude app kan serveren.
