---
titel: Publieke site kan haar inhoud uit de Laravel-API lezen
---

## Changelog
- Nieuw: `app/src/site/api/` (client van `/api/public` met site-token, bezoekersadres, geheugen van 30 s en bewaard antwoord
  bij een storing, `api-content.js` met dezelfde methoden als `content.js`, foto's met versies voor `srcset`, menu's,
  lijstkoppen, instellingen en doorverwijzingen uit de API). Aan met `PUBLIC_API_URL`; zonder blijft alles zoals het was.
- Bij een API-fout toont de site een foutpagina (503, foutcode) zonder gegevens van de API.
- Foto-adressen onder `/api-media/` zijn toegestaan in blokken; `media/formats.js` kent versies uit de API.
- Compose: geheim `site_token` en `SITE_API_URL` (standaard leeg: uit).
