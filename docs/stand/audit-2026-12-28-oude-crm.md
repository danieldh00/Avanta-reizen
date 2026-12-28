# Audit 28-12: oude CRM na de overstap (M43)

- **Wat**: met `PUBLIC_API_URL` blijft van het CRM in `app/` alleen inloggen en Beheer open, voor wie in het nieuwe
  CRM een actieve beheerder is (`app/src/crm/new-stack-access.js`, `POST /api/public/beheerder-actief`).
- **Thread**: deelnemers, AVG en inloggen
- **Migraties**: geen
- **Gekozen**: is er een storing (geen antwoord of 5xx) en is er geen eerder antwoord, dan mag een beheerder erin (met
  een logregel): bij een storing zijn updates en back-ups juist nodig. Weigert de API (4xx, zoals een verkeerd site-
  token), dan blijft Beheer dicht.
- **Let op**: het oude deel houdt een eigen wachtwoord en eigen tweestapsverificatie. Wijzigt een beheerder zijn
  inlogadres in het nieuwe CRM, dan herkent het oude deel hem niet meer onder het oude adres.
