# 0007 Sessies, ingelogd blijven en 2FA

- Status: aangenomen (11-12-2026)

## Besluit
- Inloggen via Laravel Sanctum in SPA-modus (sessiecookie + `XSRF-TOKEN`) en Fortify headless.
- "Ingelogd blijven" (vinkje, standaard uit) alleen voor rollen zonder rechten op bijzondere gegevens; rollen met
  `gegevens.*`-rechten blijven hooguit één dag ingelogd. Het token roteert bij elke login en vervalt bij uitloggen en
  bij een wachtwoordwijziging; "overal uitloggen" is beschikbaar.
- 2FA (TOTP en herstelcodes) wordt niet in de eerste fasen gebouwd, maar wél vóór de livegang van de nieuwe stack,
  optioneel of verplicht per rol. De opbouw houdt daar vanaf het begin rekening mee (aparte migratie, guard-regel).
