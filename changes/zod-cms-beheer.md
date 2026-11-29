---
titel: Invoercontrole met Zod voor het CMS, de blokken en Beheer
---

## Nieuws
- Een te lange titel, inleiding of SEO-tekst bij een pagina, bericht, menu-item, FAQ of lijstkop geeft nu een melding
  bij het veld, in plaats van dat de invoer stil werd ingekort.

## Changelog
- Pagina's (`PAGE_SCHEMA`, ook de titel van een nieuwe pagina), blog (`POST_SCHEMA`), categorieën en tags
  (`TERM_SCHEMA`), menu-items (`MENU_ITEM_SCHEMA`), FAQ-categorieën en -vragen, lijstkoppen en doorverwijzingen
  (`REDIRECT_SCHEMA`, met de notitie en de homepage-regel die eerst in de route stonden) gebruiken een Zod-schema uit
  hun velddefinitie (`shared/form-schema.js`); de losse controles per veld (`readSortOrder`, de titelcontrole in
  `create`) zijn weg.
- Blokken: `validateBlockForm` maakt per bloktype één Zod-schema uit `BLOCK_TYPES` (`formFieldOf` per soort veld,
  `checkBlockRules` als `superRefine` voor de regels over meer velden); `validateField`, `validatePlainField` en
  `repeatRowsFromForm` zijn weg. Gegevens blijven in de volgorde van de velddefinitie.
- Instellingen in Beheer: `validateValue` en `coerce` controleren met een Zod-schema per soort instelling
  (`settingSchema`); meldingen en volgorde zijn gelijk gebleven.
