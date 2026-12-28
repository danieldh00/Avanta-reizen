---
titel: CRM blijft werken na een update en bij een verlopen sessie, plus voorbeeld van een concept
---

## Nieuws
- Pagina's en Blog: met *Voorbeeld* zie je een concept op de site voordat je publiceert, en *Bekijk op de site* opent de gepubliceerde versie.
- Was je te lang weg, dan vraagt het CRM in hetzelfde scherm om opnieuw in te loggen. Wat je had getypt blijft staan.
- Na een update van het CRM geen leeg scherm meer, en bij een storing een melding met *Opnieuw proberen*.
- Een adres dat niet bestaat zegt dat nu, en foutmeldingen zijn in het Nederlands met de juiste wachttijd.
- Instellingen: getypte waarden gaan niet meer ongevraagd weg als je een andere sectie opent, en de aantallen bij Bewaartermijnen zijn altijd vers voordat je opschoont.
- Een half ingevulde datum wordt niet meer stil als leeg opgeslagen, en Enter in het zoekveld van landen of tags kiest in plaats van op te slaan.
- De versie van een pagina of bericht van vóór de eerste publicatie blijft altijd in de lijst met versies staan.

## Changelog
Audit 28-12-2026, tweede deel van de CRM-schermen (H10, M13 t/m M17, M44, L16, L17, L20, L22 t/m L26, L28 t/m L33):

- **Service worker** (`frontend/public/sw.js`, versie 2): eerst het netwerk, de bewaarde schil alleen zonder verbinding,
  bij een 5xx of na 4 seconden wachten. Een schil wordt pas bewaard als al zijn bestanden er zijn, en met de
  beveiligingskoppen van de server.
- **Verlopen sessie**: een 401 opent een inlogvenster over het scherm (`SessionDialog`, `relogin.ts`); daarna gaat het
  verzoek opnieuw. Uitloggen vraagt eerst bij niet-opgeslagen werk en werkt ook met een verlopen sessie.
- **Fouten**: een scherm voor een mislukte navigatie en voor een onbekend adres, een ontbrekend CSS-bestand van een oude
  release laadt de pagina opnieuw, meldingen (toasts) ook buiten het CRM, Nederlandse teksten per status.
- **Voorbeeld**: `POST /api/paginas/{id}/voorbeeld` en `/api/blog/{id}/voorbeeld` (recht `content`) geven een adres
  `/voorbeeld/<token>/` dat een half uur werkt; de site haalt het concept op via `GET /api/public/voorbeeld/{token}` en
  toont het met `noindex`, `no-store` en zonder statistieken.
- **Instellingen en lijsten**: vraag bij niet-opgeslagen waarden, een nieuwe waarde van een geheim gaat voor *wissen*,
  verse status van captcha en bewaartermijnen, terug naar de laatste bestaande pagina na verwijderen, een zoekantwoord
  dat te laat komt telt niet mee, geen link naar deelnemers voor wie alleen eigen reizen ziet.
