---
titel: Overzicht met kengetallen en zoeken in het nieuwe CRM
---

## Nieuws
- Het overzicht toont wat vandaag aandacht vraagt, de komende vertrekken met bezetting en de laatste wijzigingen aan aanmeldingen. Een reisleider ziet zijn eigen vertrekken met het venster voor bijzondere gegevens.
- Zoeken in de kopbalk: één zoekterm over aanmeldingen, deelnemers, reizen, reisleiders, pagina's, blog, vragen en gebruikers, per onderdeel alleen wat de rol mag zien.

## Changelog
Nieuwe stack: `/api/overzicht` met register `DashboardTiles` en `/api/zoeken` met register `SearchSources` (andere domeinen voegen eigen tegels en bronnen toe), scherm Overzicht, zoekveld en resultatenpagina. Leesmethoden in `BookingDirectory`, `PersonDirectory` en `TripDirectory`.
