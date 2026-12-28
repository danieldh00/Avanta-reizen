---
titel: Aanmeldingen en betalingen hersteld
---

## Nieuws
- Een aanmelding op een reis zonder prijs of aanbetaling is weer te openen.
- De bevestigingsmail noemt nu hetzelfde bedrag voor de aanbetaling als de betaalpagina, met boekingskosten en SGR.
- Een bedrag als -12.50 wordt goed gelezen, en een onduidelijk bedrag wordt geweigerd in plaats van gegokt.
- Aanmeldingen en Betalingen hebben een filter op reis.
- Betalingen heeft een weergave *Geannuleerd met betaling*; wordt er na een annulering nog betaald, dan krijgt kantoor bericht.
- Het overzicht toont tegels voor te late betalingen en geannuleerde aanmeldingen met een betaling.

## Changelog
- `price_cents` en `deposit_cents` van een aanmelding mogen leeg zijn; nieuw veld `deposit_required_cents`.
- Eén regel voor de eerste betaling (`BookingCharge::depositRequired`), gebruikt door mail, aanmelding en betalingen. Zonder
  reissom of aanbetaling bij de reis vraagt het CRM nooit alleen om de kosten. Ook de bevestigingsmail van de oude app is gelijkgetrokken.
- Onbeantwoorde ja/nee-vragen bij handmatig aanmelden geven een veldfout in plaats van "nee".
- Een al betaalde aanmelding schuift bij het bevestigen meteen door naar aanbetaald of betaald.
- Een automatische herinnering gaat niet uit zolang betaalstand en status elkaar tegenspreken; de dagelijkse taak telt ze.
- Een dubbele verzending op een net vol geraakte reis geeft de bestaande aanmelding terug in plaats van "vol".
- Betaalpagina: de term *totaalbedrag* waar alles ineens wordt betaald, geen reis of bedrag bij een geannuleerde aanmelding,
  en geen dankwoord bij een betaling die niet is afgerond.
- Betalingen: geannuleerde aanmeldingen tellen niet mee in het openstaande bedrag; geanonimiseerde staan alleen nog
  in *Alle aanmeldingen*, zonder naam.
- Nieuw: `GET /api/aanmeldingen/vertrekken` en `GET /api/betalingen/vertrekken` voor het filter op reis.
- Betalingen: is de reissom onbekend, dan zeggen het paneel en de betaalpagina dat, en een nieuwe actie wist de foutmelding
  van de vorige.
