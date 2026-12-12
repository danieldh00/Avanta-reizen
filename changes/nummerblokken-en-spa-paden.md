---
titel: Nummerblokken voor migraties en ADR's, Pagina's en Blog naar de SPA
---

## Nieuws
- In het nieuwe CRM openen Pagina's en Blog nu in de nieuwe omgeving.

## Changelog
- `MigrationConventionsTest`: gaten in de migratienummering mogen; elk nummer is uniek, oplopend en valt in een blok uit `docs/omzetting/migratienummers.md`; `laatste-migratie.txt` noemt het hoogste nummer.
- Nieuw `docs/omzetting/migratienummers.md` met blokken per domein voor migraties en ADR's; regels voor parallel werken in `backend/CLAUDE.md` en de skill `nieuwe-migratie`.
- `ops/web/spa-paths.conf`: `/app/paginas` en `/app/blog` (lijst, uuid en `nieuw`) naar de SPA; `/app/blog/categorieen-en-tags` blijft bij de bestaande app. Smoke-test uitgebreid.
