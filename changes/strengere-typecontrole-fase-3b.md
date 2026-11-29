---
titel: Strengere typecontrole, fase 3b (noImplicitAny per bestand bewaakt)
---

## Changelog
- `npm run typecheck` draait nu `tools/typecheck.js`: `tsc` moet foutloos zijn, en daarbovenop telt hij de meldingen
  van `noImplicitAny` per bestand. Geen bestand mag boven zijn grens in `app/typecheck-baseline.json` komen; een nieuw
  bestand begint op nul. Na het toevoegen van types legt `npm run typecheck:update` de lagere grens vast (SC07).
- 38 vaste opzoeklijsten met teksten hebben `@type {Record<string, string>}`; de meldingen voor `noImplicitAny` gaan
  daarmee van 1106 naar 1043. Staat de grens overal op nul, dan kan `strict: true` aan.
