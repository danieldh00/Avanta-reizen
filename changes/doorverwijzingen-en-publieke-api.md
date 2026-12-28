---
titel: Doorverwijzingen, volle reizen en verlopen aanbiedingen kloppen op de site
---

## Nieuws
- Is de einddatum van een aanbieding voorbij, dan geldt vanzelf weer de oude prijs, op de site en bij het aanmelden.
- Een reis zonder vrije plaatsen staat op de site meteen als volgeboekt.
- Een concept of offline reis, pagina of bericht maakt de doorverwijzing van een zichtbare pagina niet meer stuk.
- Een doorverwijzing die nooit kan werken of in een kring loopt wordt geweigerd.

## Changelog
- `RedirectRegistry::recordMove` weet of de inhoud zichtbaar was en is: onzichtbare inhoud overschrijft of verwijdert geen
  doorverwijzing van een ander, en vult hoogstens een leeg oud adres.
- `SitePath`: oud en nieuw adres worden opgeslagen in de schrijfwijze die de site opvraagt; `/`, `/app/`, `/api/`, het eigen
  domein, een ontbrekende slash en een querystring tellen mee bij de controle op een lus.
- Publieke API: een paginapad dat niet kan bestaan geeft 404 (was 422), `fully_booked` telt aanmeldingen mee, en
  antwoorden met vrije waarden komen niet meer in de cache. `avanta:prune-cache` ruimt elk uur verlopen regels op.
- `CurrentPrice` / `withCurrentPrice`: de prijs van vandaag, gelijk in beide stacks.
- Een kopie van een reis neemt een aanbieding met einddatum niet mee: de kopie krijgt de gewone prijs (beide stacks).
- Aanmelden via de API: 10 pogingen per 10 minuten (was 5); een captchastoring heeft de code `captcha_unavailable`.
