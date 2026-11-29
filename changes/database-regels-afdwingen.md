---
titel: Database dwingt meer regels zelf af
---

## Changelog
Uit de technische audit van 29-11-2026 (T01, T04, T06, T09, T10); voor gebruikers verandert er niets zichtbaars.

- Migratie 35: een reis heeft in de database hoogstens één reisleider (unieke index op `trip_guides.trip_id`; van een
  oude reis met meer reisleiders blijft de eerste staan). Vaste keuzes en bedragen krijgen een CHECK: geslacht en
  betaalkeuze van een aanmelding, geslacht van een persoon, de statussen in de historie van een aanmelding, de soort
  van een reistype of land, en geen negatieve bedragen bij reizen en aanmeldingen. Staat er onverhoopt een oude rij
  die niet voldoet, dan geldt de regel alleen voor nieuwe en gewijzigde rijen en start de app gewoon.
- Index op de statuswijzigingen (`booking_events`, nieuwste eerst) voor *recente activiteit* op het overzicht; het
  openstaande bedrag per reis telt alleen nog de aanmeldingen van de getoonde reizen op.
- Databasepool: tijdslimiet per query (`DATABASE_STATEMENT_TIMEOUT_MS`, standaard 30 seconden; migraties en de
  opdrachtregel vallen erbuiten) en de verbindingsnaam `avanta-app`.
- Transacties: valt de verbinding weg, dan krijgt de aanroeper de oorspronkelijke fout, sluit de pool die verbinding en
  stopt het proces niet meer op het foutsignaal van de verbinding.
