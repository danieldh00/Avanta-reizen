# 0004 Publieke site blijft server-gerenderd en leest de API

- Status: aangenomen (11-12-2026)

## Context
Een pure SPA levert lege HTML aan zoekmachines en deelpreviews en laadt de eerste keer trager. De publieke site moet
dezelfde URL's, 301's, sitemap en formulieren zonder script houden.

## Besluit
- Laravel + Vue voor CRM, Beheer en reizigersaccount.
- De publieke site (`app/src/site`, aanmelden, contact, betalen) blijft voorlopig server-gerenderd op Node, maar haalt
  haar gegevens uit de Laravel-API (`/api/public/...`) en post haar formulieren naar die API. Laravel is daarmee de
  enige backend en eigenaar van de database.
- Na fase 2 volgt een apart besluit over de publieke site, op basis van een meting.
