# Architectuur: modules en parallel werken

Hoe de code van Avanta Reizen is ingedeeld, welke bestanden gedeeld zijn en hoe meerdere threads tegelijk kunnen
bouwen zonder merge-conflicten. De opzet: een map per domein, per onderwerp een bestand met de
logica en een bestand met de routes, en zo min mogelijk bestanden waar elke wijziging langs moet.

Dit bestand beschrijft de stand op `main`. Wie de indeling verandert, werkt dit bestand bij in dezelfde PR.

## 1. Modules (één map = één domein)

Alle code van de app staat in `app/src/`. Een map is een module met één onderwerp; de tests van een module staan in
`app/test/` met dezelfde naam vooraan (`cms-*.test.js`, `trips.test.js`, `payments.test.js`).

| Module | Map | Onderwerp |
|---|---|---|
| Site | `site/`, `contact/` | publieke website: routes, queries, weergave, SEO, doorverwijzingen; `contact/` ook de berichten in het CRM |
| Boeken | `booking/` | aanmeldformulier en de aanmeldingen in het CRM |
| Reizigersaccount | `account/` | `/account/`: registreren, inloggen, Mijn reizen |
| CRM (schil) | `crm/` | `/app/`: inloggen, gebruikers, rechten, 2FA, opmaak en bouwstenen, overzicht |
| Personen | `persons/` | deelnemers, samenvoegen, inzage en wissen, deelnemerslijsten, AVG-opschoning |
| Betalingen | `payments/` | betalingen, overzicht, herinneringen, online betalen |
| Infobrief | `infobrief/` | de infobrief aan de deelnemers van een vertrek: opstellen, versturen in de achtergrond, verzendoverzicht |
| Reisaanbod | `trips/` | reizen, reistypes en landen, reisleiders |
| Website-inhoud | `cms/` | pagina's in blokken, menu's, blog, FAQ |
| Foto's | `media/` | fotobibliotheek |
| Beheer | `beheer/` | `/app/beheer/`: instellingen en systeemschermen |
| Testdata | `dev/seed/` | verzonnen testdata voor de testomgeving (servertaak `testdata`) |
| Platform | `system/`, `backup/`, `mail/`, `security/`, `export/`, `database/` | logboek, bewaking, updates, back-ups, mail, kluis en limieten, Excel, database |

Binnen een module:

- **`<onderwerp>.js`** bevat de logica en de queries (fabriek `create<Onderwerp>(…)` of losse functies), zonder
  Express.
- **`<onderwerp>-routes.js`** bevat de routes en de schermen van dat onderwerp (`create<Onderwerp>Routes(context)`
  geeft een router terug). Wat de routes nodig hebben (database, sessies, instellingen) krijgen ze als argument mee,
  nooit via een globale variabele.
- **`CLAUDE.md`** in de map beschrijft de bestanden van die module. Een PR werkt dat bestand bij, niet de tabel in
  de root-`CLAUDE.md`.
- Een nieuw onderwerp is een nieuw paar bestanden in de map van zijn module, geen uitbreiding van een bestaand
  bestand. Een bestand dat boven ongeveer 500 regels komt, splits je op onderwerp.

## 2. Gedeelde kernbestanden

Dit zijn de bestanden waar wijzigingen uit verschillende modules samenkomen. Een thread die er een raakt, meldt dat
aan de coördinator vóór hij begint; twee threads werken nooit tegelijk in hetzelfde kernbestand.

| Bestand | Waarom gedeeld | Stand |
|---|---|---|
| `database/migrations/` | elke migratie | **opgesplitst**: één bestand per migratie, zie §3 |
| `crm/routes.js` | schil van `/app/` (limiet, formuliergrootte, sessie) en de lijst van modules | **opgesplitst**: zie §3a; alleen een nieuwe module of een andere formuliergrootte raakt dit bestand |
| `beheer/settings.js`, `beheer/indeling.js` | elke nieuwe instelling | **opgesplitst**: instellingen en secties per groep in `beheer/instellingen/<groep>.js`, zie §3b |
| `server.js`, `services.js` | Express-app en volgorde van de middleware; alle diensten en achtergrondtaken | **opgesplitst**: `server.js` koppelt, `services.js` maakt de diensten per module aan en start de timers; een nieuwe dienst is een paar regels bij zijn module in `services.js` |
| `crm/layout.js` | menu van het CRM (`CRM_MENU`) | blijft gedeeld: één regel per nieuw scherm |
| `public/css/site.css`, `public/css/crm.css` | alle opmaak | blijft gedeeld: één bestand per soort pagina; in het image verkleind door `tools/minify-public.js`, de bron blijft leesbaar |
| `CLAUDE.md` | werkgeheugen | **opgesplitst**: per map een eigen `app/src/<map>/CLAUDE.md` met de bestanden van die map; de root bevat de algemene regels en één regel per map |
| `README.md` | beschrijving van elke feature | blijft gedeeld: voeg een feature toe bij haar eigen onderdeel, niet onderaan |

## 2a. Bewuste kopieën in de database
Niet "normaliseren" zonder besluit; deze dubbelingen zijn met opzet:
- **Aanmelding als momentopname**: `bookings` bewaart naam, adres en e-mail zoals ingevuld, en `trip_title`,
  `trip_code` en `departure_date` zoals de reis toen was, naast de koppeling met `persons` en `trips`. Zo blijft een
  aanmelding kloppen als de persoon of de reis later verandert. De AVG-opschoning behandelt beide tabellen.
- **Afbeeldingen van een reis**: `trip_media` is de bron; `trips.hero_image_url`, `card_image_url` en `gallery` zijn een
  afgeleide kopie voor de site, alleen geschreven door `trips/trip-media.js`.
- **Gedeelde hulpfuncties** staan in `app/src/shared/` (tekst, datums, omgeving van de opdrachtregel), niet per module.

## 3a. Routes van het CRM

- `crm/routes.js` is alleen de schil: limiet, formuliergrootte per onderdeel, sessie laden en de 404. De routes zelf
  staan per onderwerp in een eigen bestand (`crm/login-routes.js` voor inloggen, installatie en wachtwoord,
  `crm/dashboard-routes.js` voor het overzicht).
- Een module met schermen in het CRM heeft een ingang `<module>/index.js` met één functie
  `create<Module>ModuleRoutes(context)` die de routebestanden van die module koppelt (`persons/`, `booking/`,
  `payments/`, `trips/`, `cms/`, `media/`, `contact/`, `infobrief/`).
  `context` is wat de schil meegeeft: `db`, `auth` en de gedeelde diensten uit `server.js`.
- Een nieuw scherm in een bestaande module: een nieuw `<onderwerp>-routes.js` en één regel in de ingang van die
  module. `crm/routes.js` verandert alleen bij een nieuwe module.
- Routes draaien op Express 5. Een parameter met een patroon (`:id(\\d{1,9})`) kent Express 5 niet meer; schrijf zo'n
  pad als `routePath('/reizen/:id(\\d{1,9})/')` (`src/route-path.js`). Dat geeft een reguliere expressie met
  benoemde groepen (`req.params.id`), hoofdletterongevoelig en met een optionele `/` aan het eind, net als vroeger.
  Een gewone `:naam` zonder patroon mag als tekst blijven. Een async route hoeft geen eigen `try/catch` voor
  `next(error)` meer: Express 5 stuurt een afgewezen promise zelf naar de foutafhandelaar.

## 3b. Instellingen

- Elke groep van Beheer heeft een eigen bestand `beheer/instellingen/<groep>.js` met `FIELDS` (de instellingen) en
  `GROUP` (de secties in de zijbalk). `beheer/instellingen/index.js` noemt de groepen op volgorde van de zijbalk.
- `beheer/settings.js` (opslag, controle, kluis) en `beheer/indeling.js` (zoeken) lezen die bestanden en veranderen
  niet bij een nieuwe instelling. Dezelfde naam in twee groepen weigert de app bij het starten.
- Een nieuwe instelling: één veld in `FIELDS` en de naam in de `fields` van haar sectie, in hetzelfde bestand.

## 3. Migraties

- Eén bestand per migratie: `app/src/database/migrations/NNN-korte-naam.js` met `module.exports = { id, name, sql }`.
  `NNN` is het nummer met voorloopnullen en gelijk aan `id`.
- `database/migrations.js` is alleen de lader: hij leest de map op volgorde en weigert te starten bij een gat, een
  dubbel nummer, een afwijkend `id` of een verkeerde bestandsnaam (`test/migrations.test.js`). Een nieuwe migratie
  raakt dit bestand dus niet.
- Migraties blijven positioneel. Neem het eerstvolgende vrije nummer op `main` (alleen voor `app/`; in `backend/` geldt het blok van je domein, `docs/omzetting/migratienummers.md`) en zet de bestandsnaam van je
  migratie in `migrations/laatste-migratie.txt` (de test eist dat daar het hoogste bestand staat).
- Dat ene regeltje is met opzet gedeeld. Twee PR's met elk een bestand `029-…` hebben verschillende bestandsnamen,
  dus zonder dit bestand zou git geen conflict melden, zouden beide PR's groen zijn en zou de app na de tweede merge
  niet meer starten. Nu zetten beide een andere naam op dezelfde regel: de tweede PR krijgt een conflict in
  `laatste-migratie.txt` en kan niet mergen. Oplossen: rebase op `origin/main`, hernoem je eigen bestand naar het
  volgende nummer, pas `id` en `laatste-migratie.txt` aan.
- Een migratie die op `main` staat verandert nooit meer. In `app/` loopt hoogstens één migratie-PR tegelijk, omdat twee
  migraties elkaars tabellen kunnen raken; in `backend/` mogen domeinen met een eigen blok parallel, behalve bij data of
  gedeelde tabellen.
- **Achterwaarts compatibel.** Elke migratie werkt ook met de vorige versie van de code. Start een nieuwe versie niet
  goed, dan zet `deploy/apps01/update.sh` de vorige versie terug, maar de database niet: de migratie is dan al
  gedraaid en de oude code draait op het nieuwe schema. (Een oudere versie start gewoon op een database met
  migraties die ze niet kent; ze slaat die over.) Daarom in twee stappen, *expand* en *contract*:
  - **Nu (expand)**: alleen toevoegen. Nieuwe tabel, kolom die leeg mag zijn of een `DEFAULT` heeft, index. De nieuwe
    code schrijft eventueel naar oud en nieuw tegelijk.
  - **Nieuwe CHECK of foreign key**: alleen als de vorige versie er al aan voldoet. `NOT VALID` (en `VALIDATE` daarna)
    slaat alleen de controle van bestaande rijen over; nieuwe en gewijzigde rijen van de vorige versie worden wél
    gecontroleerd.
  - **Nieuwe UNIQUE-constraint of unieke index**: kan niet `NOT VALID` en controleert bij het aanmaken ook alle
    bestaande rijen; alleen als de vorige versie al aan de regel voldoet (zoals bij migratie 35).
  - Of de vorige versie aan een nieuwe regel voldoet, kan de test niet beoordelen: dit is een vast punt voor de review.
  - **In een latere release (contract)**: weghalen, hernoemen, type wijzigen of `SET NOT NULL`, pas als geen code op
    `main` het oude nog leest of schrijft en die versie al draait.
  - Een hernoeming wordt dus: nieuwe kolom toevoegen en vullen, code naar de nieuwe kolom, daarna in een volgende
    migratie de oude weghalen.
  - `test/migrations-compatible.test.js` weigert in een nieuwe migratie: een kolom weghalen (`DROP [COLUMN]`), een
    tabel, view of ander object weghalen, `DROP CONSTRAINT`/`DROP INDEX`, `RENAME`, `ALTER [COLUMN] … TYPE`,
    `SET NOT NULL`, `DROP DEFAULT` en een nieuwe `NOT NULL`-kolom zonder `DEFAULT` (ook zonder het woord `COLUMN`). Is de stap de bewuste
    contract-stap, zet dan in het migratiebestand naast `id`, `name` en `sql` een veld `contract` met de reden,
    bijvoorbeeld `contract: 'kolom title sinds 0.37.2 niet meer gebruikt (migratie 36 voegde name toe)'`. De lader
    gebruikt dat veld niet; het is er voor de test en de review. Migraties 1 tot en met 35 vallen buiten de test.

## 4. Regels voor parallel werken

1. Hoogstens drie codethreads tegelijk, elk in een eigen module uit §1. De opdracht aan een thread noemt de map(pen)
   die hij mag raken.
2. Raakt een taak een kernbestand uit §2 of een tweede module, dan stemt de thread dat af via de coördinator en
   houdt hij die wijziging zo klein mogelijk (een regel in een lijst, geen herschikking).
3. Bestanden verplaatsen, hernoemen of herschikken gebeurt in een eigen PR zonder andere wijzigingen, en alleen als
   geen andere thread in die map werkt.
4. Rebase op `main` vóór het openen van de PR en nog eens vlak voor de merge.
5. Elke PR voegt alleen eigen bestanden toe waar dat kan: een eigen fragment in `changes/`, een eigen
   migratiebestand, een eigen testbestand. Versienummer en `app/CHANGELOG.md` raakt niemand aan.
