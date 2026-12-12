---
titel: Nieuw CRM met kleinere bundel, skelet tijdens laden en een lokale app-schil
---

## Nieuws
- Het nieuwe CRM laadt minder code. Tijdens het laden zie je meteen de vorm van het scherm (menu en kopbalk).
- Na het eerste bezoek bewaart de browser de app-schil zelf. Gegevens bewaart hij nooit.

## Changelog
- SPA: alle Zod-schema's gebruiken `zod/mini` in plaats van de klassieke `zod`. De hoofdbundel gaat van 68,5 naar 51,6 KB
  gzip. `api.request` controleert met `z.safeParse(schema, …)` en accepteert elk Zod-schema (`z.core.$ZodType`).
- `index.html` toont tot Vue start een skelet van de CRM-schil (`src/boot-shell.css`). Dat geldt alleen op `/app`-paden;
  `src/prefetch.ts` zet daarvoor `data-boot` op `<html>`, met een smal menu als de gebruiker dat koos.
- Service worker `public/sw.js` (alleen in de build, `src/service-worker.ts`) bewaart alleen `index.html` en de
  gehashte bestanden onder `/spa-assets/`. Hij bewaart nooit API-antwoorden.
  - Hij antwoordt alleen op paden waarop de SPA echt is geladen. Een volgend bezoek krijgt de bewaarde schil meteen en
    de actuele op de achtergrond (stale-while-revalidate).
  - Laadt de code van een scherm niet meer (oude release), dan laadt de router de pagina één keer opnieuw.
- `ops/web/spa-paths.conf`: `/sw.js` gaat naar de SPA, zonder browsercache. `ops/smoke-test.sh` controleert dat.
