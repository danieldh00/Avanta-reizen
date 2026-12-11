---
titel: E2E-tests wachten op het juiste adres
---

## Changelog
- `frontend/playwright.config.ts`: `vite preview` luistert expliciet op 127.0.0.1 (op de CI-runner wees `localhost`
  naar ::1, waardoor de job `e2e` bleef wachten tot de time-out), ruimere time-out en de uitvoer van de server in het log.
