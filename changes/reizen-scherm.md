---
titel: Scherm Reizen in de nieuwe stack
---

## Nieuws
- Nieuw scherm Reizen onder Reizen: vertrekken per status (komend, voorbij, offline, alle) met zoeken op titel en
  reiscode, een nieuwe reis, alle gegevens van een vertrek (reistypes en landen, reisleider, prijs, plaatsen),
  kopfoto, foto in overzichten, galerij, en een reis kopiëren naar een nieuwe vertrekdatum.

## Changelog
- Scherm `/app/reizen` (recht `reizen`, menu Reizen): `frontend/src/views/trips/` (`TripsView`, `TripPanel`,
  `TripFields`, `TripPhotos`, `tripForm.ts`); API-client `src/api/trips.ts`. Opslaan stuurt alleen gewijzigde velden,
  vergeleken met wat het formulier geladen heeft. Reistypes kiezen met `MultiSelect`, foto's met `PhotoField` en
  `PhotoListField`.
- e2e: `e2e/guides.spec.ts` doet na Reisleiders ook Reizen op dezelfde login (loginlimiet).
