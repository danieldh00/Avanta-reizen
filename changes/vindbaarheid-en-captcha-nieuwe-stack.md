---
titel: Vindbaarheid en captcha in de nieuwe stack
---

## Nieuws
- Beheer > Instellingen in het nieuwe CRM heeft nu de groep Vindbaarheid (zoekmachines, titels, robots en sitemap,
  statistieken) en onder Toegang en beveiliging de captcha op formulieren, met een controle van de geheime sleutel.

## Changelog
- Nieuwe stack (pakket 3.7, deel 1): instellingengroep Vindbaarheid (`Domains/Seo`) met dezelfde velden en
  standaardwaarden als de huidige app; zoekmachines toelaten vraagt het eigen wachtwoord (`confirmOn` op een
  instelling, `password` met `current_password`).
- Captcha (`Domains/Captcha`): sectie in Toegang en beveiliging, `CaptchaVerifier` voor openbare formulieren
  (uitkomsten ok, geen token, mislukt, ander formulier, score te laag, Google onbereikbaar, sleutel fout; laatste 20
  zonder tokens of adressen), `GET /api/beheer/captcha` en `POST /api/beheer/captcha/controleren` (recht `systeem`,
  limiet 10 per 10 minuten). Contract `contracts/captcha.status.json`.
- SPA: wachtwoordvraag in het instellingenscherm, statuspaneel onder de captchasectie, `DataList` met `readonly` voor
  overzichten zonder details.
