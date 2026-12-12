---
titel: Reisleiders in de nieuwe stack (backend)
---

## Changelog
- Migratie `0011_create_guides_table`: tabel `guides` (uuid, adres/slug, voornaam, achternaam, woonplaats, sinds,
  citaat, inleiding, portret en tweede foto uit de fotobibliotheek, titel en ondertitel van de galerij, online,
  volgorde, `legacy_post` voor de import) en `guide_media` (galerij in vaste volgorde).
- API `/api/reisleiders` (recht `reizen`, limiet `guides`): lijst met zoeken, nieuw (adres uit de voornaam, start
  offline, komt achteraan), wijzigen, portret/tweede foto (`PUT …/foto/{portret|kopfoto}`), galerij
  (`PUT …/galerij`, hooguit 40 foto's, in volgorde) en verwijderen. Elke wijziging in de auditlog.
- Nieuwe overzichtsservice `Media\MediaCatalog` (foto's vergrendelen en controleren, kleine tegels voor een scherm)
  voor andere domeinen.
