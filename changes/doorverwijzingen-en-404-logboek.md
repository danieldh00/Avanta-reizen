---
titel: Doorverwijzingen en 404-logboek in het nieuwe CRM
---

## Nieuws
- Onder Website staat nu Doorverwijzingen: het kantoor beheert de doorverwijzingen van de site en ziet welke adressen
  bezoekers niet vonden, zodat een oud adres met één klik een doorverwijzing krijgt.

## Changelog
- API: `/api/doorverwijzingen` (lijst, aanmaken, wijzigen, verwijderen; oud adres uniek, nieuw adres een pad of
  https-adres, geen lus) en `/api/niet-gevonden` (logboek, negeren), voor het recht `content`; alles met auditlog.
- `POST /api/public/niet-gevonden` voor de website zelf (alleen met het site-token): telt een adres dat niet gevonden is,
  zonder querystring en met alleen de host van de verwijzende site; hoogstens 5000 adressen.
- Migratie 0050 (`not_found_log`).
