---
titel: Pagina's, blog en doorverwijzingen in de API van de nieuwe stack
---

## Nieuws
- De nieuwe stack kan pagina's in blokken, blogberichten en doorverwijzingen opslaan. Een ander adres voor een pagina,
  blogbericht, reis, reisleider of reistype laat vanzelf een doorverwijzing (301) achter. De schermen volgen.

## Changelog
- Migratie 0018: `pages`, `page_revisions`, `posts`, `post_revisions`, `post_term_links` (koppeling met de
  categorieën en tags uit 0015) en `redirects`.
- `GET /api/blokken`: de catalogus van bloktypen (velden, keuzes, stijlen, grenzen) voor de blokkeneditor.
- `/api/paginas` (recht `content`): aanmaken, concept met versiecontrole (409), publiceren met versies, versie
  terugzetten, concept weggooien, adres wijzigen (de hele boom verhuist, elke oude URL krijgt een 301), online/offline,
  verwijderen (niet de homepage, niet met subpagina's).
- `/api/blog` (recht `content`): idem voor blogberichten, plus publicatiedatum (in de toekomst = ingepland),
  categorieën en tags en één uitgelicht bericht.
- `RedirectRegistry::recordMove`: ketens blijven één stap en lussen worden opgeruimd; reizen, reisleiders en
  reistypes gebruiken hem bij een nieuw adres, samenvoegen of verwijderen.
- Blokken worden op de server gecontroleerd en schoongemaakt (`BlockValidator`): opgemaakte tekst via
  `HtmlSanitizer`, links alleen `/…`, `https://`, `mailto:` of `tel:`, foto's alleen klaar en uit de fotobibliotheek.
