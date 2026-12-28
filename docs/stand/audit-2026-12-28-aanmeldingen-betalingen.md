# Audit 28-12-2026: aanmeldingen en betalingen

- **Wat**: de punten H3, H4, H5, M1 t/m M4 en L1 t/m L7 van de audit, plus het filter op reis uit M51.
- **Thread**: herstel aanmeldingen, betalingen en reizen
- **Migraties**: geen

## Gebouwd
- Eén regel voor de eerste betaling: `BookingCharge::depositRequired` (aanbetaling plus boekingskosten en SGR, hoogstens
  het totaal; 0 zonder reissom of aanbetaling bij de reis). Mail, aanmelding, betaalpagina en overzicht gebruiken hem.
- `BookingConfirmed` met luisteraar `AdvanceConfirmedBooking`: wie al betaald had, schuift bij bevestigen door.
- Betaald na annuleren: regel in de historie, mail naar het meldadres en de weergave *Geannuleerd met betaling*. Die is
  leeg zodra de reissom is weggehaald en de betalingen gelijk zijn aan wat overblijft.
- Filter op reis (`useTripFilter`, `?reis=<id>`) in Aanmeldingen en Betalingen, voor een reisleider alleen eigen reizen.

## Bewust zo
- Is de reissom nog niet bekend, dan vraagt het CRM niets en verspringt de status niet, tot kantoor de reissom
  als *Overig* toevoegt bij Bedragen. De betaalpagina zegt dan dat het bedrag nog volgt. Een losse korting zegt
  niets over de reissom. Na annuleren haalt kantoor zo'n regel *Overig* weg, anders blijft de aanmelding in de weergave.
- Op een volle reis telt alleen een aanmelding van het laatste uur als dubbel: anders verraadt het antwoord wie meegaat.
- Terugbetalen blijft handwerk: kantoor registreert een correctie.
