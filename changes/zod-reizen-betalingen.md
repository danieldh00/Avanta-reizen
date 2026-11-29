---
titel: Invoercontrole met Zod voor reizen, reisleiders, betalingen en de infobrief
---

## Nieuws
- Een te lange titel, tekst of toelichting bij een reis, reistype, reisleider of betaling geeft nu een melding bij het
  veld, in plaats van dat de invoer stil werd ingekort.

## Changelog
- Reizen (`TRIP_SCHEMA`), reistypes en landen (`CATEGORY_SCHEMA`), reisleiders (profiel en *Nieuwe reisleider*,
  `validateNewGuide`), betalingen en bedragen (`validatePayment`, `validateCharge`) en het concept van een infobrief
  (`parseInput`) gebruiken nu een Zod-schema uit hun velddefinitie (`shared/form-schema.js`); de losse controles per
  veld zijn weg. Regels over meer velden (afgeleide slug, negatief bedrag alleen als correctie) met `superRefine`.
- `firstMessage` in `shared/form-schema.js` voor schermen die één melding boven het formulier tonen (betalingen): de
  eerste in de volgorde van de velden, zoals voorheen.
- Dubbele hulpfuncties weg: `isDate` in `trips/trips.js` gebruikt `isValidDate`, id-lijsten via `idList`, id's via
  `validId`, notities bij aanmeldingen en berichten via `cleanFieldInput`.
