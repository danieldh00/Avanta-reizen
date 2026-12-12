# Snelheid: gegevens van het scherm vooruit ophalen

- **Wat**: bij de eerste lading en bij F5 start de SPA de gegevens van het scherm al naast de sessiecontrole, terwijl
  de code nog laadt (`src/api/first-load-prefetch.ts`). `api.request` neemt zo'n antwoord één keer over, binnen 10 s. Elk verzoek dat gegevens verandert
  (inloggen, opslaan) wist de nog niet gebruikte antwoorden. Zonder dat kreeg een bezoeker na het inloggen de 401 die
  vóór het inloggen was gestart.
  Vervolg op `snelheid-eerste-lading.md`.
- **Thread**: losse thread (meting oud tegenover nieuw CRM, 12-12-2026)
- **Migraties**: geen

## Snelheid
Lokale meting met Playwright, mediaan van 5 runs, gemiddeld over 7 schermen. Mobiel: 150 ms vertraging, 9 Mbit/s en
een 4x tragere processor. Tijd in ms tot het scherm gevuld is.

| Meting | Oud | Nieuw vóór | Na eerste fix | Na deze PR |
|---|---|---|---|---|
| Desktop, eerste lading | 125 | 259 | 207 | 198 |
| Mobiel, eerste lading | 713 | 1442 | 1164 | 1116 |
| Mobiel, F5 | 293 | 653 | 605 | 453 |
| Desktop, F5 | 67 | 117 | 110 | 95 |
| Desktop, klik in het menu | 64 | 40 | 43 | 41 |

- Opeenvolgende rondes bij de eerste lading: HTML, dan bundel, sessie en gegevens tegelijk, dan de code van het
  scherm (3 rondes, oud CRM 2).
- Bestanden en KB zijn gelijk aan de eerste fix. Het kleine instappunt groeit van 0,3 naar 0,6 KB (gzip).
- Wat nog over is bij de eerste lading: downloaden en uitvoeren van de hoofdbundel (68 KB gzip), vooral op een
  trage processor.
