---
titel: Gedeelde API-contracten voor backend en SPA
---

## Changelog
- `contracts/<onderwerp>.<actie>.json`: één voorbeeldantwoord per endpoint (nu `/api/status`, `/api/user`,
  `/api/gebruikers`). De backend controleert met `Tests\Support\ApiContract::assertMatches` dat het echte antwoord
  dezelfde vorm heeft; de SPA parseert hetzelfde bestand met zijn Zod-schema
  (`frontend/src/api/__tests__/contracts.test.ts`). Zo valt afwijking tussen API en SPA in de tests op in plaats van
  als `ApiContractError` in de browser (structuurcheck M0-05). CI draait backend en frontend ook bij een wijziging in
  `contracts/`; skills `/nieuwe-route` en `/nieuw-scherm` bijgewerkt.
