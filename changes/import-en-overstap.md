---
titel: Import van de oude site is veilig te herhalen
---

## Nieuws
- Een reis mag online staan zonder reisleider; de site toont dan "reisleider volgt". Bij de import komen zulke reizen gewoon in het aanbod.
- De import van de oude site neemt gewijzigde prijzen, data en teksten mee, maar laat staan wat in het nieuwe CRM is aangepast en noemt wat daar verschilt. Wat in het CRM is verwijderd komt niet terug.
- YouTube-video's in pagina's en berichten en de volledige tekst van reisleiders komen mee.
- Gebruikers en instellingen opnieuw overzetten draait geen keuzes in het nieuwe CRM meer terug.

## Changelog
- Migratie 0240: `trips_published_has_guide` vervalt (hoogstens één reisleider). Migratie 0241: `import_records` met per
  oude rij de rij hier, een hash per veld en het moment van schrijven.
- `ImportLedger` beslist per rij: nieuw, bijwerken, bestaat al, aangepast in CRM, alleen gekoppeld of verwijderd in CRM.
- Een wijziging in het CRM tijdens de import gaat niet verloren, een onleesbare pagina haalt niets weg bij bestaande rijen,
  samengevoegde reistypes en landen worden gevolgd en FAQ-vragen worden herkend aan hun tekst.
- `avanta:import-wordpress`: elke run leest de site opnieuw (`--cache` alleen op verzoek), leesfouten tellen als mislukt,
  een onvolledige run geeft een foutcode en de lock verdwijnt vanzelf als een run wordt afgebroken.
- `avanta:import-node-accounts`: een instelling die hier is gekozen blijft staan en wordt met naam gemeld; een ontbrekend
  reisleiderprofiel wordt bij een gewone herhaling gekoppeld; `--overwrite` heft geen blokkade op en wist geen 2FA van hier.
- Site: bij een herstart wacht de server hoogstens twee seconden op mails die nog onderweg zijn.
