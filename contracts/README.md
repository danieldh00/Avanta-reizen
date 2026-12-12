# API-contracten

Eén voorbeeldantwoord per endpoint, gedeeld door beide stacks (structuurcheck M0-05):

- `backend/`: `ApiContract::assertMatches($response, '<naam>')` (`tests/Support/ApiContract.php`) controleert dat het
  echte antwoord dezelfde vorm heeft (dezelfde sleutels op elk niveau en dezelfde JSON-typen; `null` past bij elk type,
  een lijst wordt op het eerste element vergeleken).
- `frontend/`: `src/api/__tests__/contracts.test.ts` parseert hetzelfde bestand met het Zod-schema van de SPA en
  controleert dat elk bestand hier een schema heeft.

Verandert de vorm van een antwoord, dan pas je in dezelfde PR het voorbeeld, de controller en het Zod-schema aan.
Gebruik alleen verzonnen waarden (`@example.com`, geen echte namen of adressen). Naam: `<onderwerp>.<actie>.json`.
