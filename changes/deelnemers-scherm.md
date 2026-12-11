---
titel: Scherm Deelnemers in de nieuwe stack
---

## Changelog
- Nieuwe stack, fase 2.B1: scherm Deelnemers (`/app/deelnemers`, recht `deelnemers`) met zoeken, filter op mogelijke
  dubbelen en paginering; zijpaneel met Gegevens (NAW wijzigen met `deelnemers.wijzigen`), Bijzondere gegevens (per
  blok afgeschermd, *Toon* vraagt de server en komt in het auditlog, wijzigen of invullen met het recht van het blok;
  art. 9 alleen met geldige toestemming) en Toestemmingen (art. 9 intrekken met bevestiging, wist het blok).
  Nieuw component `SensitiveBlock` en icoon `lock`. Artisan-commando `persons:demo` (verzonnen deelnemers, niet in
  productie) voor e2e en testomgeving; e2e `e2e/persons.spec.ts` op 1440 en 375 px met axe.
