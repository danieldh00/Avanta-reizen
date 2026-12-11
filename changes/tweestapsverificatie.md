---
titel: Tweestapsverificatie in de nieuwe stack (fase 3.6)
---

## Nieuws
- Tweestapsverificatie in het nieuwe CRM: onder Mijn account zet je het aan met een authenticator-app (QR-code en
  eerste code) en krijg je herstelcodes. Daarna vraagt het inloggen na het wachtwoord om een code of een herstelcode.
- Beheer > Instellingen > Toegang en beveiliging: kies of tweestapsverificatie verplicht is voor niemand (standaard),
  voor gebruikers met rechten op bijzondere gegevens, of voor iedereen. Wie het dan nog niet heeft, kan alleen Mijn
  account gebruiken tot het aan staat.
- Een beheerder kan bij Gebruikers de tweestapsverificatie van iemand anders uitzetten (telefoon kwijt en geen
  herstelcodes meer); de gebruiker krijgt daarover een mail.

## Changelog
- Backend: Fortify-functie `twoFactorAuthentication` (bevestigen met een eerste code, wachtwoord opnieuw bevestigen
  binnen 15 minuten) onder `/api/auth`; migratie 0010 (`two_factor_secret`, `two_factor_recovery_codes`,
  `two_factor_confirmed_at` op `users`); geheim en herstelcodes versleuteld met de app-sleutel. Limiet op de
  inlogcode per gebruiker: 5 per minuut, 20 per uur en 50 per dag (opnieuw inloggen zet de teller niet terug).
- Instelling `two_factor_required_for` (groep `toegang`); middleware `RequireTwoFactor` in de groep `api` weigert
  alles behalve `/api/user`, `/api/auth/*` en `/api/account*` met 403 `two_factor_required` zolang het verplicht is
  en nog niet aan staat. `/api/user` geeft `two_factor_enabled` en `two_factor_required`.
- `POST /api/gebruikers/{id}/tweestapsverificatie-uitzetten` (recht `gebruikers`, niet voor het eigen account).
- Auditlog: aanzetten, uitzetten, uitzetten door een beheerder, nieuwe herstelcodes, gebruikte herstelcode en
  mislukte code; mail bij aan- en uitzetten.
- Frontend: tweede stap in het inlogscherm (code of herstelcode), blok Tweestapsverificatie in Mijn account, knop in
  het zijpaneel van Gebruikers; de router stuurt naar Mijn account als het verplicht is. `TextInput` kreeg
  `inputmode`. E2E opent de QR-stap in de bestaande inlogtest.
