---
titel: Opgemaakte tekst voor reizen, reisleiders en reistypes in de nieuwe stack
---

## Nieuws
- Reizen, reisleiders en reistypes en landen hebben in de nieuwe stack een veld voor de opgemaakte tekst van hun pagina
  op de site (koppen, vet, lijsten, links), met dezelfde teksteditor als de FAQ.

## Changelog
- Backend: `body_html` in de API van `/api/reizen` (max. 200.000 tekens), `/api/reisleiders` (50.000) en
  `/api/reistypes-en-landen` (100.000), zelfde grenzen als de oude app. Elke opslag gaat door `HtmlSanitizer::clean()`;
  alleen een echte wijziging komt in het auditlog (alleen de veldnaam).
- Nieuwe validatieregel `App\Support\Html\RichText` (`RichText::field($max)`): tekens én bytes, zodat de schoonmaker
  (grens 200.000 bytes, `HtmlSanitizer::MAX_INPUT`, nu publiek) nooit een tekst afkapt die de controle doorkwam.
- Frontend: `RichTextEditor` in de panelen van Reizen ("Reistekst"), Reisleiders en Reistypes en landen ("Tekst");
  opslaan stuurt de tekst alleen mee als hij veranderd is.
- Test: de wachtrij van de fotovelden van een reis wordt nu rechtstreeks getest (wijziging van de galerij tijdens een
  lopende fotowijziging valt weg).
- Teksteditor: de knoppen tonen hun naam voluit (Vet, Cursief, …), zodat zichtbare tekst en toegankelijke naam gelijk
  zijn (axe `label-content-name-mismatch`); zelfde wijziging als in het werk aan de FAQ.
