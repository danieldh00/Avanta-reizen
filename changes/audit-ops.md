---
titel: Doorlichting van serverinrichting en controles
---

## Changelog
Bevindingen uit de codeaudit van `ops/` en de workflows:

- Een databasequery van het nieuwe CRM stopt na 30 seconden en een vergeten open transactie na 60 seconden, zodat één
  hangend scherm de rest niet blokkeert. Geldt alleen voor webverzoeken, niet voor import, wachtrij en planner.
- De tests van de hulpmiddelen, de regel over andere projecten en de controle van de releasenotes draaien nu bij elke PR,
  ook als die alleen `backend/`, `frontend/`, `ops/` of tekstbestanden raakt.
- Een PR die `claude-review.yml` wijzigt mag geen andere code bevatten: de review slaat zichzelf dan over.
- Kwetsbare pakketten bijgewerkt (`cross-spawn`, `minimatch`, `glob`, `brace-expansion`); `npm audit` is schoon.
