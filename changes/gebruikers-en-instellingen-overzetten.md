---
titel: Gebruikers, wachtwoorden en instellingen overzetten naar het nieuwe CRM
---

## Changelog
- Nieuw CRM: `avanta:import-node-accounts` zet gebruikers (met hun wachtwoord en tweestapsverificatie) en de opgeslagen
  instellingen van het oude CRM één op één over, met een droogloop (`--dry-run`) en aantallen; besluit in
  `docs/adr/0011` (vervangt 0010 voor gebruikers en instellingen).
- Nieuw CRM: wachtwoorden van het oude CRM (scrypt) werken bij het inloggen en worden daarbij vervangen door een
  bcrypt-hash (`LegacyScrypt`, `LegacyScryptHasher`).
- Oud CRM: `src/crm/export-accounts.js` schrijft het document voor die overzetting (alleen lezen, naar een pipe).
