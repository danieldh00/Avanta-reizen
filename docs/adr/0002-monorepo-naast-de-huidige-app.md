# 0002 Monorepo in deze repository, naast `app/`

- Status: aangenomen (11-12-2026)

## Besluit
De nieuwe stack komt in deze repository: `backend/` (Laravel), `frontend/` (Vue) en `ops/` (Docker, servertaken)
naast de bestaande `app/`. `app/` verdwijnt pas bij de cutover, in een aparte PR na akkoord.

## Gevolgen
- Oud en nieuw delen CI, ruleset en geschiedenis; één plek voor de strangler-aanpak.
- Kernbestanden van de nieuwe stack (bootstrap, providers, `routes/api.php`, config, migraties, `vite.config.ts`,
  `main.ts`, `router/index.ts`, workflows, CLAUDE.md) hebben één eigenaar tegelijk.
- Of de repository privé wordt is een aparte keuze.
