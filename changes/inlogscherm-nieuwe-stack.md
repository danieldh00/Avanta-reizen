---
titel: Inlogscherm in de nieuwe stack
---

## Changelog
- Nieuwe stack, `frontend/`: inlogscherm op `/inloggen` met e-mailadres, wachtwoord en "Ingelogd blijven", gebouwd
  uit de componentenbibliotheek. Na het inloggen gaat de gebruiker terug naar de pagina die eerst gevraagd werd (alleen
  een pad op deze site). Uitloggen vanaf de startpagina.
- Nieuwe stack, `backend/`: CORS uit (alleen dezelfde origin), limiet van 30 per minuut per IP op `/sanctum/csrf-cookie`; Nederlandse meldingen bij inloggen en invoercontrole (`lang/nl`); te veel pogingen geeft
  in de SPA een Nederlandse melding.
- E2E-test van inloggen en uitloggen op 1440 en 375 px met axe; CI maakt per run een testgebruiker aan.
