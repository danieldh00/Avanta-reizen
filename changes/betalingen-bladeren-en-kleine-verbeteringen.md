---
titel: Betalingenoverzicht bladert per 50 en kleine technische verbeteringen
---

## Nieuws
- Het betalingenoverzicht toont 50 aanmeldingen per pagina, met Vorige en Volgende eronder. De totalen bovenaan
  (aantal, openstaand, te laat) tellen nog steeds de hele weergave; de Excel-export bevat alles.

## Changelog
Uit de technische audit van 29-11-2026 (T02, T03, T20, T21, T23).

- `/app/betalingen/`: de tabel toont één pagina (`?pagina=<n>`, 50 per pagina), zodat het scherm klein blijft als het
  bestand groeit; de totalen en de export gaan over de hele weergave.
- `server.js` geeft de diensten uit `services.js` in één keer door aan de CRM-router, en die aan Beheer; een nieuwe
  dienst hoeft niet meer op drie plekken te worden doorgegeven.
- `site/content.js`: gelijke aanroepen van `categories` en `upcomingTrips` die tegelijk lopen delen één query (de
  homepage vroeg de reistypes en de reizen meer dan eens op). Er wordt niets bewaard, dus een wijziging in het CRM staat
  meteen op de site.
- `node-html-parser` van 7 naar 9.
- Pagina's en blog delen één logica, zonder gedragswijziging (schermen, adressen, meldingen en auditacties zijn gelijk):
  - Nieuw `cms/drafts.js`: de opslag die voor pagina's en blogberichten gelijk was (concept wijzigen met controle op
    `draft_version`, versies, concept weggooien, offline/online, de eerste helft van publiceren, foto bij een adres,
    menu-item bij een adres) staat nu op één plek. `pages.js` en `posts.js` houden alleen hun eigen kolommen en regels.
  - Nieuw `cms/draft-routes.js`: de 404, audit, het afhandelen van een uitkomst en de routes bewerkscherm, publiceren,
    concept weggooien, versie terugzetten, offline/online en verwijderen zijn gedeeld; `page-routes.js` en
    `post-routes.js` leveren de teksten en hun eigen schermen.
