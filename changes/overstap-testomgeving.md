---
titel: Servertaak voor de overstap van de testomgeving en alle klare schermen naar de SPA
---

## Changelog
- Servertaak `004-testomgeving-overstappen` (in beide lijsten van Beheer > Servertaken): WordPress-import in de nieuwe
  database, gebruikers en instellingen uit het oude CRM overzetten (droogloop eerst) en de publieke site op de API zetten,
  met terugval van `.env` bij een mislukte controle.
- `ops/web/spa-paths.conf`: alle klare CRM-schermen (aanmeldingen, berichten, betalingen, reizen, FAQ, menu's,
  lijstpagina's, doorverwijzingen, zoeken, infobrief, wachtrij, systeem, logboek, categorieën en tags van de blog) worden
  door de SPA getoond; de rooktest controleert ze.
