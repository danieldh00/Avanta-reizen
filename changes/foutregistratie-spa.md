---
titel: Fouten in het nieuwe CRM komen in het logboek
---

## Nieuws
- Gaat er in het nieuwe CRM iets mis dat het scherm zelf niet opvangt, dan zie je een foutmelding ("Er ging iets mis")
  in plaats van een scherm dat niets doet; de fout komt ook in het logboek van de server.

## Changelog
- Frontend: `src/error-reporting.ts` (in `main.ts`) vangt fouten uit Vue, `window` en onafgehandelde promises op,
  toont één foutmelding tegelijk en stuurt hoogstens 5 rapporten per pagina naar de API (soort, melding, routenaam;
  nooit het pad met id's of formuliergegevens). API-fouten blijven bij het scherm; `ApiContractError` wordt wel gemeld.
- Backend: `POST /api/client-errors` (ingelogd, limiet 10 per minuut en 200 per dag per gebruiker) schrijft een
  waarschuwing `client-error` in het log met gebruikers-id; e-mailadressen en reeksen van 4 of meer cijfers worden
  gemaskeerd (structuurcheck M0-07).
