---
titel: Inloggen, gebruikers en reizigersaccount hersteld
---

## Nieuws
- Het reizigersaccount werkt weer na het inloggen. Mijn reizen toont nu wat er echt betaald is en wat nog open staat.
- Verloopt de sessie van een reiziger, dan komt het inlogscherm en gaat de reiziger daarna terug naar dezelfde pagina.
- Een beheerder kan het e-mailadres van een gebruiker wijzigen. De gebruiker wordt overal uitgelogd en het oude adres krijgt een melding.
- Een uitnodiging of een link voor een nieuw wachtwoord werkt ook als er in dezelfde browser al iemand is ingelogd.
- In het auditlog kun je zoeken op de Nederlandse omschrijving van een actie.

## Changelog
- H1: `RequireTraveller` verandert de standaardguard niet meer; `sessions.user_id` kreeg de id van het reizigersaccount en dat gaf een 500. Test met sessies in de database.
- M57: `PaymentPositions` geeft de berekende stand per aanmelding aan andere domeinen; `/api/reiziger/reizen` geeft `total_cents`, `paid_cents` en `balance_cents`.
- M56, L78: een 401 in het account gaat naar het inlogscherm met terugpad; de code voor gevoelige acties wordt opnieuw gevraagd zodra de tijd om is.
- M40: `/inloggen` stuurt een ingelogde gebruiker door; de API antwoordt met 409 in JSON in plaats van een doorverwijzing.
- M41: uitnodigingen in een eigen tabel `invite_tokens` (migratie 0230), zodat een herstellink niet 72 uur als uitnodiging werkt; een account in gebruik kan geen uitnodiging meer accepteren.
- M42: één afwijkend e-mailadres laat de gebruikerslijst en de sessie niet meer mislukken; nieuwe adressen hebben een domein met een punt nodig.
- M45, L58, L79: limieten tellen IPv6 per /64 (`LimitKey`), het reizigersaccount telt per account, en een lijst als e-mailadres geeft geen serverfout.
- L54 tot en met L57: gelijke rekentijd bij een onbekend adres, een wachtende tweestapslogin vervalt na tien minuten of een nieuw wachtwoord, blokkades en getoonde herstelcodes staan in het auditlog, en een bevestigd tweestapsgeheim wordt niet meer getoond of vervangen.
- L59 tot en met L62: zoeken op omschrijving in het auditlog, knop naar het overzicht bij Geen toegang, foutmeldingen bij het instellen van tweestapsverificatie, e-mailadres van een gebruiker wijzigen.
