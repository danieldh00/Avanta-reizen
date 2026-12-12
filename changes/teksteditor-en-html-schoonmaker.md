---
titel: Teksteditor en HTML-schoonmaker voor de nieuwe stack
---

## Changelog
- Backend: `App\Support\Html\HtmlSanitizer` (symfony/html-sanitizer 7.4) schoont opgemaakte tekst op met dezelfde
  toegestane tags als de oude import (alinea's, koppen 2–5, vet/cursief/onderstreept, lijsten, citaat, tabellen,
  links en afbeeldingen); scripts, stijlen, formulieren en ingesloten inhoud verdwijnen met inhoud, links alleen naar
  http(s), mailto, tel of een relatief adres. Basis voor FAQ (2.A6), pagina's en blog (2.A7) en de tekst van
  reisleiders, reistypes en reizen.
- Frontend: component `RichTextEditor` (TipTap 3) met een kleine werkbalk (kop, tussenkop, vet, cursief,
  onderstreept, opsomming, genummerde lijst, citaat, link); model is HTML, leeg geeft een lege tekst. Laadt los
  (`defineAsyncComponent`), zodat TipTap alleen meekomt op schermen die de editor tonen.
