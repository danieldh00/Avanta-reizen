---
titel: Landen kiezen bij een foto in de nieuwe fotobibliotheek
---

## Nieuws
- In de nieuwe fotobibliotheek kiest u bij een foto welke landen erop staan. Zo vindt u de foto terug bij een reis of land.

## Changelog
- Nieuw component `MultiSelect` in de componentenbibliotheek: meerdere keuzes uit een lange lijst, gekozen waarden als
  chips met een knop om ze weg te halen, zoekveld met een korte lijst vinkjes en een maximum. Herbruikbaar voor de
  categorieën van een reis.
- Zijpaneel van de fotobibliotheek: veld "Landen op deze foto"; opslaan stuurt `country_ids` alleen mee als de keuze
  veranderde.
- Backend: `GET /api/media/landen` (recht `media`, limiet `media`) geeft id en naam van alle landen via de nieuwe
  overzichtsservice `Trips\CountryDirectory`, zodat een redacteur zonder recht `reizen` toch landen kan kiezen.
