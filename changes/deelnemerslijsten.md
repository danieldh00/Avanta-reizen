---
titel: Deelnemerslijsten per vertrek in het nieuwe CRM
---

## Nieuws
- Deelnemerslijsten per vertrek als Excel-bestand, met bijzondere gegevens per categorie. Een reisleider ziet alleen de eigen vertrekken en kan identiteit en gezondheid alleen kiezen in het venster rond het vertrek (instelbaar bij Instellingen > Reisleider).

## Changelog
Nieuwe stack: `/api/deelnemerslijsten` en `/api/deelnemerslijsten/{reis}.xlsx` (recht `export.deelnemers`), scherm Deelnemerslijsten, instellingengroep Reisleider (`guide_window_days_before`/`after`), `BookingDirectory` en `PersonExportReader` als leesingang voor andere domeinen. Exports in het auditlog per categorie, 30 per 10 minuten per gebruiker, maximaal 1000 regels.
