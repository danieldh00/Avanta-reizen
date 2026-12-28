# Herstel audit 28-12-2026: doorverwijzingen en publieke API

Punten M24, M26 (API), M46, M50, L39, L63 en L66 (API), L67.

- **Doorverwijzingen**: `recordMove(..., $wasVisible, $isVisible)`. Wie een nieuwe soort inhoud met een eigen adres bouwt,
  geeft `isOnPublicSite()` van vóór en na de wijziging mee. Schrijfwijze van adressen: `SitePath`, gelijk aan
  `normalizePath` in `app/src/site/redirects.js`.
- **Volgeboekt** op de site: vinkje van kantoor of geen plaats meer (`BookingDirectory::seatsTakenSql`), zoals `BookingWriter`.
- **Prijs van vandaag**: `CurrentPrice` (besluit Daniël 28-12-2026: na de einddatum van een aanbieding weer de oude prijs).
- **Cache**: alleen antwoorden met een begrensd aantal vormen worden bewaard; `avanta:prune-cache` draait elk uur.
