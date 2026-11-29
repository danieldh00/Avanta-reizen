# Database (`app/src/database/`)

Alleen wat voor deze map geldt; de algemene regels staan in de root-`CLAUDE.md` en gaan bij tegenspraak voor.
Indeling in modules en parallel werken: `docs/ARCHITECTUUR.md`. Wie in deze map een bestand toevoegt of de rol van
een bestand verandert, werkt dit bestand bij in dezelfde PR (niet de tabel in de root).

## Bestanden
- `db.js` (pool met tijdslimiet per query en verbindingsnaam, transactie die bij een weggevallen verbinding de oorspronkelijke fout teruggeeft, migreren zonder tijdslimiet)
- `migrations.js` (lader van `MIGRATIONS`)
- `migrations/NNN-korte-naam.js` (één bestand per migratie, positioneel; werkt ook met de vorige versie van de code, anders veld `contract` met de reden: `docs/ARCHITECTUUR.md` §3, bewaakt door `test/migrations-compatible.test.js`)
