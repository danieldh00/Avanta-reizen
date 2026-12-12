---
titel: Aanmelden via de API van de nieuwe stack
---

## Changelog
- Nieuwe stack: `POST /api/public/aanmelden` voor het aanmeldformulier van de publieke site (limiet per bezoeker en in
  totaal, honeypot, dezelfde veldregels als handmatig invoeren, captcha als laatste controle) met de melding aan
  kantoor, de bevestiging aan de reiziger en onder 16 aan de ouder of voogd via de wachtrij. Gedeelde veldregels in
  `BookingFormRequest`; bezoekersadres via het gedeelde sitetoken (`VisitorAddress`).
