# CRM-bestanden van eerdere releases en /geen-toegang (28-12-2026)

- **Wat**: het restant van de bevindingen H10 en L22 van de audit van 28-12-2026.
- **Bestanden van eerdere releases**: bij het starten zet de web-container de bestanden van zijn eigen build
  (`/spa-assets/`) in het volume `web-assets` (`ops/web/06-keep-assets.sh`). nginx zoekt daar als de huidige build een
  bestand niet heeft. Ze blijven 14 dagen staan nadat hun release is vervangen. Mislukt het bewaren, dan start nginx
  gewoon en ontbreken alleen de oude bestanden.
- **Waarom**: een scherm dat nog niet geladen was, laadt na een release zelf opnieuw. De teksteditor wordt pas geladen
  binnen een open scherm; in een tabblad van vóór de update bleef die leeg.
- **`/geen-toegang`**: dat scherm verversen blijft nu in de nieuwe app.
- Het volume hoeft niet in de back-up: het bevat alleen gebouwde, openbare bestanden.
