---
titel: Inloggen en auditlog in de nieuwe backend
---

## Changelog
- Nieuwe stack, `backend/`: gebruikers (uuid, e-mail in kleine letters), inloggen en uitloggen via Fortify headless
  en Sanctum in SPA-modus (`/api/auth/login`, `/api/auth/logout`, `/api/user`), limiet van vijf pogingen per minuut,
  "ingelogd blijven" alleen voor gebruikers zonder `gegevens.*`-rechten (`docs/adr/0007`), sessiecookie
  `avanta_api_session`.
- Append-only auditlog (`audit_log`, trigger weigert UPDATE, DELETE en TRUNCATE) met inloggen, mislukte pogingen,
  blokkades en uitloggen; IP ingekort, nooit het getypte e-mailadres.
- `php artisan user:create` maakt een gebruiker aan (wachtwoord minimaal 12 tekens, controle op datalekken).
- Migraties 0001–0003 (`users`, `sessions`, `audit_log`).
