---
titel: Mails en infobrief hersteld
---

## Nieuws
- Mails zijn nu overal Nederlands: geen "Hello!" meer en geen Engelse zin onder de knop.
- Een infobrief gaat niet meer op *Verzonden* als er geen mailserver is ingesteld.
- Een infobrief kan tot 60 dagen na vertrek, bijvoorbeeld voor foto's of een evaluatie.
- Bij het uitnodigen van een gebruiker meldt het scherm of er echt een mail is verstuurd.

## Changelog
- Infobrief: versturen en opnieuw proberen geven een melding zonder mailserver; valt de instelling tijdens een mailing weg,
  dan staan de resterende mails op *Mislukt* en kunnen ze later alsnog weg.
- Tekst van een bezoeker (naam, onderwerp, bericht) wordt in een mail nooit als opmaak gelezen en staat zonder backslashes
  in het onderwerp en in de tekstversie.
- De tekstversie van de infobrief heeft witregels, lijsten en het adres achter elke link.
- Het openbare aanmeldformulier weigert een webadres in een naamveld, zodat niemand via ons eigen reclame kan mailen.
- Auditlog: een regel krijgt de tijd van de applicatie, zodat de import een wijziging in het CRM altijd herkent.
- De standaardteksten van het mailsjabloon staan in `lang/nl.json`; een test rendert elke mail en faalt op Engels.
