---
titel: Nieuw CRM haalt de gegevens van het scherm al op tijdens het laden
---

## Nieuws
- Bij openen of verversen (F5) van een scherm in het nieuwe CRM komen de gegevens eerder binnen. Op een telefoon is verversen ongeveer een kwart sneller.

## Changelog
- SPA: het kleine tweede instappunt (`src/prefetch.ts`, nu `src/api/first-load-prefetch.ts`) start op `/app`-paden
  zonder querystring naast `GET /api/user` ook de eerste GET-verzoeken van het scherm (lijst `SCREEN_DATA`: gebruikers,
  deelnemers, reisleiders, reistypes en landen, auditlog, fotobibliotheek, instellingen, livegang-controle,
  servertaken). Dat gebeurt terwijl de code nog laadt.
- `api.request` neemt een gestart antwoord over voor een GET op precies dat pad: één keer, en binnen 10 seconden na
  het laden van de pagina. Daarna gaat alles weer over het netwerk. De optie `sentRequest` en de aparte sessie-prefetch
  vervallen.
- Een test vergelijkt per scherm de paden in `SCREEN_DATA` met wat de API-client van dat scherm opvraagt.
