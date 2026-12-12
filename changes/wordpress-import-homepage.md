---
titel: WordPress-import neemt de homepage over
---

## Changelog
`avanta:import-wordpress` importeert nu ook de vaste delen van de homepage van de huidige site: de slider (met de
stilstaande afbeelding van een videodia), de titels van de secties, de inspiratie-dia's en het blok "Voor Avanta
Reizen is geen bestemming te ver". Ze worden de homepageblokken van pagina `/`, gepubliceerd; links met de oude filters
(`trip_destination`) krijgen de slug van het reistype of land. Een homepage met blokken, of een die in het CRM is
beheerd of een concept heeft, blijft ongemoeid tenzij `--update` (en dan nog niet bij beheer in het CRM of een concept).
De stilstaande afbeelding van een video komt van `i.ytimg.com`; dat is de enige plek buiten de site waar de import
een foto ophaalt.
