# 0001 Laravel als JSON-API en Vue als losse SPA

- Status: aangenomen (11-12-2026)

## Context
Het CRM, Beheer en het reizigersaccount zijn gebouwd als server-gerenderde Node/Express-app. Er komt een vaste
doelopbouw: een backend die alleen JSON levert en een losse frontend in een getypte taal.

## Besluit
- Backend: Laravel 13 op PHP 8.5, uitsluitend een JSON-API. Geen Blade, geen webroutes. Alles onder `/api`, plus
  `/sanctum/csrf-cookie` en `/up`.
- Frontend: Vue 3 + TypeScript (strict) + Vite als losse SPA, vue-router, geen Inertia en geen SSR; composables
  in plaats van een globale state-bibliotheek.
- Database: PostgreSQL overal, ook lokaal en in de tests.

## Gevolgen
- De vorige Vue-ombouw stopte op 25-11-2026 omdat die trager voelde. Snelheid wordt per fase gemeten en in
  `docs/STAND.md` gerapporteerd (geen harde eis).
- `vue-tsc` werkt nog niet met TypeScript 7; de frontend gebruikt daarom TypeScript 5.9 tot `vue-tsc` dat ondersteunt.
- De container gebruikt PHP 8.5; `composer.json` staat PHP vanaf 8.3 toe zodat ontwikkelomgevingen met een oudere
  PHP de tests kunnen draaien. CI test op 8.5.
