---
titel: Infobrief aan de deelnemers in het nieuwe CRM
---

## Nieuws
- Infobrief opstellen per vertrek, een testmail naar jezelf sturen en de brief in de achtergrond versturen aan deelnemers en (bij minderjarigen) hun ouder of voogd. Mislukte mails kunnen opnieuw, het verzendoverzicht is een Excel-bestand.

## Changelog
Nieuwe stack: `/api/infobrieven` (recht `infobrief`), tabellen `infobrieven` en `infobrief_recipients` (migratie 0110), queue-job `SendInfobriefMail` in het tempo van `infobrief_per_minute`, `infobrief:sweep` elke 5 minuten, scherm Infobrief. Maximaal 1000 aanmeldingen per mailing, adressen worden niet opgeslagen en komen niet in het auditlog of de logs.
