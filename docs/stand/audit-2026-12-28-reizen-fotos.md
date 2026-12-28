# Audit 28-12-2026: reizen en fotobibliotheek

- **Wat**: de punten M51 t/m M55 en L71 t/m L77 van de audit.
- **Thread**: herstel aanmeldingen, betalingen en reizen
- **Migraties**: 0220 (`media.failure_reason`)

## Gebouwd
- `TripPresenter`: `booked` (telling uit `BookingDirectory::activeCounts`) en `full` (aangevinkt of geen plaats meer).
- `CopyTripController`: statustekst en gegarandeerd gaan niet mee (de aanbieding met einddatum ging al niet mee).
- `SeenVersion`: het scherm stuurt `seen_updated_at` mee bij reizen en reisleiders; een nieuwere versie geeft 409.
- `PhotoUsage`: de plekken waar een foto wordt gebruikt, ook in opgemaakte tekst en in concepten. Nieuwe plek met een
  foto: daar toevoegen. `DeleteMediaController` weigert met die lijst.
- `GET /api/media`: `land`, `klaar` en zoeken op landnaam. `PhotoLoader` (zoektekst, pagina) voor elke fotokiezer.
- `ImageProcessor::sizeProblem` bij het uploaden; verwerken verkleint eerst en draait daarna.
- `RejectBrokenText` op de hele API: ongeldige UTF-8 of een NUL in de querystring geeft 422.
- `PublicTrips` zoekt een oud adres van een reistype of land op via de doorverwijzingen.

## Bewust zo
- De fotokiezer heeft geen aparte landkeuze: de landnaam typen in het zoekveld doet hetzelfde.
- Oude versies van een pagina of bericht tellen niet als gebruik van een foto.
- Een korting zonder einddatum gaat wel mee in een kopie: die hoort niet bij één vertrek.
