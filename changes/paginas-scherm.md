---
titel: Scherm Pagina's met blokkeneditor in de nieuwe stack
---

## Nieuws
- Nieuw scherm Pagina's (Website > Pagina's, recht `content`): pagina's maken onder een andere pagina, de inhoud
  opbouwen uit blokken, als concept opslaan, publiceren, een oude versie terugzetten, het adres wijzigen (met
  doorverwijzingen) en online of offline zetten.

## Changelog
- Component `BlockEditor` (met `BlockFieldInput`) in de componentenbibliotheek: tekent de velden van elk bloktype uit
  `GET /api/blokken`, zodat een nieuw bloktype alleen in de backend komt; ook voor het blogscherm.
- `GET /api/blokken` geeft ook de keuzes van de lijstvelden (reistypes, landen, FAQ-categorieën).
- API-contracten `blocks.catalog` en `pages.index`.
- Pictogram `chevronUp`; `TextInput` en `TextArea` accepteren een lege `maxlength`.
- Fix: een inleiding met Windows-regeleinden (`\r\n`) werd geweigerd als onzichtbaar teken.
