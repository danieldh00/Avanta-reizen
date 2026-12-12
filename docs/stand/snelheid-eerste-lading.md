# Snelheid eerste lading van de SPA

- **Wat**: het nieuwe CRM laadt sneller bij openen of verversen. De sessiecontrole `/api/user` start al naast de
  hoofdbundel (klein tweede instappunt `src/prefetch.ts`). De code van het scherm laadt tegelijk met die controle
  (`src/router/preload.ts`). `index.html` laadt de CRM-schil en de lettertypes vooraf.
- **Thread**: losse thread (meting oud tegenover nieuw CRM, 12-12-2026)
- **Migraties**: geen

## Snelheid
Lokale meting met Playwright, mediaan van 5 runs over 7 schermen. Mobiel: 150 ms vertraging, 9 Mbit/s en een 4x
tragere processor. Tijd in ms tot het scherm gevuld is. Gemiddeld per kolom: oud / nieuw vóór / nieuw na.

| Meting | Oud | Nieuw vóór | Nieuw na |
|---|---|---|---|
| Desktop, eerste lading | 123 | 252 | 203 |
| Mobiel, eerste lading | 713 | 1455 | 1173 |
| Mobiel, F5 | 286 | 643 | 605 |
| Desktop, klik in het menu | 66 | 40 | 39 |

- Opeenvolgende rondes bij de eerste lading: oud 2, nieuw vóór 5, nieuw na 4. De vier rondes zijn: HTML, dan
  bundel en `/api/user` tegelijk, dan de code van het scherm, dan de gegevens.
- Bestanden bij de eerste lading: 4 meer dan vóór (de schil en het kleine instappunt worden nu vooraf aangekondigd).
  De hoeveelheid data stijgt met ongeveer 2 KB.
- Nog over: de gegevens van het scherm komen pas nadat de code van het scherm er is.
