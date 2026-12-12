# Overstap: formulieren naar de API

- **Wat**: met `PUBLIC_API_URL` (de publieke site op de API) gaan `/contact/` en `/aanmelden/` naar de API in plaats van
  naar de eigen database. De site controleert de velden nog zelf (zelfde meldingen, ingevulde waarden blijven staan),
  `site/api/api-forms.js` zet ze om en stuurt ze met het site-token en het adres van de bezoeker; de API controleert
  alles opnieuw, de captcha, bewaart en mailt. Dit vervangt het besluit uit 2.A8b ("formulieren blijven op de eigen
  database") op Daniëls woord van 12-12: de testomgeving gaat in één keer volledig over.
- **API**: het reis-id staat nu in `/api/public/reizen/<slug>` (de formulieren sturen `trip_id`), de captcha-sitesleutel in
  `/api/public/site` (`captcha_site_key`).
- **Reizigersaccount**: met de API-bron vult de aanmelding niets vooraf in en koppelt niet aan een account; `/account`
  hoort dan bij de nieuwe stack (SPA).
- **Thread**: kernthread (12-12-2026)
- **Migraties**: geen
