---
titel: Reistypes en landen in de nieuwe stack (fase 2.A3, backend)
---

## Changelog
- Nieuw domein `backend/app/Domains/Trips`: tabel `trip_categories` (migratie 0008) met alle 250 landen van de wereld
  (ISO 3166-1) als beginstand, en koppeltabel `media_countries` voor de landen op een foto.
- API (recht `reizen`): `GET /api/reistypes-en-landen` (filter op soort, zoeken op naam, slug en ISO-code), aanmaken,
  wijzigen, verwijderen, foto kiezen uit de fotobibliotheek en samenvoegen van dubbelingen (zelfde soort; foto's gaan
  mee). Elke wijziging staat in het auditlog.
- Een land met foto's houdt zijn soort; een categorie met foto's kan niet weg (eerst samenvoegen).
- Fotobibliotheek: `PATCH /api/media/{id}` neemt `country_ids` aan (alleen landen) en het detail geeft `countries`.
