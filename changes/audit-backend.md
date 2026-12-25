---
titel: Doorlichting van de nieuwe backend
---

## Nieuws
- Excel-bestanden uit het nieuwe CRM hebben overal een vaste kop, een filter en passende kolommen.
- Een reis met aanmeldingen kan niet meer per ongeluk worden verwijderd; haal hem offline.
- Wie zijn aanmelding annuleert terwijl een infobrief wordt verstuurd, krijgt de infobrief niet meer.
- Een verwijderde reis, categorie of tag stuurt bezoekers door in plaats van een foutpagina te tonen.
- Het logboek vertelt bij welke regel, aanmelding of foto een melding hoort.

## Changelog
Bevindingen uit de codeaudit van `backend/`:

- Beveiliging: een geblokkeerde gebruiker komt niet meer binnen met een login die op de tweede stap wachtte
  (`RejectBlockedUser`); "ingelogd blijven" vervalt als de nieuwe rol dat niet mag; het token in de links van
  uitnodiging en wachtwoordherstel staat na de `#` en verdwijnt uit adresbalk en geschiedenis (oude links blijven
  werken); een aanvraag voor een nieuw wachtwoord duurt voor elk adres even lang; ingevoerde tekst wordt in een
  Excel-export nooit een formule.
- Juiste gegevens: een gewiste deelnemer krijgt bij sleutelrotatie geen nieuwe herkenningssleutel; een trage lezer kan
  geen oude instelling meer terugzetten in de cache; wijzigen en verwijderen van een infobrief wachten op het verzenden;
  "Opnieuw proberen" plant een lopende infobrief niet dubbel.
- Beheer: alle taken in de wachtrij hebben een Nederlandse naam; een fotoverwerking wordt niet twee keer tegelijk
  opgepakt; de bewaking waarschuwt als de nachtelijke opschoonronde nooit draait.
- Site: doorverwijzingen na het wijzigen of verwijderen van blogcategorieën en tags en na het verwijderen van reizen en
  reistypes; adressen van de nieuwe schermen zijn niet meer als pagina-adres te kiezen; zoeken vindt een reisleider op
  achternaam.
