# Reisaanbod (`app/src/trips/`)

Alleen wat voor deze map geldt; de algemene regels staan in de root-`CLAUDE.md` en gaan bij tegenspraak voor.
Indeling in modules en parallel werken: `docs/ARCHITECTUUR.md`. Wie in deze map een bestand toevoegt of de rol van
een bestand verandert, werkt dit bestand bij in dezelfde PR (niet de tabel in de root).

## Bestanden
- reizen beheren (recht `reizen`): `slugs.js` (`slugify`, `slugBase`, `isDuplicateSlug`, `recordMove`: 301 bij gewijzigde of samengevoegde slug, zonder lus)
- `categories.js` + `category-routes.js` (`/app/reistypes-en-landen/`: icoon, volgorde, homepage, foto uit de bibliotheek, samenvoegen; alle landen van de wereld met `iso_code` uit migratie 33, een nieuw land met de hand krijgt geen code)
- `trips.js` + `trip-routes.js` (`/app/reizen/`: Zod-schema `TRIP_SCHEMA` in `validateTrip`; reis = één vertrek, nieuwe reis vooraf `tripDefaultCapacity` plaatsen (standaard 15), landen/types via `trip_category_links`, reisleiders via `trip_guides`, `managed_in_crm` → import slaat over)
- `guides.js` + `guide-routes.js` (`/app/reisleiders/`: Zod-schema's voor profiel en *Nieuwe reisleider* (`validateGuideFields`, `validateNewGuide`); profiel met volgorde op de site (`sort_order`), foto's, galerij onderaan de pagina (`gallery`, migratie 34; vingerafdruk tegen verschuiven op een oude stand), online; site leest de database via `guideExtra` in `site/content.js`; `adoptFixedGuide` alleen voor de overname; `managed_in_crm` → import slaat over)
- `trip-media.js` (`trip_media`: kop/kaart/galerij; schrijft `hero_image_url`/`card_image_url`/`gallery` als afgeleide kopie; `trip_media` is de bron en alleen dit bestand schrijft die drie kolommen, de site leest de kopie)
- `current-price.js` (`withCurrentPrice`: na de einddatum van een aanbieding geldt de oude prijs weer; gebruiken overal waar de site of een aanmelding een prijs leest, gelijk aan `CurrentPrice` in `backend/`)
- `seats.js` (bezet = aanmeldingen niet geannuleerd; `fullyBookedSql` overal gebruiken voor *volgeboekt*, nooit alleen de kolom `fully_booked`)
- `guide-window.js` (venster van de reisleider uit Beheer > CRM > Reisleider en `ownTripSql`: beperking tot de reizen van het gekoppelde profiel; gebruikt door de deelnemerslijsten en het overzicht van de reisleider)
