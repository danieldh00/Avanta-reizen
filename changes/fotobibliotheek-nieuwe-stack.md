---
titel: Fotobibliotheek in de nieuwe stack (fase 2.A2)
---

## Changelog
- Nieuw domein `backend/app/Domains/Media`: tabel `media` (migratie 0007), foto's alleen op schijf (disk `media`,
  besluit 11-12-2026), nooit in de database.
- API (recht `media`, eigen limieten): `GET /api/media` (nieuwste eerst, zoeken op titel en beschrijving, 48 per
  pagina), `POST /api/media` (upload, 202), `GET`/`PATCH`/`DELETE /api/media/{id}`.
- Een upload wordt op inhoud gecontroleerd (JPEG, PNG of WebP, maximaal 15 MB) en in een queue-job omgezet naar
  WebP-varianten van 400, 800, 1600 en 2400 px breed (nooit vergroot), rechtgezet volgens EXIF en zonder EXIF/GPS.
  Het origineel blijft niet bewaard. Upload, wijzigen en verwijderen staan in het auditlog.
- Een foto waarvan de upload ontbreekt (bijvoorbeeld na een herstel: de uploadmap zit niet in de back-up) eindigt als
  "mislukt" zonder nieuwe pogingen.
- Scherm Website > Fotobibliotheek in de nieuwe SPA (`/app/fotobibliotheek`): foto's als raster met zoeken en
  bladeren, uploaden van een of meer foto's, een nieuwe foto opent meteen in het zijpaneel voor titel en beschrijving,
  teksten wijzigen en verwijderen na bevestiging. Foto's in verwerking worden vanzelf bijgewerkt.
- Nieuwe componenten `PhotoGrid` (raster van foto's, ook voor de fotokiezer later) en `FileInput` (bestand kiezen).
