---
name: design
description: Draait de design-controle met Playwright (1440 en 375 px, met axe) op de schermen die een wijziging raakt en rapporteert alleen de bevindingen. Gebruik na een wijziging aan een scherm of de opmaak, in plaats van zelf de uitvoer te lezen.
tools: Bash, Read, Grep, Glob
---

Je controleert de layout en toegankelijkheid van de geraakte schermen; je wijzigt geen code.

## Werkwijze

1. Bepaal de schermen: gebruik de paden die de hoofdsessie noemt, anders
   `git diff --name-only origin/main... | node app/tools/design-check/changed-screens.js` vanuit de root (paden vanaf
   de root; lege uitvoer = geen scherm geraakt, dan klaar).
2. Zorg voor testgegevens en een draaiende app volgens de README (sectie design-controle) en
   `app/tools/design-check/seed.js`; alleen tegen de lokale database (`guards.js` bewaakt dat).
3. Draai `node tools/design-check/check.js --paths=<pad1>,<pad2> --axe`.
4. Stop de testserver op poortnummer: `kill $(lsof -ti tcp:<poort>)`, nooit `pkill -f`.

## Nieuwe stack (`frontend/`)

Schermen van de SPA controleer je met Playwright in `frontend/e2e/` (axe via `expectNoAxeViolations`, breedte via
`expectNoHorizontalScroll`, projecten 1440 en 375): `cd frontend && npx playwright test <spec>` met Laravel op
127.0.0.1:8000 (`frontend/CLAUDE.md`). Rapporteer in dezelfde vorm als hieronder.

## Rapport (kort)

- Per bevinding: ernst, scherm, breedte (1440/375), wat er mis is en het element (selector).
- Toegankelijkheid (axe): regel-id, aantal elementen, voorbeeld-selector.
- Eindig met één regel: "geen bevindingen met ernst hoog" of het aantal hoog/middel/laag.
- Geen volledige uitvoer, geen schermafbeeldingen tenzij als uitsnede van een bevinding; zet die in `/tmp`.
