---
titel: Deelnemers in de nieuwe stack (API)
---

## Changelog
- Nieuwe stack, fase 2.B1: tabellen `persons` en `consents` (migratie 0009) en de API `/api/deelnemers`: lijst met
  zoeken en filter op mogelijke dubbelen, detail zonder bijzondere gegevens, een blok inzien (POST, recht per blok,
  auditlog), NAW wijzigen, een blok wijzigen (art. 9 alleen met geldige toestemming) en een art. 9-toestemming
  intrekken (wist het blok). Blokken versleuteld met de kluis (`SealedJson`); `match_key` (HMAC) en `PersonRegistry`
  voor ontdubbelen bij openbare formulieren. Artisan-commando `vault:rotate [--dry-run]` voor sleutelrotatie.
