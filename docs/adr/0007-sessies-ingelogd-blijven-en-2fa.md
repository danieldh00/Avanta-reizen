# 0007 Sessies, ingelogd blijven en 2FA

- Status: aangenomen (11-12-2026)

## Besluit
- Inloggen via Laravel Sanctum in SPA-modus (sessiecookie + `XSRF-TOKEN`) en Fortify headless.
- "Ingelogd blijven" (vinkje, standaard uit) alleen voor rollen zonder rechten op bijzondere gegevens; rollen met
  `gegevens.*`-rechten blijven hooguit één dag ingelogd. Het token roteert bij elke login en vervalt bij uitloggen en
  bij een wachtwoordwijziging; "overal uitloggen" is beschikbaar.
- 2FA (TOTP en herstelcodes) wordt niet in de eerste fasen gebouwd, maar wél vóór de livegang van de nieuwe stack,
  optioneel of verplicht per rol. De opbouw houdt daar vanaf het begin rekening mee (aparte migratie, guard-regel).

## Uitvoering (3.6)
- Gebouwd met Fortify (TOTP, herstelcodes, bevestigen met een eerste code); geheim en herstelcodes versleuteld met
  de app-sleutel. Verplicht per instelling `two_factor_required_for`: niemand (standaard tot de livegang), rollen
  met `gegevens.*`-rechten, of iedereen; de server dwingt het af met middleware `RequireTwoFactor`.
