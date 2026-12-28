# Audit 28-12-2026: CRM-schil, sessie, instellingen en voorbeeld

- **Wat**: de bevindingen H10, M13 t/m M17, M44, L16, L17, L20, L22 t/m L26 en L28 t/m L33 van de audit van 28-12-2026.
- **Migraties**: geen

## Afspraken die blijven gelden
- **Service worker** (vervangt de beschrijving in `snelheid-bundel-skelet-service-worker.md`): het netwerk gaat voor. De
  bewaarde schil komt alleen zonder verbinding, bij een 5xx of na 4 seconden, met de koppen van de server, en wordt pas
  bewaard als al zijn bestanden ook bewaard zijn. Andere werking: `VERSION` in `sw.js` verhogen.
- **401**: `api.request` wacht op het inlogvenster en doet het verzoek daarna opnieuw. Een scherm hoeft daar niets voor te
  doen en mag een 401 niet zelf afhandelen.
- **Halve datum**: `DateInput` geeft `onvolledig` door; de server wijst dat af bij het veld. Zet het nooit om naar leeg.
- **Lijst met pagina's**: na laden `existingPage` (`composables/existingPage.ts`) gebruiken, zodat een lijst na het
  verwijderen van het laatste item teruggaat naar een pagina die bestaat.
- **Voorbeeld van een concept**: het token staat 30 minuten in de cache (alleen de hash) en is de enige sleutel; iedereen
  met het adres kan het concept in die tijd zien. Het adres werkt alleen als de site op de API draait
  (`PUBLIC_API_URL`).

## Niet gedaan
- De bestanden van de vorige release in het web-image bewaren (`ops/web/Dockerfile`): een geopend CRM-tabblad laadt na een
  release één keer opnieuw bij het eerste scherm dat nog niet geladen was.
- `/geen-toegang` in `ops/web/spa-paths.conf`: dat scherm verversen gaat nog naar de oude app.
