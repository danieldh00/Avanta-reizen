---
titel: Doorlichting van de nieuwe schermen
---

## Nieuws
- Sluit je een scherm met wijzigingen die nog niet zijn opgeslagen, dan vraagt het nieuwe CRM eerst of je dat zeker weet.
- Een testmail van een infobrief gaat nu ook uit als je net iets hebt gewijzigd.
- Tekst die je bij een foto typt terwijl die nog wordt verwerkt, blijft staan.

## Changelog
Bevindingen uit de codeaudit van `frontend/`:

- `useUnsavedChanges` met één vraag in de schil: bij sluiten, een ander record, een ander scherm en het verlaten van de
  pagina. Aangesloten op pagina's, blog, infobrief, reizen, reistypes en landen, reisleiders, veelgestelde vragen,
  foto's en het invoeren van een aanmelding, ook bij een nieuw record.
- Een foto kiezen bij een reistype of land wist getypte tekst niet meer.
- De teksteditor voegt geen lege alinea meer toe als je alleen in de tekst klikt.
- Escape in een vraag om bevestiging sluit alleen die vraag, niet meer ook het paneel eronder.
- Infobrief: de testmail werd na het automatisch opslaan niet verstuurd; hersteld.
- Foto's en infobrief: het verversen stopt als het paneel dicht is, ook als er dan nog een verzoek loopt.
- *Overal uitloggen* sluit de vraag ook bij een fout, zodat de melding zichtbaar is.
- De vraag bij het verwijderen van een blogbericht vertelt nu dat het adres naar het blogoverzicht doorverwijst.
