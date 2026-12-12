---
titel: Kleine punten uit structuurcheck M0 in de nieuwe stack
---

## Nieuws
- Foutmeldingen bij formulieren in het nieuwe CRM zijn nu altijd in het Nederlands, ook bij regels die nog geen
  scherm gebruikt.

## Changelog
- `backend/lang/nl/validation.php` bevat alle validatieregels van Laravel; `tests/Unit/DutchTranslationsTest.php`
  vergelijkt `validation`, `auth` en `passwords` met de Engelse bestanden van het framework (M0-11).
- `MigrationConventionsTest` herkent ook een verwijzing met benoemd argument, zoals `->integer(column: 'trip_id')`
  (M0-10).
- `composer.json`: `php` `^8.5` met `config.platform.php` 8.5.0, gelijk aan CI en het API-image (M0-12).
- Test: `PUT /api/account/wachtwoord` blijft bereikbaar (422, niet 403) als tweestapsverificatie verplicht is en nog
  niet aan staat (toezegging #208).
