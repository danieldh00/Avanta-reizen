---
titel: Dubbele hulpfuncties en dode code opgeruimd
---

## Changelog
Uit de technische audit van 29-11-2026 (T14, T15, T16, T19; T08 en T13 vastgelegd in de documentatie). Geen
gedragswijziging voor gebruikers.

- Nieuwe map `app/src/shared/`: `text.js` (tekstinvoer, e-mailadres, id), `dates.js` (tijdzone, vandaag, opmaak van
  tijdstippen, `TODAY_SQL`) en `cli-env.js` (database-URL en hoofdsleutel voor de opdrachtregelhulpmiddelen). De
  kopieën in de modules zijn vervangen; `crm/input.js` is vervallen.
- `hashToken` staat in `security/tokens.js` (CRM en reizigersaccount), `isDuplicateSlug` en `slugBase` in
  `trips/slugs.js` (ook voor het FAQ-anker en de bestandsnaam van de deelnemerslijst); de sitemap gebruikt de
  XML-escape van de Excel-export en laat daardoor ook tekens weg die XML niet toestaat.
- Verwijderd: `formatLongDate`, de ongebruikte opmaak `.hero`, `.uppercase-text`, `.container--narrow` en
  `.crm-rights`, en 144 exports die geen ander bestand of test gebruikte.
- `docs/ARCHITECTUUR.md` beschrijft de bewuste kopieën in de database (aanmelding als momentopname, afbeeldingen van
  een reis).
