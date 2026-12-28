---
titel: Blog, pagina's en teksteditor verliezen geen tekst, foto's of tabellen meer
---

## Nieuws
- De teksteditor bewaart nu ook foto's, tabellen, kleine koppen en bijschriften van teksten van de oude site. Nieuw in de balk: Kleine kop, Lijn, Tabel en (bij reizen, pagina's, blog, reistypes, reisleiders en FAQ) Foto.
- Getypte tekst in een pagina of blogbericht blijft staan als je ondertussen kenmerken of het adres opslaat of iets online of offline zet. Bij Concept weggooien en bij een versie terugzetten over een concept komt eerst een vraag.
- Een link als www.voorbeeld.nl of een e-mailadres wordt vanzelf een werkende link; iets wat geen adres is geeft een melding.
- Een ingepland bericht met een leeggemaakte datum komt bij Publiceren meteen online.
- De homepage met het blok Zoekbalk is weer te openen in het CRM.

## Changelog
- `RichTextEditor`: schema gelijk aan `HtmlSanitizer::ALLOWED` (TipTap-extensies image, table, subscript en superscript 3.35.2, eigen `figure`/`figcaption`), bewaakt door `rich-text-schema.test.ts`. Tabellen en figuren houden hun oude opbouw (`rich-text-html.ts`). Geplakte foto's van andere sites vervallen. `injectCSS: false` met eigen regels, omdat de CSP de stijl van TipTap weigerde (harde spaties in de opslag).
- `HtmlSanitizer`: een PCRE-fout wist de tekst niet meer; het patroon voor lege alinea's loopt niet meer vast op veel harde spaties.
- Blokken: `StoredBlocks` geeft `data` en `style` altijd als object en hernoemt een FAQ-categorie mee in pagina's, berichten, concepten en versies. Fouten bij foto's staan bij het juiste veld; een verdwenen foto schuift de foto's van andere dia's niet meer op.
- Eerste publicatie van een geïmporteerde pagina of bericht bewaart de oude inhoud als versie 0 ("Zoals geïmporteerd van de oude site").
- `PostPanel`/`PagePanel`: acties buiten het formulier verversen alleen de gegevens zolang er niet-opgeslagen tekst is, met behoud van `draft_version` (een conflict blijft een conflict). `DraftDialog` vraagt bij weggooien, vervangen en verwijderen. `PostTermPanel`: een foto kiezen laat getypte tekst staan.
- `BlockEditor`: een blok met een fout in een herhaalde rij klapt open.
- Een verwijderd record geeft 404 met "Dit bestaat niet (meer)."; ontbrekende Nederlandse veldnamen in meldingen toegevoegd.
- Blogoverzicht: de samenvatting komt uit de eerste tekst van de blokken.
- `vite preview` (e2e) stuurt dezelfde beveiligingskoppen als nginx.
