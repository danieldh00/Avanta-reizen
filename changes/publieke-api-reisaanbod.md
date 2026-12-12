---
titel: Publieke lees-API voor het reisaanbod
---

## Nieuws
- De nieuwe stack heeft een openbare lees-API voor de website: reizen, reistypes en landen en reisleiders. Daarmee
  kan de publieke site straks zijn gegevens uit de nieuwe stack halen in plaats van uit eigen queries.

## Changelog
- `/api/public/reizen` (filters bestemming, type, vertrek, voor, zoek, beschikbaar, nieuw_eerst, limiet),
  `/api/public/reizen/kenmerken` (vertrekdata en aantal nieuwe reizen), `/api/public/reizen/{adres}`,
  `/api/public/reizen/oud/{wordpress-id}`, `/api/public/reistypes?soort=…`, `/api/public/reistypes/{adres}`,
  `/api/public/reisleiders` en `/api/public/reisleiders/{adres of wordpress-id}`.
- Alleen wat online staat; "vandaag" is de datum in Amsterdam. Lijsten zonder de grote teksten. Foto's als alt-tekst,
  bijschrift, afmetingen en een adres per breedte (`MediaCatalog::publicImages`).
- Zonder sessie, limiet 600 per minuut per bezoeker (met het site-token neemt de API het adres van de bezoeker over; een onbekende slug wordt ook een minuut gecachet), antwoorden een minuut in de cache.
- Volgeboekt volgt voorlopig alleen het vinkje; het tellen van aanmeldingen komt met de aanmeldingen in de nieuwe stack.
