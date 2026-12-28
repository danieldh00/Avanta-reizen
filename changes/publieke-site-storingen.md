---
titel: Publieke site beter bestand tegen storingen en verkeerde adressen
---

## Nieuws
- Een reis zonder reisleider toont op de site "Reisleider: volgt nog".
- Een aanmelding met een foutje telt niet meer mee voor de limiet, en bij de limiet blijven de ingevulde gegevens staan.
- Een adres met hoofdletters (`/Over-Ons/`) komt op de goede pagina uit.
- Video's in pagina's en blogberichten laden pas na een klik; de video op de homepage blijft meteen laden.

## Changelog
- Met de API-bron wachten alleen pagina's op de API. Bestanden, foto's en het CRM werken door als de API weg is, `robots.txt`
  en `security.txt` vallen terug op Beheer. Na een mislukte poging volgt 15 seconden geen nieuwe; de 503-pagina heeft `Retry-After`.
- Niet-gevonden adressen tellen met de API-bron in de 404-lijst van het nieuwe CRM (`POST /niet-gevonden`).
- Een adres dat de API afkeurt (422) is een 404 in plaats van een storing. Een onbekende tag of categorie volgt eerst de
  doorverwijzing en gaat anders tijdelijk (302) naar het blog.
- Formulieren: alleen geldige inzendingen tellen voor de limiet (aanmelden 10, contact 5 per 10 minuten), met een ruimere
  grens voor alle pogingen (de API zelf staat voor aanmelden nog op 5, dat gaat met de volgende wijziging mee); bij 429 blijft het formulier ingevuld. Een technische melding van de API komt niet meer op de pagina.
- Een kapot adres of te groot formulier geeft een 4xx-pagina zonder foutregel in het logboek.
- Datums van berichten volgen de Nederlandse dag, ook als de server op UTC draait.
- Google Analytics laadt niet meer op Mijn Avanta en online betalen (het adres kan een betaaltoken bevatten).
- Bij SIGTERM maakt de app lopende verzoeken af en schrijft hij tellers en logboek weg.
- Zoekpagina: het zoekveld heeft een eigen id, los van het zoekvenster in de kop.
- AVG-documenten: de homepagevideo laadt meteen, andere video's na een klik.
