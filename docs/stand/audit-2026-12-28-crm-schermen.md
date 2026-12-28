# Audit 28-12-2026: CRM-schermen, blog en pagina's

- **Wat**: de bevindingen H6 t/m H9, M10 t/m M12, L12 t/m L14, L18, L19, L21 en L27 van de audit van 28-12-2026, plus
  de servertekst van L17. Geen gegevens meer kwijt in de teksteditor en in de panelen van Blog en Pagina's.
- **Migraties**: geen

## Afspraken die blijven gelden
- Een nieuw element in `HtmlSanitizer::ALLOWED` hoort ook in `frontend/src/components/rich-text-nodes.ts`; anders gooit
  de editor het weg bij de eerste getypte letter. `rich-text-schema.test.ts` faalt dan.
- `RichTextEditor` en `BlockEditor` tonen de knop Foto alleen met de prop `photos` / `textPhotos`
  (`composables/richTextPhotos.ts`). De infobrief krijgt hem niet: foto's horen daar niet in de mail.
- Een actie buiten het formulier (adres, kenmerken, online) vult het formulier niet opnieuw zolang er getypte tekst is.
- De e2e-tests draaien onder de CSP van nginx (`ops/web/snippets/spa-headers.conf`, gelezen door `vite.config.ts`).

## Niet gedaan
- Bij het verwijderen van een foto tonen waar hij gebruikt wordt (tweede deel van L13): hoort bij het mediadomein.
- Een weggegooid concept als versie bewaren (tweede deel van M11): er komt nu wel eerst een vraag.
