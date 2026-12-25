---
titel: Afhankelijkheden bijgewerkt na nieuwe beveiligingsmeldingen
---

## Changelog
Lockbestanden bijgewerkt zodat `npm audit` (`app/`) en `composer audit` (`backend/`) weer schoon zijn en de imagescan
slaagt: in `app/` de keten `domutils` (4.1.2), `css-what` en `css-select` rond `node-html-parser`; in `backend/`
`openspout/openspout` (5.18.1), `spomky-labs/pki-framework` (1.7.0) en `league/commonmark` (2.11.5). Geen wijziging in
gedrag of in `package.json` en `composer.json`.
