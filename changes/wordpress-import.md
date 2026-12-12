---
titel: WordPress-import voor de nieuwe stack
---

## Changelog
Nieuw artisan-commando `avanta:import-wordpress` in de nieuwe stack (`backend/app/Domains/Import`). Het leest de
sitemaps en de pagina's van de huidige WordPress-site en importeert reistypes en landen, reisleiders (met foto's en
galerij), reizen (met prijzen, categorieën, reisleider en galerij), FAQ, de koppen van de lijstpagina's en de
blogcategorieën en -tags, pagina's en blogberichten (met koppeling aan termen, uitgelichte post en publicatiedatum). Oude adressen die een nieuwe slug krijgen, krijgen een 301. Foto's komen in de fotobibliotheek met varianten; HTML gaat door de HTML-schoonmaker en links
naar de oude site worden paden. Veilig te herhalen: rijen worden teruggevonden op hun oude WordPress-id, eerder
geïmporteerde rijen blijven zoals ze zijn (wijzigingen in het CRM blijven staan) tenzij `--update`. Opties:
`--dry-run` (telt en schrijft niets), `--without-photos`, `--site`, `--cache`, `--delay`. Nieuw: `symfony/dom-crawler`
en `symfony/css-selector`.
