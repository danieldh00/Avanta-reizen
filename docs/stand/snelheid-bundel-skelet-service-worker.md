# Snelheid: kleinere bundel, skelet en service worker

- **Wat**: de schema's gebruiken `zod/mini` (hoofdbundel 68,5 naar 51,6 KB gzip). `index.html` toont een skelet van de
  CRM-schil tot Vue start. Een service worker (`frontend/public/sw.js`) bewaart alleen de app-schil (`index.html`,
  `/spa-assets/`) en nooit API-antwoorden. Vervolg op `snelheid-gegevens-vooruit.md`.
- **Thread**: losse thread (meting oud tegenover nieuw CRM, 12-12-2026)
- **Migraties**: geen
- **AVG**: de service worker slaat geen persoonsgegevens op: alleen de statische app-schil.
- **Testomgeving**: `ops/web/spa-paths.conf` stuurt `/sw.js` naar de SPA. Dat bestand is van de kernthread; de wijziging
  is hier gedaan omdat er geen kernthread actief was.

## Snelheid
Lokale meting met Playwright, mediaan van 5 runs, gemiddeld over 7 schermen. Mobiel: 150 ms vertraging, 9 Mbit/s en
een 4x tragere processor. Tijd in ms tot het scherm gevuld is.

| Meting | Oud | Na #230 | Na deze PR |
|---|---|---|---|
| Desktop, eerste lading | 122 | 201 | 195 |
| Mobiel, eerste lading | 703 | 1106 | 1117 |
| Mobiel, F5 | 296 | 479 | 357 |
| Desktop, F5 | 70 | 99 | 104 |
| Desktop, klik in het menu | 68 | 43 | 42 |
| KB bij de eerste lading | 121 | 174 | 149 |

- De kleinere bundel scheelt 25 KB. Op de eerste lading is dat binnen de meetruis niet terug te zien: de tijd zit in
  rondes en in het uitvoeren van Vue zelf, niet in de download.
- De service worker maakt F5 op mobiel een kwart sneller, omdat `index.html` niet meer over het netwerk hoeft.
- Het skelet verandert de gemeten tijd niet, wel wat je ziet: het menu en de kopbalk staan er direct.
