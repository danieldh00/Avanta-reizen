---
titel: Migraties werken ook met de vorige versie
---

## Changelog
- Nieuwe regel *achterwaarts compatibel* voor migraties (`docs/ARCHITECTUUR.md` §3): een migratie voegt in één stap
  alleen toe (expand); weghalen, hernoemen, type wijzigen of verplicht maken (contract) komt in een latere release.
  Reden: bij een mislukte update zet het updatescript de vorige code terug, maar niet de database.
- `test/migrations-compatible.test.js` weigert in migraties vanaf 36 een kolom, tabel of view weghalen,
  `DROP CONSTRAINT`/`DROP INDEX`, `RENAME`, `ALTER [COLUMN] … TYPE`, `SET NOT NULL`, `DROP DEFAULT` en een nieuwe
  `NOT NULL`-kolom zonder `DEFAULT` (ook zonder het woord `COLUMN`), tenzij het bestand een veld `contract` met de reden
  heeft.
