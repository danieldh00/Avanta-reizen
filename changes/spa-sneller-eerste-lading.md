---
titel: Nieuw CRM laadt sneller bij openen of verversen
---

## Nieuws
- Het nieuwe CRM opent sneller wanneer je een scherm opent via een adres, een bladwijzer of F5. Het verschil is het grootst op een telefoon.

## Changelog
- SPA: de sessiecontrole `GET /api/user` start al voordat de hoofdbundel er is. `index.html` laadt daarvoor een klein tweede
  instappunt (`src/prefetch.ts`, `src/api/session-prefetch.ts`, alleen op `/app`-paden). `ensureSession` gebruikt
  dat antwoord één keer via de nieuwe optie `sentRequest` van `api.request`.
- Router: `preloadRouteComponents` start de code van het scherm vóór de inlogcontrole, zodat die tegelijk met
  `/api/user` laadt. Zonder dit begon die code pas na het antwoord.
- Build: `index.html` kondigt de CRM-schil met zijn chunks aan als `modulepreload` en zijn CSS als `preload`. De drie
  gewichten van Open Sans worden ook vooraf geladen (`preload`).
- `tools/stack-guards.js`: `fetch(` is behalve in `src/api/http.ts` ook toegestaan in `src/api/session-prefetch.ts`.
