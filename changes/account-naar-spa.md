---
titel: Reizigersaccount op de testomgeving in de nieuwe applicatie
---

## Nieuws
- Het account voor reizigers (inloggen, registreren, Mijn reizen) wordt op de testomgeving door de nieuwe applicatie getoond.

## Changelog
De schermen van het reizigersaccount (`/account`, `/account/inloggen`, `registreren`, `bevestigen`, `wachtwoord-vergeten`, `wachtwoord-herstellen`, `reizen` en `gegevens`, ook met een slash aan het eind) gaan naar de SPA in `spa-paths.conf`, met controles in de smoke-test; de overige paden onder `/account/` blijven bij de bestaande app.
