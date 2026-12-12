---
titel: Reizen in de nieuwe stack (backend)
---

## Changelog
- Migratie `0012_create_trips_tables`: `trips` (één rij = één vertrek; bedragen in centen, nooit negatief; datums
  zonder tijd; hooguit één reisleider, RESTRICT; kop- en kaartfoto uit de fotobibliotheek; plaatsen 0–10000 of leeg;
  `legacy_post` voor de import), `trip_category_links` (RESTRICT op de categorie) en `trip_gallery`.
- API `/api/reizen` (recht `reizen`): lijst per status (komend, voorbij, concept, alle) met aantallen en zoeken op titel
  en reiscode, nieuw (offline, plaatsen uit Instellingen > Reizen), wijzigen met categorieën en reisleider (online
  alleen met reisleider), kop-/kaartfoto, galerij, kopiëren naar een nieuw vertrek en verwijderen; alles in de
  auditlog.
- Instellingengroep Reizen met `trip_default_capacity` (standaard 15).
- Reistypes en landen: verwijderen weigert een categorie met reizen; samenvoegen verplaatst ook de reizen.
  Reisleiders: verwijderen weigert een reisleider met reizen.
- Overzichtsservices `Trips\TripDirectory` (voor aanmeldingen) en `Guides\GuideDirectory`.
