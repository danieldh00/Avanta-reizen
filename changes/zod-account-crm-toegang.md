---
titel: Invoercontrole met Zod voor account, inloggen en gebruikers
---

## Nieuws
- Een te lange naam of een ongeldig e-mailadres bij een gebruiker in het CRM geeft nu een melding bij het veld, in
  plaats van dat de invoer stil werd ingekort.

## Changelog
- `shared/form-schema.js` uitgebreid voor alle formulieren: veldsoorten `integer` (met `min`/`max`), `richtext` en
  `password` (invoer ongewijzigd), een eigen vormcontrole `check`, eigen meldingen per veld (`messages.required`,
  `messages.max`, `messages.invalid`), `checkedValue` voor een vinkje, `parseFormAsync` voor een schema met een
  controle die moet wachten, en `idList` voor herhaalde id-velden. Alleen eigen velden van de invoer tellen.
- `security/password-check.js`: `newPasswordRule` en `NEW_PASSWORD_FIELDS`, één regel voor elk formulier met een nieuw
  wachtwoord (eerst de wachtwoordcontrole, dan de herhaling).
- Reizigersaccount (registreren, inloggen, bevestigen, wachtwoord vergeten, herstellen en wijzigen), CRM-inloggen, de
  installatie, eigen wachtwoord wijzigen en het gebruikersbeheer gebruiken nu een Zod-schema; de losse controles per
  veld (en `passwordField`) zijn weg.
