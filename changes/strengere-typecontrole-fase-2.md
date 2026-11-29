---
titel: Strengere typecontrole, fase 2 (strictNullChecks)
---

## Changelog
- `strictNullChecks` staat aan in `app/tsconfig.json` (SC07, fase 2). De 205 meldingen zijn opgelost: variabelen die
  met `null` beginnen hebben een `@type` met het echte type, functies die een lege waarde aankunnen zeggen dat in hun
  JSDoc, en waar een waarde echt kan ontbreken staat een controle (bijv. `match(...) || []`, `currentAccount` in
  `crm/two-factor.js`, de kluis die alleen nodig is voor het 2FA-geheim).
- `crm/ui.js`: `renderActions` en `renderTabNav` nemen expliciet lege waarden aan (een actie of tabblad dat niet van
  toepassing is).
- Geen zichtbare wijzigingen.
