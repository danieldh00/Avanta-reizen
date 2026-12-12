---
titel: Contact- en aanmeldformulier gaan naar de API
---

## Changelog
- Publieke site op de API: het contactformulier en het aanmeldformulier sturen hun velden (na de eigen controle) naar
  `POST /api/public/contact` en `/api/public/aanmelden`. De API controleert de captcha, bewaart het bericht of de
  aanmelding en mailt kantoor en de reiziger; de eigen database van de oude stack raakt de site dan niet meer. Een
  afwijzing van de API (veldfouten, volgeboekt, captcha) komt als melding bij de bezoeker, een API die niet bereikbaar is
  als "probeer het later opnieuw". Zonder `PUBLIC_API_URL` verandert er niets.
- De API geeft het id van een reis mee op de detailpagina (`/api/public/reizen/<slug>`; de formulieren sturen het als
  `trip_id`) en de sitesleutel van de captcha bij `/api/public/site` (`captcha_site_key`, leeg als de captcha niet in
  gebruik is), zodat de formulieren de captcha van de nieuwe Beheer gebruiken.

Het versturen van het contact- en aanmeldformulier naar de API heeft een eigen, ruimere wachttijd (20 seconden), zodat een trage controle niet leidt tot een foutmelding bij een aanmelding die toch slaagt.
