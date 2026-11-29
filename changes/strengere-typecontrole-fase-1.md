---
titel: Strengere typecontrole, fase 1
---

## Changelog
- Typecontrole (`npm run typecheck`) strenger, eerste fase van SC07: `useUnknownInCatchVariables`, `noUnusedLocals`,
  `noUnusedParameters`, `noImplicitReturns`, `noFallthroughCasesInSwitch`, `strictFunctionTypes`, `strictBindCallApply`,
  `noImplicitThis` en `alwaysStrict` staan aan in `app/tsconfig.json`.
- Nieuw: `src/shared/errors.js` met `asError`, dat een opgevangen waarde (`unknown` in een `catch`) als fout teruggeeft
  met `code`, `status` en de andere velden die de app leest; de 82 plekken die zo'n veld lazen gebruiken het nu.
- Ongebruikte parameters die op hun plaats moeten blijven (Express-handlers, `replace`-callbacks) beginnen met `_`.
