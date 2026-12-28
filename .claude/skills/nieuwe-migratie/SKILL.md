---
name: nieuwe-migratie
description: Voegt een databasemigratie toe volgens de vaste regels (nummer, laatste-migratie.txt, expand/contract, tests). Gebruik bij elke wijziging aan het databaseschema.
---

# Nieuwe migratie

Volledige regels: `docs/ARCHITECTUUR.md` §3. In `app/` loopt hoogstens één migratie-PR tegelijk; voor `backend/`
geldt alleen het laatste deel hieronder (*Nieuwe stack*), met een nummer uit het blok van je domein.

## Stappen

1. **Vers vanaf main en nummer bepalen**
   ```sh
   git fetch origin main && git rebase origin/main
   cat app/src/database/migrations/laatste-migratie.txt
   ```
   Het nieuwe nummer is dat nummer + 1, met drie cijfers (`036`).
2. **Bestand maken**: `app/src/database/migrations/NNN-korte-naam.js` (kebab-case, Nederlands), met
   `// @ts-check`, een kopcommentaar (wat en waarom) en `module.exports = { id: NNN, name: '…', sql: `…` }`.
   Kijk naar de vorige migratie voor de vorm.
3. **`laatste-migratie.txt`**: zet er alleen de nieuwe bestandsnaam in. `migrations.js` zelf verandert niet.
4. **Achterwaarts compatibel (expand)**: de vorige versie van de code moet op het nieuwe schema blijven werken.
   Welke code de tabel of kolom gebruikt: `graphify query "<tabel>"` of de subagent `callers`, aangevuld met `rg`.
   - Mag: nieuwe tabel, kolom die leeg mag zijn of een `DEFAULT` heeft, index, CHECK of FK waaraan de vorige versie al
     voldoet (`NOT VALID` waar het kan).
   - Niet nu: `DROP`, `RENAME`, `ALTER … TYPE`, `SET NOT NULL`, `DROP DEFAULT`, een `NOT NULL`-kolom zonder `DEFAULT`.
     Dat is een latere contract-stap met een veld `contract: '<reden>'` in het bestand.
5. **Persoonsgegevens?** Gevoelige velden alleen versleuteld (`vault.seal`); werk `docs/avg/` bij
   (verwerkingsregister, DPIA, privacyverklaring). Een nieuw domein met persoonsgegevens = grote mijlpaal:
   draai daarna `/structuurcheck`.
6. **Queries**: index op nieuwe filters van groeiende tabellen; geen `SELECT *`.
7. **Testen**
   ```sh
   cd app && node --test test/migrations.test.js test/migrations-compatible.test.js
   ```
   plus de tests van de module die de tabel gebruikt.
8. **Releasenotes**: `changes/<naam>.md` (formaat: `changes/README.md`).

## Conflict in `laatste-migratie.txt`

Een andere PR nam hetzelfde nummer. Rebase op `origin/main`, hernoem je bestand naar het volgende nummer, pas `id` en
`laatste-migratie.txt` aan en draai de migratietests opnieuw. Een migratie die al op main staat verander je nooit
(de PreToolUse-hook weigert dat ook).

## Nieuwe stack (`backend/`)

Zelfde principes, andere vorm (`backend/CLAUDE.md`, *Regels*):

1. Nummer: het volgende nummer in het blok van je domein (`docs/omzetting/migratienummers.md`, nooit "volgende vrije"); `backend/database/laatste-migratie.txt` bevat het hoogste nummer van allemaal. Het nieuwe bestand heet `backend/database/migrations/NNNN_korte_naam.php`
   (vier cijfers, snake_case, Engels) en komt ook in `laatste-migratie.txt`.
2. Anonieme klasse `return new class extends Migration` met `up()` en `down()`; een PHPDoc boven de klasse zegt wat en
   waarom.
3. Datamodel: `uuid('id')->primary()`, `foreignUuid(...)`, `timestampTz`/`timestampsTz`, bedragen in centen
   (`bigInteger`), CHECK-constraints met `DB::statement`. Geen `id()`, `foreignId`, `timestamps()`, `float`/`decimal`,
   `morphs`, `softDeletes` of SQLite-code: `tests/Unit/MigrationConventionsTest.php` weigert ze.
4. Expand/contract zoals hierboven: eerst toevoegen, weghalen of verplicht maken pas in een latere release.
5. Testen:
   ```sh
   cd backend && php artisan test --filter=MigrationConventions && php artisan test
   ```
