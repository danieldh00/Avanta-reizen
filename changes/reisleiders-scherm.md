---
titel: Scherm Reisleiders in de nieuwe stack
---

## Nieuws
- Nieuw scherm Reisleiders onder Reizen: zoeken, nieuwe reisleider, profiel, online/offline, volgorde, portret,
  tweede foto en een galerij uit de fotobibliotheek.

## Changelog
- Scherm `/app/reisleiders` (recht `reizen`, menu Reizen): `frontend/src/views/guides/` met lijst, zijpaneel en
  foto's; API-client `src/api/guides.ts`; e2e `e2e/guides.spec.ts` als kantoorgebruiker.
- Componentenbibliotheek: `PhotoPicker` (dialoog, één of meer foto's kiezen), `PhotoField` (één foto als veld),
  `PhotoListField` (foto's in volgorde, eerder/later/weghalen, toevoegen); `PhotoGrid` kan meerdere foto's markeren
  (`selectedIds`). Composable `photoLibrary.ts` (`loadLibraryTiles`, `photoTile`). De foto van een reistype of land
  gebruikt nu ook `PhotoField`.
- `backend/CLAUDE.md`: kaartregels `Guides` en `MediaCatalog`.
