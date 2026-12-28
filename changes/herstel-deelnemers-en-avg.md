---
titel: Bewaartermijnen, samenvoegen en toestemmingen van deelnemers
---

## Nieuws
- De bewaartermijnen voor deelnemers, aanmeldingen en reizigersaccounts werken nu echt: elke nacht wist de app wat over de termijn is. Onder Instellingen > Bewaartermijnen zie je vooraf hoeveel dat is.
- Een deelnemer wissen verwijdert ook het reizigersaccount en de toelichtingen bij betalingen. Een lopende aanmelding wordt geannuleerd, zodat de plaats vrijkomt.
- De inzage-export bevat nu ook de betalingen en het reizigersaccount.
- Verschillen twee deelnemers bij het samenvoegen in paspoort of gezondheid, dan kies je zelf wat blijft. Het scherm waarschuwt als beiden op dezelfde reis staan.
- Een toestemming die een deelnemer later geeft, bijvoorbeeld telefonisch, kun je vastleggen onder Toestemmingen.
- Een ouder krijgt de infobrief alleen nog als de deelnemer bij vertrek jonger is dan 16.
- Deelnemerslijsten van lange reizen blijven staan tot na de terugkomst, en kantoor vindt oudere reizen onder Eerdere reizen.

## Changelog
- H13: bewaarregels `persons_special`, `persons_inactive`, `persons_erased`, `bookings_cancelled`, `bookings_expired` en `traveller_accounts`. `RecordPurger` doet elk record in een eigen transactie en controleert de termijn opnieuw onder het slot; `RetentionPartlyFailed` bewaart het aantal en markeert de ronde als mislukt.
- M18, L34: listeners op `PersonErased` in Payments en Traveller; lopende aanmeldingen worden geannuleerd en bezette plaatsen worden op één plek geteld.
- M19: bladen Betalingen en Reizigersaccount in de inzage-export.
- M20: het ouderblok vervalt bij een nieuwe aanmelding vanaf 16; lijst en infobrief kijken naar de leeftijd op de vertrekdatum.
- M21, M22, L38: de samenvoegroute geeft per blok `differs` en `consent_ended` en de gedeelde reizen; een verschil zonder keuze of zonder recht geeft 422, een document gaat als geheel mee en een ingetrokken toestemming komt nooit terug.
- M23, L35: een blok dat niet te openen is, houdt geen aanmelding meer tegen, geeft in het CRM een duidelijke melding (409) en laat `vault:rotate` de rest afmaken met een lijst en foutcode.
- L36: `POST /api/deelnemers/{id}/toestemmingen` (migratie 0231).
- L37: `/api/deelnemerslijsten` telt vanaf de terugkomst en kent `eerder=1`.
