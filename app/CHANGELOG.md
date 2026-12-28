# Changelog

## 1.9.2 — 2026-12-28 — Reizen en fotobibliotheek hersteld

- De reizenlijst toont hoeveel plaatsen bezet zijn en zegt *Volgeboekt* zodra een reis vol zit. Vanuit een reis ga je direct naar de aanmeldingen.
- In de fotokiezer kun je verder bladeren met *Toon meer*, en je zoekt ook op land. De fotobibliotheek heeft een filter op land.
- Een foto die nog ergens op de site staat, kan niet meer per ongeluk weg. Je ziet waar hij wordt gebruikt.
- Een gekopieerde reis neemt de statustekst en *gegarandeerd vertrek* niet meer mee.

- Reizen: een prijs die niet te lezen is, houdt het opslaan tegen in plaats van stil de oude prijs te laten staan.
- Reizen en reisleiders: heeft een collega het record intussen gewijzigd, dan volgt een melding in plaats van dat zijn
  werk wordt overschreven (tekst, foto's en galerij).
- Reizen: een vertrekdatum of aanbieding met een onmogelijk jaartal wordt geweigerd.
- Fotobibliotheek: een te kleine of te grote foto wordt meteen geweigerd met de reden, de andere gekozen foto's gaan
  gewoon door; een mislukte foto blijft staan.
- Fotobibliotheek: 60 foto's per minuut uploaden, zodat een hele galerij in één keer kan; grote foto's vragen minder
  geheugen en de lijst stopt met verversen als je het scherm verlaat.
- Website: het blok *Reizen* blijft werken als een reistype of land een ander adres krijgt of wordt samengevoegd.
- API: ongeldige tekens in een zoekopdracht of filter geven een nette melding in plaats van een serverfout.

## 1.9.1 — 2026-12-28 — Mails en infobrief hersteld

- Mails zijn nu overal Nederlands: geen "Hello!" meer en geen Engelse zin onder de knop.
- Een infobrief gaat niet meer op *Verzonden* als er geen mailserver is ingesteld.
- Een infobrief kan tot 60 dagen na vertrek, bijvoorbeeld voor foto's of een evaluatie.
- Bij het uitnodigen van een gebruiker meldt het scherm of er echt een mail is verstuurd.

- Infobrief: versturen en opnieuw proberen geven een melding zonder mailserver; valt de instelling tijdens een mailing weg,
  dan staan de resterende mails op *Mislukt* en kunnen ze later alsnog weg.
- Tekst van een bezoeker (naam, onderwerp, bericht) wordt in een mail nooit als opmaak gelezen en staat zonder backslashes
  in het onderwerp en in de tekstversie.
- De tekstversie van de infobrief heeft witregels, lijsten en het adres achter elke link.
- Het openbare aanmeldformulier weigert een webadres in een naamveld, zodat niemand via ons eigen reclame kan mailen.
- Auditlog: een regel krijgt de tijd van de applicatie, zodat de import een wijziging in het CRM altijd herkent.
- De standaardteksten van het mailsjabloon staan in `lang/nl.json`; een test rendert elke mail en faalt op Engels.

## 1.9.0 — 2026-12-28 — CRM blijft compleet in een tabblad dat tijdens een update openstaat

- De bestanden van eerdere releases van het nieuwe CRM blijven 14 dagen beschikbaar. Een onderdeel dat pas later laadt,
  zoals de teksteditor, blijft daardoor werken in een tabblad van vóór de update.
- Het scherm *Geen toegang* verversen blijft in het nieuwe CRM.

## 1.8.9 — 2026-12-28 — CRM blijft werken na een update en bij een verlopen sessie, plus voorbeeld van een concept

- Pagina's en Blog: met *Voorbeeld* zie je een concept op de site voordat je publiceert, en *Bekijk op de site* opent de gepubliceerde versie.
- Was je te lang weg, dan vraagt het CRM in hetzelfde scherm om opnieuw in te loggen. Wat je had getypt blijft staan.
- Na een update van het CRM geen leeg scherm meer, en bij een storing een melding met *Opnieuw proberen*.
- Een adres dat niet bestaat zegt dat nu, en foutmeldingen zijn in het Nederlands met de juiste wachttijd.
- Instellingen: getypte waarden gaan niet meer ongevraagd weg als je een andere sectie opent, en de aantallen bij Bewaartermijnen zijn altijd vers voordat je opschoont.
- Een half ingevulde datum wordt niet meer stil als leeg opgeslagen, en Enter in het zoekveld van landen of tags kiest in plaats van op te slaan.
- De versie van een pagina of bericht van vóór de eerste publicatie blijft altijd in de lijst met versies staan.

Audit 28-12-2026, tweede deel van de CRM-schermen (H10, M13 t/m M17, M44, L16, L17, L20, L22 t/m L26, L28 t/m L33):

- **Service worker** (`frontend/public/sw.js`, versie 2): eerst het netwerk, de bewaarde schil alleen zonder verbinding,
  bij een 5xx of na 4 seconden wachten. Een schil wordt pas bewaard als al zijn bestanden er zijn, en met de
  beveiligingskoppen van de server.
- **Verlopen sessie**: een 401 opent een inlogvenster over het scherm (`SessionDialog`, `relogin.ts`); daarna gaat het
  verzoek opnieuw. Uitloggen vraagt eerst bij niet-opgeslagen werk en werkt ook met een verlopen sessie.
- **Fouten**: een scherm voor een mislukte navigatie en voor een onbekend adres, een ontbrekend CSS-bestand van een oude
  release laadt de pagina opnieuw, meldingen (toasts) ook buiten het CRM, Nederlandse teksten per status.
- **Voorbeeld**: `POST /api/paginas/{id}/voorbeeld` en `/api/blog/{id}/voorbeeld` (recht `content`) geven een adres
  `/voorbeeld/<token>/` dat een half uur werkt; de site haalt het concept op via `GET /api/public/voorbeeld/{token}` en
  toont het met `noindex`, `no-store` en zonder statistieken.
- **Instellingen en lijsten**: vraag bij niet-opgeslagen waarden, een nieuwe waarde van een geheim gaat voor *wissen*,
  verse status van captcha en bewaartermijnen, terug naar de laatste bestaande pagina na verwijderen, een zoekantwoord
  dat te laat komt telt niet mee, geen link naar deelnemers voor wie alleen eigen reizen ziet.

## 1.8.8 — 2026-12-28 — Oude CRM-ingang dicht voor wie er niet meer hoort

- Draait het nieuwe CRM, dan is van het oude CRM alleen Beheer nog open (updates en back-ups), en alleen voor beheerders. Blokkeer je een beheerder in het nieuwe CRM, dan komt die binnen een minuut ook in het oude deel niet meer binnen.

- M43: met `PUBLIC_API_URL` laat `crm/new-stack-access.js` alleen inloggen, tweestaps, wachtwoord en `/app/beheer/` door (hoofdletters in het adres maken niet uit); elk ander pad geeft 404.
- `POST /api/public/beheerder-actief` (alleen met het site-token) zegt of een adres van een actieve beheerder is; een geweigerde sessie wordt beëindigd en staat in het auditlog.

## 1.8.7 — 2026-12-28 — Bewaartermijnen, samenvoegen en toestemmingen van deelnemers

- De bewaartermijnen voor deelnemers, aanmeldingen en reizigersaccounts werken nu echt: elke nacht wist de app wat over de termijn is. Onder Instellingen > Bewaartermijnen zie je vooraf hoeveel dat is.
- Een deelnemer wissen verwijdert ook het reizigersaccount en de toelichtingen bij betalingen. Een lopende aanmelding wordt geannuleerd, zodat de plaats vrijkomt.
- De inzage-export bevat nu ook de betalingen en het reizigersaccount.
- Verschillen twee deelnemers bij het samenvoegen in paspoort of gezondheid, dan kies je zelf wat blijft. Het scherm waarschuwt als beiden op dezelfde reis staan.
- Een toestemming die een deelnemer later geeft, bijvoorbeeld telefonisch, kun je vastleggen onder Toestemmingen.
- Een ouder krijgt de infobrief alleen nog als de deelnemer bij vertrek jonger is dan 16.
- Deelnemerslijsten van lange reizen blijven staan tot na de terugkomst, en kantoor vindt oudere reizen onder Eerdere reizen.

- H13: bewaarregels `persons_special`, `persons_inactive`, `persons_erased`, `bookings_cancelled`, `bookings_expired` en `traveller_accounts`. `RecordPurger` doet elk record in een eigen transactie en controleert de termijn opnieuw onder het slot; `RetentionPartlyFailed` bewaart het aantal en markeert de ronde als mislukt.
- M18, L34: listeners op `PersonErased` in Payments en Traveller; lopende aanmeldingen worden geannuleerd en bezette plaatsen worden op één plek geteld.
- M19: bladen Betalingen en Reizigersaccount in de inzage-export.
- M20: het ouderblok vervalt bij een nieuwe aanmelding vanaf 16; lijst en infobrief kijken naar de leeftijd op de vertrekdatum.
- M21, M22, L38: de samenvoegroute geeft per blok `differs` en `consent_ended` en de gedeelde reizen; een verschil zonder keuze of zonder recht geeft 422, een document gaat als geheel mee en een ingetrokken toestemming komt nooit terug.
- M23, L35: een blok dat niet te openen is, houdt geen aanmelding meer tegen, geeft in het CRM een duidelijke melding (409) en laat `vault:rotate` de rest afmaken met een lijst en foutcode.
- L36: `POST /api/deelnemers/{id}/toestemmingen` (migratie 0231).
- L37: `/api/deelnemerslijsten` telt vanaf de terugkomst en kent `eerder=1`.

## 1.8.6 — 2026-12-28 — Bewaking die een storing echt meldt

- De alarmmail van de bewaking gaat direct weg, ook als de wachtrij stilstaat. Lukt het
  verzenden niet, dan volgt de volgende ronde een nieuwe poging.
- Nieuwe controles in Beheer > Systeem: de back-up en de hersteltest van het nieuwe CRM, en de sleutel van de kluis.
- Een melding zakt weer van Probleem naar Waarschuwing als het minder erg is, zodat de heartbeat weer wordt aangeroepen.
- Beheer > Systeem waarschuwt als de bewaking zelf stilstaat en heeft een knop *Testmelding*. Onderaan staan links naar
  de schermen die alleen het oude beheer heeft: updates, back-ups, Google Drive en hersteltest.
- De livegang-controle kijkt nu ook naar mailserver, bewaking, meldadres, heartbeat en betalingen.
- Een webhook- of heartbeatadres dat geen volledig https-adres is, wordt bij het opslaan geweigerd.
- Een afgebroken opschoonronde telt niet meer als gelukt, en een geplande taak start na een harde stop van de server
  weer binnen tien minuten tot twee uur in plaats van na een dag.
- Na de overstap roept alleen het nieuwe CRM het heartbeatadres aan, zodat uitval daarvan opvalt.

## 1.8.5 — 2026-12-28 — Import van de oude site is veilig te herhalen

- Een reis mag online staan zonder reisleider; de site toont dan "reisleider volgt". Bij de import komen zulke reizen gewoon in het aanbod.
- De import van de oude site neemt gewijzigde prijzen, data en teksten mee, maar laat staan wat in het nieuwe CRM is aangepast en noemt wat daar verschilt. Wat in het CRM is verwijderd komt niet terug.
- YouTube-video's in pagina's en berichten en de volledige tekst van reisleiders komen mee.
- Gebruikers en instellingen opnieuw overzetten draait geen keuzes in het nieuwe CRM meer terug.

- Migratie 0240: `trips_published_has_guide` vervalt (hoogstens één reisleider). Migratie 0241: `import_records` met per
  oude rij de rij hier, een hash per veld en het moment van schrijven.
- `ImportLedger` beslist per rij: nieuw, bijwerken, bestaat al, aangepast in CRM, alleen gekoppeld of verwijderd in CRM.
- Een wijziging in het CRM tijdens de import gaat niet verloren, een onleesbare pagina haalt niets weg bij bestaande rijen,
  samengevoegde reistypes en landen worden gevolgd en FAQ-vragen worden herkend aan hun tekst.
- `avanta:import-wordpress`: elke run leest de site opnieuw (`--cache` alleen op verzoek), leesfouten tellen als mislukt,
  een onvolledige run geeft een foutcode en de lock verdwijnt vanzelf als een run wordt afgebroken.
- `avanta:import-node-accounts`: een instelling die hier is gekozen blijft staan en wordt met naam gemeld; een ontbrekend
  reisleiderprofiel wordt bij een gewone herhaling gekoppeld; `--overwrite` heft geen blokkade op en wist geen 2FA van hier.
- Site: bij een herstart wacht de server hoogstens twee seconden op mails die nog onderweg zijn.

## 1.8.4 — 2026-12-28 — Aanmeldingen en betalingen hersteld

- Een aanmelding op een reis zonder prijs of aanbetaling is weer te openen.
- De bevestigingsmail noemt nu hetzelfde bedrag voor de aanbetaling als de betaalpagina, met boekingskosten en SGR.
- Een bedrag als -12.50 wordt goed gelezen, en een onduidelijk bedrag wordt geweigerd in plaats van gegokt.
- Aanmeldingen en Betalingen hebben een filter op reis.
- Betalingen heeft een weergave *Geannuleerd met betaling*; wordt er na een annulering nog betaald, dan krijgt kantoor bericht.
- Het overzicht toont tegels voor te late betalingen en geannuleerde aanmeldingen met een betaling.

- `price_cents` en `deposit_cents` van een aanmelding mogen leeg zijn; nieuw veld `deposit_required_cents`.
- Eén regel voor de eerste betaling (`BookingCharge::depositRequired`), gebruikt door mail, aanmelding en betalingen. Zonder
  reissom of aanbetaling bij de reis vraagt het CRM nooit alleen om de kosten. Ook de bevestigingsmail van de oude app is gelijkgetrokken.
- Onbeantwoorde ja/nee-vragen bij handmatig aanmelden geven een veldfout in plaats van "nee".
- Een al betaalde aanmelding schuift bij het bevestigen meteen door naar aanbetaald of betaald.
- Een automatische herinnering gaat niet uit zolang betaalstand en status elkaar tegenspreken; de dagelijkse taak telt ze.
- Een dubbele verzending op een net vol geraakte reis geeft de bestaande aanmelding terug in plaats van "vol".
- Betaalpagina: de term *totaalbedrag* waar alles ineens wordt betaald, geen reis of bedrag bij een geannuleerde aanmelding,
  en geen dankwoord bij een betaling die niet is afgerond.
- Betalingen: geannuleerde aanmeldingen tellen niet mee in het openstaande bedrag; geanonimiseerde staan alleen nog
  in *Alle aanmeldingen*, zonder naam.
- Nieuw: `GET /api/aanmeldingen/vertrekken` en `GET /api/betalingen/vertrekken` voor het filter op reis.
- Betalingen: is de reissom onbekend, dan zeggen het paneel en de betaalpagina dat, en een nieuwe actie wist de foutmelding
  van de vorige.

## 1.8.3 — 2026-12-28 — Doorverwijzingen, volle reizen en verlopen aanbiedingen kloppen op de site

- Is de einddatum van een aanbieding voorbij, dan geldt vanzelf weer de oude prijs, op de site en bij het aanmelden.
- Een reis zonder vrije plaatsen staat op de site meteen als volgeboekt.
- Een concept of offline reis, pagina of bericht maakt de doorverwijzing van een zichtbare pagina niet meer stuk.
- Een doorverwijzing die nooit kan werken of in een kring loopt wordt geweigerd.

- `RedirectRegistry::recordMove` weet of de inhoud zichtbaar was en is: onzichtbare inhoud overschrijft of verwijdert geen
  doorverwijzing van een ander, en vult hoogstens een leeg oud adres.
- `SitePath`: oud en nieuw adres worden opgeslagen in de schrijfwijze die de site opvraagt; `/`, `/app/`, `/api/`, het eigen
  domein, een ontbrekende slash en een querystring tellen mee bij de controle op een lus.
- Publieke API: een paginapad dat niet kan bestaan geeft 404 (was 422), `fully_booked` telt aanmeldingen mee, en
  antwoorden met vrije waarden komen niet meer in de cache. `avanta:prune-cache` ruimt elk uur verlopen regels op.
- `CurrentPrice` / `withCurrentPrice`: de prijs van vandaag, gelijk in beide stacks.
- Een kopie van een reis neemt een aanbieding met einddatum niet mee: de kopie krijgt de gewone prijs (beide stacks).
- Aanmelden via de API: 10 pogingen per 10 minuten (was 5); een captchastoring heeft de code `captcha_unavailable`.

## 1.8.2 — 2026-12-28 — Back-ups terugzetten, kluissleutel en updates op de server

- De nieuwe stack krijgt op de server een eigen hoofdsleutel voor gevoelige gegevens (`vault_master_key`); zonder die
  sleutel mislukten aanmelden en deelnemers met een fout 500. Zet hem in de wachtwoordkluis.
- Een back-up van vóór een nieuwe tabel is weer terug te zetten, in beide databases; dat gaat in één transactie.
- Vóór een update komt er ook een back-up van de database van het nieuwe CRM. Een onderbroken update wordt de volgende keer
  alsnog geïnstalleerd in plaats van als geslaagd gezien.
- Mail die door een storing niet weg kan, gaat na 1, 10 en 30 minuten opnieuw.
- Een scanner op de publieke site blokkeert de aanmeldingen van andere bezoekers niet meer; elke bezoeker heeft een eigen
  limiet.
- Het logboek van de webserver bevat alleen ingekorte IP-adressen en geen betaallinks, en containerlogs hebben een maximum.
- Back-ups worden opgeruimd vóór de nieuwe wordt gemaakt, en onveranderde foto's nemen geen extra ruimte in.
- Een ontbrekend bestand van een andere release blijft niet meer een jaar in de browser bewaard.

## 1.8.1 — 2026-12-28 — Inloggen, gebruikers en reizigersaccount hersteld

- Het reizigersaccount werkt weer na het inloggen. Mijn reizen toont nu wat er echt betaald is en wat nog open staat.
- Verloopt de sessie van een reiziger, dan komt het inlogscherm en gaat de reiziger daarna terug naar dezelfde pagina.
- Een beheerder kan het e-mailadres van een gebruiker wijzigen. De gebruiker wordt overal uitgelogd en het oude adres krijgt een melding.
- Een uitnodiging of een link voor een nieuw wachtwoord werkt ook als er in dezelfde browser al iemand is ingelogd.
- In het auditlog kun je zoeken op de Nederlandse omschrijving van een actie.

- H1: `RequireTraveller` verandert de standaardguard niet meer; `sessions.user_id` kreeg de id van het reizigersaccount en dat gaf een 500. Test met sessies in de database.
- M57: `PaymentPositions` geeft de berekende stand per aanmelding aan andere domeinen; `/api/reiziger/reizen` geeft `total_cents`, `paid_cents` en `balance_cents`.
- M56, L78: een 401 in het account gaat naar het inlogscherm met terugpad; de code voor gevoelige acties wordt opnieuw gevraagd zodra de tijd om is.
- M40: `/inloggen` stuurt een ingelogde gebruiker door; de API antwoordt met 409 in JSON in plaats van een doorverwijzing.
- M41: uitnodigingen in een eigen tabel `invite_tokens` (migratie 0230), zodat een herstellink niet 72 uur als uitnodiging werkt; een account in gebruik kan geen uitnodiging meer accepteren.
- M42: één afwijkend e-mailadres laat de gebruikerslijst en de sessie niet meer mislukken; nieuwe adressen hebben een domein met een punt nodig.
- M45, L58, L79: limieten tellen IPv6 per /64 (`LimitKey`), het reizigersaccount telt per account, en een lijst als e-mailadres geeft geen serverfout.
- L54 tot en met L57: gelijke rekentijd bij een onbekend adres, een wachtende tweestapslogin vervalt na tien minuten of een nieuw wachtwoord, blokkades en getoonde herstelcodes staan in het auditlog, en een bevestigd tweestapsgeheim wordt niet meer getoond of vervangen.
- L59 tot en met L62: zoeken op omschrijving in het auditlog, knop naar het overzicht bij Geen toegang, foutmeldingen bij het instellen van tweestapsverificatie, e-mailadres van een gebruiker wijzigen.

## 1.8.0 — 2026-12-28 — Releases werken weer

- `release.yml` stopte sinds 1.6.8 op de image-scan, omdat de laag met Alpine-updates uit de buildcache kwam. Die laag
  krijgt nu een datum (`APK_REFRESH`) en wordt opnieuw gebouwd; op de server gebeurt dat wekelijks (`install.sh`).
- `tools/release-tags.js` maakt de tag en GitHub Release voor elke versie die er nog geen heeft, ook voor versies uit een
  mislukte run en bij meerdere fragmenten in één run.
- CI: mislukt de voorbereidende job `changes`, dan draaien de tests juist wel (eerder: overgeslagen en groen). Een
  wijziging in de lijst met servertaken start ook de backendtests.
- Design-controle: een foutpagina (HTTP 4xx/5xx) of een inlogformulier dat niet werkt telt als ernst hoog.
- De hook tegen pushen naar main ontleedt het commando in plaats van de tekst te doorzoeken, en `session-start.sh` zet de
  pre-push-controle aan.
- `ops/docker-compose.yml`: alleen de API vult een nieuw mediavolume; bij een nieuwe installatie kon het volume anders van
  root zijn en was uploaden onmogelijk.

## 1.7.9 — 2026-12-28 — Blog, pagina's en teksteditor verliezen geen tekst, foto's of tabellen meer

- De teksteditor bewaart nu ook foto's, tabellen, kleine koppen en bijschriften van teksten van de oude site. Nieuw in de balk: Kleine kop, Lijn, Tabel en (bij reizen, pagina's, blog, reistypes, reisleiders en FAQ) Foto.
- Getypte tekst in een pagina of blogbericht blijft staan als je ondertussen kenmerken of het adres opslaat of iets online of offline zet. Bij Concept weggooien en bij een versie terugzetten over een concept komt eerst een vraag.
- Een link als www.voorbeeld.nl of een e-mailadres wordt vanzelf een werkende link; iets wat geen adres is geeft een melding.
- Een ingepland bericht met een leeggemaakte datum komt bij Publiceren meteen online.
- De homepage met het blok Zoekbalk is weer te openen in het CRM.

- `RichTextEditor`: schema gelijk aan `HtmlSanitizer::ALLOWED` (TipTap-extensies image, table, subscript en superscript 3.35.2, eigen `figure`/`figcaption`), bewaakt door `rich-text-schema.test.ts`. Tabellen en figuren houden hun oude opbouw (`rich-text-html.ts`). Geplakte foto's van andere sites vervallen. `injectCSS: false` met eigen regels, omdat de CSP de stijl van TipTap weigerde (harde spaties in de opslag).
- `HtmlSanitizer`: een PCRE-fout wist de tekst niet meer; het patroon voor lege alinea's loopt niet meer vast op veel harde spaties.
- Blokken: `StoredBlocks` geeft `data` en `style` altijd als object en hernoemt een FAQ-categorie mee in pagina's, berichten, concepten en versies. Fouten bij foto's staan bij het juiste veld; een verdwenen foto schuift de foto's van andere dia's niet meer op.
- Eerste publicatie van een geïmporteerde pagina of bericht bewaart de oude inhoud als versie 0 ("Zoals geïmporteerd van de oude site").
- `PostPanel`/`PagePanel`: acties buiten het formulier verversen alleen de gegevens zolang er niet-opgeslagen tekst is, met behoud van `draft_version` (een conflict blijft een conflict). `DraftDialog` vraagt bij weggooien, vervangen en verwijderen. `PostTermPanel`: een foto kiezen laat getypte tekst staan.
- `BlockEditor`: een blok met een fout in een herhaalde rij klapt open.
- Een verwijderd record geeft 404 met "Dit bestaat niet (meer)."; ontbrekende Nederlandse veldnamen in meldingen toegevoegd.
- Blogoverzicht: de samenvatting komt uit de eerste tekst van de blokken.
- `vite preview` (e2e) stuurt dezelfde beveiligingskoppen als nginx.

## 1.7.8 — 2026-12-28 — Publieke site beter bestand tegen storingen en verkeerde adressen

- Een reis zonder reisleider toont op de site "Reisleider: volgt nog".
- Een aanmelding met een foutje telt niet meer mee voor de limiet, en bij de limiet blijven de ingevulde gegevens staan.
- Een adres met hoofdletters (`/Over-Ons/`) komt op de goede pagina uit.
- Video's in pagina's en blogberichten laden pas na een klik; de video op de homepage blijft meteen laden.

- Met de API-bron wachten alleen pagina's op de API. Bestanden, foto's en het CRM werken door als de API weg is, `robots.txt`
  en `security.txt` vallen terug op Beheer. Na een mislukte poging volgt 15 seconden geen nieuwe; de 503-pagina heeft `Retry-After`.
- Niet-gevonden adressen tellen met de API-bron in de 404-lijst van het nieuwe CRM (`POST /niet-gevonden`).
- Een adres dat de API afkeurt (422) is een 404 in plaats van een storing. Een onbekende tag of categorie volgt eerst de
  doorverwijzing en gaat anders tijdelijk (302) naar het blog.
- Formulieren: alleen geldige inzendingen tellen voor de limiet (aanmelden 10, contact 5 per 10 minuten), met een ruimere
  grens voor alle pogingen (de API zelf staat voor aanmelden nog op 5, dat gaat met de volgende wijziging mee); bij 429 blijft het formulier ingevuld. Een technische melding van de API komt niet meer op de pagina.
- Een kapot adres of te groot formulier geeft een 4xx-pagina zonder foutregel in het logboek.
- Datums van berichten volgen de Nederlandse dag, ook als de server op UTC draait.
- Google Analytics laadt niet meer op Mijn Avanta en online betalen (het adres kan een betaaltoken bevatten).
- Bij SIGTERM maakt de app lopende verzoeken af en schrijft hij tellers en logboek weg.
- Zoekpagina: het zoekveld heeft een eigen id, los van het zoekvenster in de kop.
- AVG-documenten: de homepagevideo laadt meteen, andere video's na een klik.

## 1.7.7 — 2026-12-28 — PHP-pakket bijgewerkt

`nesbot/carbon` in `backend/composer.lock` van 3.15.2 naar 3.17.0 (twee adviezen, ernst middel en laag). De verplichte
CI-job `backend` faalt voortaan alleen op adviezen met ernst hoog of kritiek; `security.yml` blijft op elke ernst falen.

## 1.7.6 — 2026-12-25 — Doorlichting van de nieuwe schermen

- Sluit je een scherm met wijzigingen die nog niet zijn opgeslagen, dan vraagt het nieuwe CRM eerst of je dat zeker weet.
- Een testmail van een infobrief gaat nu ook uit als je net iets hebt gewijzigd.
- Tekst die je bij een foto typt terwijl die nog wordt verwerkt, blijft staan.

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

## 1.7.5 — 2026-12-25 — Doorlichting van serverinrichting en controles

Bevindingen uit de codeaudit van `ops/` en de workflows:

- Een databasequery van het nieuwe CRM stopt na 30 seconden en een vergeten open transactie na 60 seconden, zodat één
  hangend scherm de rest niet blokkeert. Geldt alleen voor webverzoeken, niet voor import, wachtrij en planner.
- De tests van de hulpmiddelen, de regel over andere projecten en de controle van de releasenotes draaien nu bij elke PR,
  ook als die alleen `backend/`, `frontend/`, `ops/` of tekstbestanden raakt.
- Een PR die `claude-review.yml` wijzigt mag geen andere code bevatten: de review slaat zichzelf dan over.
- Kwetsbare pakketten bijgewerkt (`cross-spawn`, `minimatch`, `glob`, `brace-expansion`); `npm audit` is schoon.

## 1.7.4 — 2026-12-25 — Doorlichting van de nieuwe backend

- Excel-bestanden uit het nieuwe CRM hebben overal een vaste kop, een filter en passende kolommen.
- Een reis met aanmeldingen kan niet meer per ongeluk worden verwijderd; haal hem offline.
- Wie zijn aanmelding annuleert terwijl een infobrief wordt verstuurd, krijgt de infobrief niet meer.
- Een verwijderde reis, categorie of tag stuurt bezoekers door in plaats van een foutpagina te tonen.
- Het logboek vertelt bij welke regel, aanmelding of foto een melding hoort.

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

## 1.7.3 — 2026-12-25 — Afhankelijkheden bijgewerkt na nieuwe beveiligingsmeldingen

Lockbestanden bijgewerkt zodat `npm audit` (`app/`) en `composer audit` (`backend/`) weer schoon zijn en de imagescan
slaagt: in `app/` de keten `domutils` (4.1.2), `css-what` en `css-select` rond `node-html-parser`; in `backend/`
`openspout/openspout` (5.18.1), `spomky-labs/pki-framework` (1.7.0) en `league/commonmark` (2.11.5). Geen wijziging in
gedrag of in `package.json` en `composer.json`.

## 1.7.2 — 2026-12-17 — Meer ruimte tussen de blokken in het CRM

- Op alle CRM-schermen staat nu overal dezelfde, ruimere afstand tussen titel, zoekbalk, filterknoppen en lijst.

Eén verticale afstand `--av-block-gap` (1,25rem) tussen de blokken van een scherm, centraal ingesteld in `SplitView` en `PageContainer` (`> * + *`, dialogen uitgezonderd); valt samen met de onderrand van `PageHeader` en `FilterBar`.

## 1.7.1 — 2026-12-17 — Marges en uitlijning in het CRM

- Overzicht, Instellingen, Livegang-controle, Servertaken, Deelnemerslijsten en Zoeken hebben nu dezelfde ruimte rondom de inhoud als de andere schermen; niets plakt meer tegen het menu.
- Op het Overzicht past de tabel met komende vertrekken weer zonder zijwaarts scrollen.
- Op mobiel blijft de naam van het huidige scherm in de kop volledig leesbaar; het zoekveld krimpt mee.

Nieuwe component `PageContainer` (padding gelijk aan de lijst van `SplitView`) rond de schermen zonder `SplitView`; kolomverhouding van het Overzicht aangepast naar 7:3 met een minimum van 16rem voor recente activiteit.
Kruimelpad op mobiel krijgt `flex: 0 0 auto` (max 45%) zodat het zoekveld krimpt.

## 1.7.0 — 2026-12-17 — Inloggen blijft behouden op de testomgeving

- Na het inloggen op de testomgeving blijf je ingelogd (voorheen werd je direct weer naar het inlogscherm gestuurd).

`config/sanctum.php`: de host van `APP_URL` is altijd een stateful domein, ook als `SANCTUM_STATEFUL_DOMAINS` niet is gezet. Zonder dat startte de API geen sessie voor de SPA en gaf `/api/me` 401 na een geslaagde login. Test: `SanctumStatefulTest`.

## 1.6.9 — 2026-12-17 — Na inloggen naar het CRM-overzicht

- Na het inloggen op /inloggen kom je op het CRM-overzicht in plaats van op een lege startpagina.

`LoginView` gebruikt `/app` als terugval van `safeRedirect` wanneer er geen geldig `?terug=` is; voorheen `/` (de placeholder `StartView`).

## 1.6.8 — 2026-12-17 — Backend-dependencies bijgewerkt (beveiligingsadvies)

`backend/composer.lock` bijgewerkt (guzzle en symfony/*, met afhankelijkheden) zodat `composer audit --no-dev --locked` geen advisories meer meldt; `composer.json` ongewijzigd.

## 1.6.7 — 2026-12-12 — Reizigersaccount op de testomgeving in de nieuwe applicatie

- Het account voor reizigers (inloggen, registreren, Mijn reizen) wordt op de testomgeving door de nieuwe applicatie getoond.

De schermen van het reizigersaccount (`/account`, `/account/inloggen`, `registreren`, `bevestigen`, `wachtwoord-vergeten`, `wachtwoord-herstellen`, `reizen` en `gegevens`, ook met een slash aan het eind) gaan naar de SPA in `spa-paths.conf`, met controles in de smoke-test; de overige paden onder `/account/` blijven bij de bestaande app.

## 1.6.6 — 2026-12-12 — Reizigersaccount in het nieuwe CRM-stack

- Reizigers kunnen een account maken, hun adres bevestigen, inloggen en hun aanmeldingen zien onder Mijn reizen. Hun gegevens halen ze op als Excel-bestand na een code per e-mail; het wachtwoord wijzigen kan daar ook.

Nieuwe stack: `/api/reiziger` met een eigen sessie (cookie `avanta_reiziger`), tabellen `customer_accounts`, `customer_sessions` en `customer_tokens` (migratie 0150), schermen onder `/account`. Tokens in e-maillinks staan na de `#` en gaan niet naar de server of naar Analytics. Registreren geeft voor elk adres hetzelfde antwoord, met limieten per adres en een algemeen plafond.

Het bevestigen en herstellen van een reizigersaccount heeft een ruimere limiet per adres (60 per 15 minuten), en de aanvraag van een herstellink geeft sneller en voor elk adres even snel antwoord.

## 1.6.5 — 2026-12-12 — Servertaak voor de overstap van de testomgeving en alle klare schermen naar de SPA

- Servertaak `004-testomgeving-overstappen` (in beide lijsten van Beheer > Servertaken): WordPress-import in de nieuwe
  database, gebruikers en instellingen uit het oude CRM overzetten (droogloop eerst) en de publieke site op de API zetten,
  met terugval van `.env` bij een mislukte controle.
- `ops/web/spa-paths.conf`: alle klare CRM-schermen (aanmeldingen, berichten, betalingen, reizen, FAQ, menu's,
  lijstpagina's, doorverwijzingen, zoeken, infobrief, wachtrij, systeem, logboek, categorieën en tags van de blog) worden
  door de SPA getoond; de rooktest controleert ze.

## 1.6.4 — 2026-12-12 — Gebruikers, wachtwoorden en instellingen overzetten naar het nieuwe CRM

- Nieuw CRM: `avanta:import-node-accounts` zet gebruikers (met hun wachtwoord en tweestapsverificatie) en de opgeslagen
  instellingen van het oude CRM één op één over, met een droogloop (`--dry-run`) en aantallen; besluit in
  `docs/adr/0011` (vervangt 0010 voor gebruikers en instellingen).
- Nieuw CRM: wachtwoorden van het oude CRM (scrypt) werken bij het inloggen en worden daarbij vervangen door een
  bcrypt-hash (`LegacyScrypt`, `LegacyScryptHasher`).
- Oud CRM: `src/crm/export-accounts.js` schrijft het document voor die overzetting (alleen lezen, naar een pipe).

## 1.6.3 — 2026-12-12 — Contact- en aanmeldformulier gaan naar de API

- Publieke site op de API: het contactformulier en het aanmeldformulier sturen hun velden (na de eigen controle) naar
  `POST /api/public/contact` en `/api/public/aanmelden`. De API controleert de captcha, bewaart het bericht of de
  aanmelding en mailt kantoor en de reiziger; de eigen database van de oude stack raakt de site dan niet meer. Een
  afwijzing van de API (veldfouten, volgeboekt, captcha) komt als melding bij de bezoeker, een API die niet bereikbaar is
  als "probeer het later opnieuw". Zonder `PUBLIC_API_URL` verandert er niets.
- De API geeft het id van een reis mee op de detailpagina (`/api/public/reizen/<slug>`; de formulieren sturen het als
  `trip_id`) en de sitesleutel van de captcha bij `/api/public/site` (`captcha_site_key`, leeg als de captcha niet in
  gebruik is), zodat de formulieren de captcha van de nieuwe Beheer gebruiken.

Het versturen van het contact- en aanmeldformulier naar de API heeft een eigen, ruimere wachttijd (20 seconden), zodat een trage controle niet leidt tot een foutmelding bij een aanmelding die toch slaagt.

## 1.6.2 — 2026-12-12 — Doorverwijzingen en 404-logboek in het nieuwe CRM

- Onder Website staat nu Doorverwijzingen: het kantoor beheert de doorverwijzingen van de site en ziet welke adressen bezoekers niet vonden, zodat een oud adres met één klik een doorverwijzing krijgt.

- API: `/api/doorverwijzingen` (lijst, aanmaken, wijzigen, verwijderen; oud adres uniek, nieuw adres een pad of
  https-adres, geen lus) en `/api/niet-gevonden` (logboek, negeren), voor het recht `content`; alles met auditlog.
- `POST /api/public/niet-gevonden` voor de website zelf (alleen met het site-token): telt een adres dat niet gevonden is,
  zonder querystring en met alleen de host van de verwijzende site; hoogstens 5000 adressen.
- Migratie 0050 (`not_found_log`).

## 1.6.1 — 2026-12-12 — Infobrief aan de deelnemers in het nieuwe CRM

- Infobrief opstellen per vertrek, een testmail naar jezelf sturen en de brief in de achtergrond versturen aan deelnemers en (bij minderjarigen) hun ouder of voogd. Mislukte mails kunnen opnieuw, het verzendoverzicht is een Excel-bestand.

Nieuwe stack: `/api/infobrieven` (recht `infobrief`), tabellen `infobrieven` en `infobrief_recipients` (migratie 0110), queue-job `SendInfobriefMail` in het tempo van `infobrief_per_minute`, `infobrief:sweep` elke 5 minuten, scherm Infobrief. Maximaal 1000 aanmeldingen per mailing, adressen worden niet opgeslagen en komen niet in het auditlog of de logs.

## 1.6.0 — 2026-12-12 — Publieke site kan haar inhoud uit de Laravel-API lezen

- Nieuw: `app/src/site/api/` (client van `/api/public` met site-token, bezoekersadres, geheugen van 30 s en bewaard antwoord
  bij een storing, `api-content.js` met dezelfde methoden als `content.js`, foto's met versies voor `srcset`, menu's,
  lijstkoppen, instellingen en doorverwijzingen uit de API). Aan met `PUBLIC_API_URL`; zonder blijft alles zoals het was.
- Bij een API-fout toont de site een foutpagina (503, foutcode) zonder gegevens van de API.
- Foto-adressen onder `/api-media/` zijn toegestaan in blokken; `media/formats.js` kent versies uit de API.
- Compose: geheim `site_token` en `SITE_API_URL` (standaard leeg: uit).
- Bewaard antwoord van de API blijft tot 2 minuten meteen beschikbaar terwijl op de achtergrond een nieuw komt; bij een storing tot 10 minuten.
- API: de foto's van een pagina of bericht bleven niet heel na een cachetreffer (object in de cache, `cache.serializable_classes`); nu een array, met test op de bestandscache.
- API: blogteaser zonder eigen samenvatting volgt de regels van de oude site (197 bytes, " ..."); reizen met dezelfde datum en titel staan op vaste volgorde (slug).

## 1.5.9 — 2026-12-12 — Deelnemerslijsten openen in het nieuwe CRM

- Het scherm Deelnemerslijsten opent nu in het nieuwe CRM.

- `ops/web/spa-paths.conf`: `/app/deelnemerslijsten` (met en zonder slash) naar de SPA; smoke-test uitgebreid.

## 1.5.8 — 2026-12-12 — Overzicht met kengetallen en zoeken in het nieuwe CRM

- Het overzicht toont wat vandaag aandacht vraagt, de komende vertrekken met bezetting en de laatste wijzigingen aan aanmeldingen. Een reisleider ziet zijn eigen vertrekken met het venster voor bijzondere gegevens.
- Zoeken in de kopbalk: één zoekterm over aanmeldingen, deelnemers, reizen, reisleiders, pagina's, blog, vragen en gebruikers, per onderdeel alleen wat de rol mag zien.

Nieuwe stack: `/api/overzicht` met register `DashboardTiles` en `/api/zoeken` met register `SearchSources` (andere domeinen voegen eigen tegels en bronnen toe), scherm Overzicht, zoekveld en resultatenpagina. Leesmethoden in `BookingDirectory`, `PersonDirectory` en `TripDirectory`.

## 1.5.7 — 2026-12-12 — Deelnemerslijsten per vertrek in het nieuwe CRM

- Deelnemerslijsten per vertrek als Excel-bestand, met bijzondere gegevens per categorie. Een reisleider ziet alleen de eigen vertrekken en kan identiteit en gezondheid alleen kiezen in het venster rond het vertrek (instelbaar bij Instellingen > Reisleider).

Nieuwe stack: `/api/deelnemerslijsten` en `/api/deelnemerslijsten/{reis}.xlsx` (recht `export.deelnemers`), scherm Deelnemerslijsten, instellingengroep Reisleider (`guide_window_days_before`/`after`), `BookingDirectory` en `PersonExportReader` als leesingang voor andere domeinen. Exports in het auditlog per categorie, 30 per 10 minuten per gebruiker, maximaal 1000 regels.

## 1.5.6 — 2026-12-12 — Betaalherinneringen en betaalpagina in het nieuwe CRM

- Op de betalingenpagina van een aanmelding staat de knop Herinnering sturen, met de geschiedenis van eerdere herinneringen. Staat Mollie aan, dan bevat de mail een betaallink.
- Optioneel stuurt het systeem elke ochtend zelf herinneringen aan wie te laat is (Instellingen > Betalingen > Herinneringen; standaard uit).
- Reizigers kunnen via de betaallink online betalen op een eigen pagina.

Nieuwe stack: migratie 0090 (`payment_reminders`, geen adres of mailtekst), `PaymentReminders` (verzenden onder de
aanmeldingsvergrendeling, minimale afstand, maximum per termijn), commando `payments:remind` (dagelijks 08:00),
`POST /api/betalingen/{aanmelding}/herinnering`, instellingen `payment_reminder_*`. Het betalingenoverzicht leest
expliciete kolommen in plaats van `bookings.*`. SPA: openbare routes `/betalen/:link` en `/betalen/:link/klaar`;
nginx stuurt alleen de uuid-vorm naar de SPA.

## 1.5.5 — 2026-12-12 — Cache die opruimt, livegang-regel en blok voor aanmelden en betalingen

- Migratie 0030 maakt de cache-tabellen; de compose-stack en `.env.example` gebruiken `database` als cache-store (het file-stuurprogramma ruimt verlopen items niet op).
- Livegang-controle, groep Server: regel Cache, open zolang `CACHE_STORE` op `file` staat.
- `docs/omzetting/migratienummers.md`: blok 0019-0029 is voor contact, aanmelden, betalingen en Mollie.
- Smoke-test: de controles op de oude app falen nu ook bij een mislukte aanvraag.

## 1.5.4 — 2026-12-12 — Publieke lees-API voor pagina's, blog, FAQ en doorverwijzingen

- De openbare lees-API van de nieuwe stack bevat nu ook pagina's, blog, veelgestelde vragen, menu's, koppen van lijstpagina's, de sitemap, zoeken en de doorverwijzingen. De website kan hiermee straks al zijn inhoud uit de nieuwe stack halen.

- `/api/public/paginas?pad=`, `/blog`, `/blog/kenmerken`, `/blog/selectie?slugs=`, `/blog/bericht/{adres}`,
  `/blog/term/{categorie|tag}/{adres}`, `/faq`, `/menus`, `/lijstkoppen`, `/site`, `/sitemap`, `/zoeken?q=`,
  `/doorverwijzing?pad=` en `POST /doorverwijzing/treffer`.
- Alleen gepubliceerde inhoud in de gepubliceerde stand (nooit het concept); een gepland blogbericht blijft verborgen tot
  zijn datum. Instellingen alleen uit een vaste lijst zonder geheimen. Zelfde limiet en cache als het reisaanbod.

## 1.5.3 — 2026-12-12 — WordPress-import neemt de homepage over

`avanta:import-wordpress` importeert nu ook de vaste delen van de homepage van de huidige site: de slider (met de
stilstaande afbeelding van een videodia), de titels van de secties, de inspiratie-dia's en het blok "Voor Avanta
Reizen is geen bestemming te ver". Ze worden de homepageblokken van pagina `/`, gepubliceerd; links met de oude filters
(`trip_destination`) krijgen de slug van het reistype of land. Een homepage met blokken, of een die in het CRM is
beheerd of een concept heeft, blijft ongemoeid tenzij `--update` (en dan nog niet bij beheer in het CRM of een concept).
De stilstaande afbeelding van een video komt van `i.ytimg.com`; dat is de enige plek buiten de site waar de import
een foto ophaalt.

## 1.5.2 — 2026-12-12 — Betalingen in het nieuwe CRM

- In het nieuwe CRM staat het scherm Betalingen: wie nog moet betalen, te laat is of te veel betaalde, met een Excel-bestand van hetzelfde overzicht. Per aanmelding betalingen registreren en bedragen (korting, annulering, overig) toevoegen of weghalen; de status van de aanmelding schuift mee.
- Online betalen met iDEAL via Mollie (standaard uit): elke aanmelding krijgt een vaste, niet te raden betaallink; een geslaagde betaling komt vanzelf bij de aanmelding te staan en de status schuift mee. In het betalingenscherm staat de betaallink met de pogingen.

- Nieuwe stack: domein Payments met tabel `payments` (migratie 0020), `/api/betalingen` (recht `betalingen`, versie-
  controle tegen dubbel verzenden, `.xlsx`-export) en scherm `/app/betalingen`; instellingen Betalingen (termijnen).
- Nieuwe stack 2.B7: tabel `online_payments` (migratie 0021), `MollieClient`, `OnlinePayments`, `PayLink` (HMAC uit de kluis,
  doel `betaallink`), openbare routes `/api/public/betalen/{link}` (pagina, `/start`, `/status`) en `/api/public/betalen/webhook`;
  instellingen `mollie_enabled` en `mollie_api_key` (geheim).

## 1.5.1 — 2026-12-12 — Nummerblokken voor migraties en ADR's, Pagina's en Blog naar de SPA

- In het nieuwe CRM openen Pagina's en Blog nu in de nieuwe omgeving.

- `MigrationConventionsTest`: gaten in de migratienummering mogen; elk nummer is uniek, oplopend en valt in een blok uit `docs/omzetting/migratienummers.md`; `laatste-migratie.txt` noemt het hoogste nummer.
- Nieuw `docs/omzetting/migratienummers.md` met blokken per domein voor migraties en ADR's; regels voor parallel werken in `backend/CLAUDE.md` en de skill `nieuwe-migratie`.
- `ops/web/spa-paths.conf`: `/app/paginas` en `/app/blog` (lijst, uuid en `nieuw`) naar de SPA; `/app/blog/categorieen-en-tags` blijft bij de bestaande app. Smoke-test uitgebreid.

## 1.5.0 — 2026-12-12 — WordPress-import voor de nieuwe stack

Nieuw artisan-commando `avanta:import-wordpress` in de nieuwe stack (`backend/app/Domains/Import`). Het leest de
sitemaps en de pagina's van de huidige WordPress-site en importeert reistypes en landen, reisleiders (met foto's en
galerij), reizen (met prijzen, categorieën, reisleider en galerij), FAQ, de koppen van de lijstpagina's en de
blogcategorieën en -tags, pagina's en blogberichten (met koppeling aan termen, uitgelichte post en publicatiedatum). Oude adressen die een nieuwe slug krijgen, krijgen een 301. Foto's komen in de fotobibliotheek met varianten; HTML gaat door de HTML-schoonmaker en links
naar de oude site worden paden. Veilig te herhalen: rijen worden teruggevonden op hun oude WordPress-id, eerder
geïmporteerde rijen blijven zoals ze zijn (wijzigingen in het CRM blijven staan) tenzij `--update`. Opties:
`--dry-run` (telt en schrijft niets), `--without-photos`, `--site`, `--cache`, `--delay`. Nieuw: `symfony/dom-crawler`
en `symfony/css-selector`.

## 1.4.9 — 2026-12-12 — Berichten via het contactformulier in het nieuwe CRM

- In het nieuwe CRM staat het scherm Berichten: berichten via het contactformulier lezen, afhandelen met een notitie, weer openen en verwijderen.

- Nieuwe stack: domein Contact met tabel `contact_messages` (migratie 0019), `POST /api/public/contact` (limiet,
  honeypot, captcha, melding aan kantoor via de wachtrij) en `/api/berichten` (recht `berichten`) met scherm
  `/app/berichten`; testdata `contact:demo`; `BookingMailText` heet nu `App\Domains\Mail\MailText`.

## 1.4.8 — 2026-12-12 — Publieke lees-API voor het reisaanbod

- De nieuwe stack heeft een openbare lees-API voor de website: reizen, reistypes en landen en reisleiders. Daarmee kan de publieke site straks zijn gegevens uit de nieuwe stack halen in plaats van uit eigen queries.

- `/api/public/reizen` (filters bestemming, type, vertrek, voor, zoek, beschikbaar, nieuw_eerst, limiet),
  `/api/public/reizen/kenmerken` (vertrekdata en aantal nieuwe reizen), `/api/public/reizen/{adres}`,
  `/api/public/reizen/oud/{wordpress-id}`, `/api/public/reistypes?soort=…`, `/api/public/reistypes/{adres}`,
  `/api/public/reisleiders` en `/api/public/reisleiders/{adres of wordpress-id}`.
- Alleen wat online staat; "vandaag" is de datum in Amsterdam. Lijsten zonder de grote teksten. Foto's als alt-tekst,
  bijschrift, afmetingen en een adres per breedte (`MediaCatalog::publicImages`).
- Zonder sessie, limiet 600 per minuut per bezoeker (met het site-token neemt de API het adres van de bezoeker over; een onbekende slug wordt 10 s gecachet), antwoorden een minuut in de cache.
- Volgeboekt volgt voorlopig alleen het vinkje; het tellen van aanmeldingen komt met de aanmeldingen in de nieuwe stack.

## 1.4.7 — 2026-12-12 — Scherm Pagina's met blokkeneditor in de nieuwe stack

- Nieuw scherm Pagina's (Website > Pagina's, recht `content`): pagina's maken onder een andere pagina, de inhoud opbouwen uit blokken, als concept opslaan, publiceren, een oude versie terugzetten, het adres wijzigen (met doorverwijzingen) en online of offline zetten.

- Component `BlockEditor` (met `BlockFieldInput`) in de componentenbibliotheek: tekent de velden van elk bloktype uit
  `GET /api/blokken`, zodat een nieuw bloktype alleen in de backend komt; ook voor het blogscherm.
- `GET /api/blokken` geeft ook de keuzes van de lijstvelden (reistypes, landen, FAQ-categorieën).
- API-contracten `blocks.catalog` en `pages.index`.
- Pictogram `chevronUp`; `TextInput` en `TextArea` accepteren een lege `maxlength`.
- Fix: een inleiding met Windows-regeleinden (`\r\n`) werd geweigerd als onzichtbaar teken.

## 1.4.6 — 2026-12-12 — Pagina's, blog en doorverwijzingen in de API van de nieuwe stack

- De nieuwe stack kan pagina's in blokken, blogberichten en doorverwijzingen opslaan. Een ander adres voor een pagina, blogbericht, reis, reisleider of reistype laat vanzelf een doorverwijzing (301) achter. De schermen volgen.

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

## 1.4.5 — 2026-12-12 — Scherm Blog in de nieuwe stack

- Nieuw scherm Blog (Website > Blog, recht `content`): berichten maken, de inhoud opbouwen uit dezelfde blokken als pagina's, een publicatiedatum kiezen (in de toekomst = ingepland), categorieën, tags en het uitgelichte bericht kiezen, het adres wijzigen (met doorverwijzing), versies terugzetten en online of offline zetten.

- `/api/blog/{id}` geeft ook `term_choices` (alle categorieën en tags), zodat het scherm ze kan aanbieden.
- API-contract `posts.index`.
- `ActionBar`: knoppen lopen op een smal scherm door naar een volgende regel in plaats van buiten beeld te vallen.

## 1.4.4 — 2026-12-12 — Nieuw CRM met kleinere bundel, skelet tijdens laden en een lokale app-schil

- Het nieuwe CRM laadt minder code. Tijdens het laden zie je meteen de vorm van het scherm (menu en kopbalk).
- Na het eerste bezoek bewaart de browser de app-schil zelf. Gegevens bewaart hij nooit.

- SPA: alle Zod-schema's gebruiken `zod/mini` in plaats van de klassieke `zod`. De hoofdbundel gaat van 68,5 naar 51,6 KB
  gzip. `api.request` controleert met `z.safeParse(schema, …)` en accepteert elk Zod-schema (`z.core.$ZodType`).
- `index.html` toont tot Vue start een skelet van de CRM-schil (`src/boot-shell.css`). Dat geldt alleen op `/app`-paden;
  `src/prefetch.ts` zet daarvoor `data-boot` op `<html>`, met een smal menu als de gebruiker dat koos.
- Service worker `public/sw.js` (alleen in de build, `src/service-worker.ts`) bewaart alleen `index.html` en de
  gehashte bestanden onder `/spa-assets/`. Hij bewaart nooit API-antwoorden.
  - Hij antwoordt alleen op paden waarop de SPA echt is geladen. Een volgend bezoek krijgt de bewaarde schil meteen en
    de actuele op de achtergrond (stale-while-revalidate).
  - Laadt de code van een scherm niet meer (oude release), dan laadt de router de pagina één keer opnieuw.
- `ops/web/spa-paths.conf`: `/sw.js` gaat naar de SPA, zonder browsercache. `ops/smoke-test.sh` controleert dat.

## 1.4.3 — 2026-12-12 — Aanmelden via de API van de nieuwe stack

- Nieuwe stack: `POST /api/public/aanmelden` voor het aanmeldformulier van de publieke site (limiet per bezoeker en in
  totaal, honeypot, dezelfde veldregels als handmatig invoeren, captcha als laatste controle) met de melding aan
  kantoor, de bevestiging aan de reiziger en onder 16 aan de ouder of voogd via de wachtrij. Gedeelde veldregels in
  `BookingFormRequest`; bezoekersadres via het gedeelde sitetoken (`VisitorAddress`).

## 1.4.2 — 2026-12-12 — Logboek en bewaking in de nieuwe stack (fase 3.3)

- Beheer > Systeem in het nieuwe CRM: elke 5 minuten controleert de app wachtrij, planner, mail, schijfruimte, fouten en opschonen; een probleem geeft een melding per mail en eventueel webhook, met een knop "Nu controleren".
- Beheer > Logboek: waarschuwingen en fouten van de app, zonder e-mailadressen of sleutels, met filter en zoeken.

- `backend/app/Domains/Monitoring`: logkanaal `app_log` (`DatabaseLogHandler`, schoont de melding op), zes controles,
  `MonitorRunner` met incidenten (`monitor_incidents`), mail, webhook en heartbeat, `monitor:run` elke 5 minuten,
  hartslag van de planner; API `GET /api/systeem`, `POST /api/systeem/bewaking`, `GET /api/logboek` (recht `systeem`).
  Instellingengroep `systeem` (bewaking en bewaartermijn logboek); bewaarregel `app_logs`.
- `backend/app/Support/Net/PublicHttp`: uitgaande aanvragen alleen naar publieke https-adressen, adres vastgezet,
  geen redirects.
- Migratie `0017_create_app_logs_and_monitor_incidents_tables`. Het api-image logt naar `stderr` én het logboek
  (`LOG_CHANNEL=stack`, `LOG_STACK=stderr,app_log`).
- `frontend`: schermen Systeem en Logboek onder Beheer.

## 1.4.1 — 2026-12-12 — Bewaartermijnen en nachtelijke opschoonronde in de nieuwe stack (fase 3.2)

- Instellingen > Bewaartermijnen in het nieuwe CRM: de AVG-termijnen, wat een ronde nu zou opruimen, de laatste rondes en een knop "Nu opschonen".

- `backend/app/Domains/Retention`: `RetentionRule` en `RetentionRules` (domeinen registreren hun regels),
  `RetentionRunner` (cache-lock, aantallen per regel, laatste 100 rondes), `retention:run --if-enabled` elke nacht om
  03:15; regels voor verlopen sessies, verlopen account-links en het auditlog; `Domains/Queue/FailedJobsRule`
  vervangt de losse `queue:prune-failed`. API `GET /api/bewaartermijnen` en `POST /api/bewaartermijnen/opschonen`
  (recht `systeem`, audit). Instellingengroep `bewaartermijnen` met de AVG-termijnen van de huidige app.
- Migratie `0016_create_retention_runs_table`.
- `frontend`: `RetentionPanel` onder Instellingen > Bewaartermijnen.

## 1.4.0 — 2026-12-12 — Nieuw CRM haalt de gegevens van het scherm al op tijdens het laden

- Bij openen of verversen (F5) van een scherm in het nieuwe CRM komen de gegevens eerder binnen. Op een telefoon is verversen ongeveer een kwart sneller.

- SPA: het kleine tweede instappunt (`src/prefetch.ts`, nu `src/api/first-load-prefetch.ts`) start op `/app`-paden
  zonder querystring naast `GET /api/user` ook de eerste GET-verzoeken van het scherm (lijst `SCREEN_DATA`: gebruikers,
  deelnemers, reisleiders, reistypes en landen, auditlog, fotobibliotheek, instellingen, livegang-controle,
  servertaken). Dat gebeurt terwijl de code nog laadt.
- `api.request` neemt een gestart antwoord over voor een GET op precies dat pad: één keer, en binnen 10 seconden na
  het laden van de pagina. Daarna gaat alles weer over het netwerk. De optie `sentRequest` en de aparte sessie-prefetch
  vervallen.
- Een test vergelijkt per scherm de paden in `SCREEN_DATA` met wat de API-client van dat scherm opvraagt.

## 1.3.9 — 2026-12-12 — Aanmelding invoeren in het nieuwe CRM

- Kantoor kan in het nieuwe CRM een aanmelding invoeren die per telefoon, op papier, per mail of persoonlijk binnenkwam, met dezelfde vragen en toestemmingen als het aanmeldformulier.

- Nieuwe stack: zijpaneel *Aanmelding invoeren* (`/app/aanmeldingen/nieuw`) en `GET /api/aanmeldingen/reizen`
  (vertrekken vanaf vandaag met vrije plaatsen); zoeken op kenmerk via de unieke index; testdata-commando's
  `trips:demo` en `bookings:demo` (ook in de e2e-job).

## 1.3.8 — 2026-12-12 — FAQ, menu's, lijstpagina's en blogcategorieën in de nieuwe stack

- In het nieuwe CRM staan nu Veelgestelde vragen (met categorieën), Menu's, Lijstpagina's en Blogcategorieën en tags, onder Website. Het antwoord op een vraag schrijf je met de nieuwe teksteditor.

- Backend: migratie `0015_create_cms_small_tables` (tabellen `faq_categories`, `faqs`, `menu_items` met de vaste menu's
  van de site, `list_headers` met de vijf koppen, `post_terms`) en domein `app/Domains/Cms` met de API
  `/api/faq` (+ `/vragen`, `/categorieen`), `/api/menus`, `/api/lijstpaginas` en `/api/blog/categorieen-en-tags`
  (recht `content`, eigen limiet, auditlog per wijziging). Het FAQ-antwoord gaat altijd door `HtmlSanitizer`;
  menu-adressen alleen als pad op de site of https; submenu alleen onder een bovenste item van het hoofdmenu;
  maxima per lijst zoals in het oude CRM (50 categorieën, 500 vragen, 40 items per menu, 200 termen per soort).
  Foto's van lijstkoppen en termen komen uit de fotobibliotheek (`MediaCatalog`).
- Frontend: schermen `src/views/cms/` (lijst + zijpaneel, zelfde paden als het oude CRM), API-client
  `src/api/cms.ts`, e2e `e2e/cms.spec.ts` als redacteur op 1440 en 375 px met axe. De teksteditor heeft nu
  volledige woorden in de werkbalk (toegankelijke naam gelijk aan de zichtbare tekst).

## 1.3.7 — 2026-12-12 — Nieuw CRM laadt sneller bij openen of verversen

- Het nieuwe CRM opent sneller wanneer je een scherm opent via een adres, een bladwijzer of F5. Het verschil is het grootst op een telefoon.

- SPA: de sessiecontrole `GET /api/user` start al voordat de hoofdbundel er is. `index.html` laadt daarvoor een klein tweede
  instappunt (`src/prefetch.ts`, `src/api/session-prefetch.ts`, alleen op `/app`-paden). `ensureSession` gebruikt
  dat antwoord één keer via de nieuwe optie `sentRequest` van `api.request`.
- Router: `preloadRouteComponents` start de code van het scherm vóór de inlogcontrole, zodat die tegelijk met
  `/api/user` laadt. Zonder dit begon die code pas na het antwoord.
- Build: `index.html` kondigt de CRM-schil met zijn chunks aan als `modulepreload` en zijn CSS als `preload`. De drie
  gewichten van Open Sans worden ook vooraf geladen (`preload`).
- `tools/stack-guards.js`: `fetch(` is behalve in `src/api/http.ts` ook toegestaan in `src/api/session-prefetch.ts`.

## 1.3.6 — 2026-12-12 — Aanmeldingen in de nieuwe stack

- Nieuwe stack, fase 2.B3: aanmeldingen opvragen, zoeken en filteren per status en reis, de status wijzigen volgens
  de vaste overgangen, notities toevoegen en een aanmelding handmatig invoeren (telefonisch, op papier, per mail of
  persoonlijk). Dezelfde controles als het formulier: toestemmingen voor bijzondere gegevens, ouder of voogd onder de
  16, een volle reis en een dubbele aanmelding.
- Scherm *Aanmeldingen* in de nieuwe CRM: zoeken, snelfilter per status, in het zijpaneel de status wijzigen (met
  reden bij annuleren), de kosten en de historie met notities.
- Een reisleider ziet alleen de aanmeldingen van de eigen vertrekken; in Gebruikers koppel je een reisleider aan zijn
  reisleidersprofiel.
- Samenvoegen van deelnemers neemt hun aanmeldingen mee; wissen anonimiseert ze en wordt geweigerd zolang een reis
  nog loopt. De inzage-export krijgt een blad *Aanmeldingen*.

## 1.3.5 — 2026-12-12 — E-mail en wachtrij in de nieuwe stack (fase 3.1)

- Beheer > Instellingen > E-mail in het nieuwe CRM: mailserver (SMTP of Exchange Online-connector), meldingen aan kantoor, bevestiging aan de reiziger, infobrief-tempo en mail-opmaak, met een knop voor een testmail.
- Nieuw scherm Beheer > Wachtrij: hoeveel taken wachten, welke mislukt zijn, en een mislukte taak opnieuw proberen of verwijderen.

- `backend/app/Domains/Mail`: instellingengroep `e-mail` (velden en standaarden als in de huidige app), standaardmailer
  `avanta` (`SettingsTransport`) die de mailserver per bericht uit de instellingen leest, afzender en antwoordadres zet
  en het logo inbedt; altijd TLS 1.2+ met gecontroleerd certificaat (STARTTLS verplicht), alleen naar een openbaar
  adres en verbonden op het gecontroleerde adres (`MailHostGuard` met `Support/Net/PublicAddress`, ook CGNAT en IPv6 met een IPv4-adres erin geweigerd; `MAIL_ALLOW_PRIVATE_HOSTS` voor lokaal). Testmail
  `POST /api/e-mail/testmail`, alleen naar het eigen adres (recht
  `systeem`, 5/min en 30/dag, audit) met Nederlands advies op basis van de SMTP-code. Mail-opmaak in
  `resources/views/mail` (kleur met contrastcontrole, voettekst).
- `backend/app/Domains/Queue`: `GET /api/wachtrij`, opnieuw proberen en verwijderen van mislukte taken (audit), zonder
  payload of e-mailadressen; mislukte taken na 30 dagen gewist (`queue:prune-failed`, dagelijks 03:40).
- Migratie `0013_create_jobs_table` (jobs, job_batches, failed_jobs); `QUEUE_CONNECTION=database` in `ops/` en
  `backend/.env.example`. Test `QueuedMailTest`: elke notificatie loopt via de wachtrij.
- `frontend`: testmail onder Instellingen > E-mail > Mailserver (`TestMailForm`), scherm `views/queue` (Wachtrij).

## 1.3.4 — 2026-12-12 — Servertaken in de nieuwe stack

- Het nieuwe CRM toont onder Beheer de Servertaken: het vaste commando voor de server en welke taken nog open staan; een taak kun je ook met de hand afvinken.
- Op de testomgeving openen het overzicht en de klare schermen (gebruikers, auditlog, fotobibliotheek, reistypes en landen, reisleiders, deelnemers, instellingen) nu het nieuwe CRM; inloggen daarvoor gaat via /inloggen.
- Eerste beheerder van het nieuwe CRM: het vaste servercommando met `nieuw-crm-beheerder <e-mailadres>` aan het eind geeft een tijdelijk wachtwoord (uitleg in Beheer > Servertaken).

- Nieuwe stack (pakket 3.7, deel 3): `Domains/HostTasks`, lijst in `backend/config/host-tasks.php` (test bewaakt
  gelijkheid met `deploy/apps01/servertaken.sh` en de lijst van de huidige app), stand van de host uit
  `host-tasks.json` (`HOST_STATUS_DIR`, alleen lezen; op de testomgeving gekoppeld in
  `deploy/apps01/docker-compose.yml`), `GET /api/beheer/servertaken` en `PATCH /api/beheer/servertaken/{id}`
  (recht `systeem`, audit `host_task.done`/`host_task.reopened`, limiet 60 per uur), contract
  `contracts/host-tasks.index.json`. Regel "Servertaken gedaan" in de livegang-controle.
- Instellingen: interne instelling zonder scherm (`SettingsRegistry::addInternal`, `SettingsService::updateInternal`
  met eigen auditactie).
- SPA: scherm `/app/beheer/servertaken`; skill `/servertaak` en `CLAUDE.md` noemen de tweede lijst.
- Proxy: `/app`, `/app/account` en de klare CRM-schermen van de nieuwe stack gaan naar de SPA (`ops/web/spa-paths.conf`);
  de overige `/app/`-paden, ook `/app/inloggen/`, blijven bij de huidige app. Rooktest uitgebreid.
- `php artisan user:admin-access <e-mail>` (Identity) en servertaak-actie `nieuw-crm-beheerder` in
  `deploy/apps01/servertaken.sh`: nieuwe of bestaande gebruiker wordt beheerder met een gegenereerd tijdelijk
  wachtwoord (alleen in de terminal), geblokkeerd eraf, tweestapsverificatie en sessies uit; audit `user.admin_access`.

## 1.3.3 — 2026-12-12 — Livegang-controle in de nieuwe stack

- Het nieuwe CRM heeft onder Beheer een Livegang-controle: per onderdeel wat nog open staat voor de livegang, met een link naar de plek waar je het regelt.

- Nieuwe stack (pakket 3.7, deel 2): `Domains/GoLive` met `GoLiveChecklist` (regels per domein via
  `callAfterResolving`), `GET /api/beheer/livegang` (recht `systeem`, alleen lezen) en contract
  `contracts/golive.show.json`. Eerste regels: captcha, tweestapsverificatie (verplicht en iedereen met bijzondere
  gegevens heeft het), balk "in ontwikkeling", basisadres en zoekmachines. Mail, bewaking, reisleidervenster, HSTS en
  homepage komen met hun eigen pakket.
- SPA: scherm `/app/beheer/livegang` met per groep een overzicht en statuslabels.

## 1.3.2 — 2026-12-12 — Opgemaakte tekst voor reizen, reisleiders en reistypes in de nieuwe stack

- Reizen, reisleiders en reistypes en landen hebben in de nieuwe stack een veld voor de opgemaakte tekst van hun pagina op de site (koppen, vet, lijsten, links), met dezelfde teksteditor als de FAQ.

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

## 1.3.1 — 2026-12-12 — Vindbaarheid en captcha in de nieuwe stack

- Beheer > Instellingen in het nieuwe CRM heeft nu de groep Vindbaarheid (zoekmachines, titels, robots en sitemap, statistieken) en onder Toegang en beveiliging de captcha op formulieren, met een controle van de geheime sleutel.

- Nieuwe stack (pakket 3.7, deel 1): instellingengroep Vindbaarheid (`Domains/Seo`) met dezelfde velden en
  standaardwaarden als de huidige app; zoekmachines toelaten vraagt het eigen wachtwoord (`confirmOn` op een
  instelling, `password` met `current_password`).
- Captcha (`Domains/Captcha`): sectie in Toegang en beveiliging, `CaptchaVerifier` voor openbare formulieren
  (uitkomsten ok, geen token, mislukt, ander formulier, score te laag, Google onbereikbaar, sleutel fout; laatste 20
  zonder tokens of adressen), `GET /api/beheer/captcha` en `POST /api/beheer/captcha/controleren` (recht `systeem`,
  limiet 10 per 10 minuten). Contract `contracts/captcha.status.json`.
- SPA: wachtwoordvraag in het instellingenscherm, statuspaneel onder de captchasectie, `DataList` met `readonly` voor
  overzichten zonder details.

## 1.3.0 — 2026-12-12 — Scherm Reizen in de nieuwe stack

- Nieuw scherm Reizen onder Reizen: vertrekken per status (komend, voorbij, offline, alle) met zoeken op titel en reiscode, een nieuwe reis, alle gegevens van een vertrek (reistypes en landen, reisleider, prijs, plaatsen), kopfoto, foto in overzichten, galerij, en een reis kopiëren naar een nieuwe vertrekdatum.

- Scherm `/app/reizen` (recht `reizen`, menu Reizen): `frontend/src/views/trips/` (`TripsView`, `TripPanel`,
  `TripFields`, `TripPhotos`, `tripForm.ts`); API-client `src/api/trips.ts`. Opslaan stuurt alleen gewijzigde velden,
  vergeleken met wat het formulier geladen heeft. Reistypes kiezen met `MultiSelect`, foto's met `PhotoField` en
  `PhotoListField`.
- e2e: `e2e/guides.spec.ts` doet na Reisleiders ook Reizen op dezelfde login (loginlimiet).

## 1.2.9 — 2026-12-12 — Gedeelde API-contracten voor backend en SPA

- `contracts/<onderwerp>.<actie>.json`: één voorbeeldantwoord per endpoint (nu `/api/status`, `/api/user`,
  `/api/gebruikers`). De backend controleert met `Tests\Support\ApiContract::assertMatches` dat het echte antwoord
  dezelfde vorm heeft; de SPA parseert hetzelfde bestand met zijn Zod-schema
  (`frontend/src/api/__tests__/contracts.test.ts`). Zo valt afwijking tussen API en SPA in de tests op in plaats van
  als `ApiContractError` in de browser (structuurcheck M0-05). CI draait backend en frontend ook bij een wijziging in
  `contracts/`; skills `/nieuwe-route` en `/nieuw-scherm` bijgewerkt.

## 1.2.8 — 2026-12-12 — Reizen in de nieuwe stack (backend)

- Migratie `0012_create_trips_tables`: `trips` (één rij = één vertrek; bedragen in centen, nooit negatief; datums
  zonder tijd; hooguit één reisleider, RESTRICT; kop- en kaartfoto uit de fotobibliotheek; plaatsen 0–10000 of leeg;
  `legacy_post` voor de import), `trip_category_links` (RESTRICT op de categorie) en `trip_gallery`.
- API `/api/reizen` (recht `reizen`): lijst per status (komend, voorbij, concept, alle) met aantallen en zoeken op titel
  en reiscode, nieuw (offline, plaatsen uit Instellingen > Reizen), wijzigen met categorieën en reisleider (online
  alleen met reisleider), kop-/kaartfoto, galerij, kopiëren naar een nieuw vertrek en verwijderen; alles in de
  auditlog.
- Instellingengroep Reizen met `trip_default_capacity` (standaard 15).
- Reistypes en landen: verwijderen weigert een categorie met reizen; samenvoegen verplaatst ook de reizen.
  Reisleiders: verwijderen weigert een reisleider met reizen.
- Overzichtsservices `Trips\TripDirectory` (voor aanmeldingen) en `Guides\GuideDirectory`.

## 1.2.7 — 2026-12-12 — Teksteditor en HTML-schoonmaker voor de nieuwe stack

- Backend: `App\Support\Html\HtmlSanitizer` (symfony/html-sanitizer 7.4) schoont opgemaakte tekst op met dezelfde
  toegestane tags als de oude import (alinea's, koppen 2–5, vet/cursief/onderstreept, lijsten, citaat, tabellen,
  links en afbeeldingen); scripts, stijlen, formulieren en ingesloten inhoud verdwijnen met inhoud, links alleen naar
  http(s), mailto, tel of een relatief adres. Basis voor FAQ (2.A6), pagina's en blog (2.A7) en de tekst van
  reisleiders, reistypes en reizen.
- Frontend: component `RichTextEditor` (TipTap 3) met een kleine werkbalk (kop, tussenkop, vet, cursief,
  onderstreept, opsomming, genummerde lijst, citaat, link); model is HTML, leeg geeft een lege tekst. Laadt los
  (`defineAsyncComponent`), zodat TipTap alleen meekomt op schermen die de editor tonen.

## 1.2.6 — 2026-12-12 — Fouten in het nieuwe CRM komen in het logboek

- Gaat er in het nieuwe CRM iets mis dat het scherm zelf niet opvangt, dan zie je een foutmelding ("Er ging iets mis") in plaats van een scherm dat niets doet; de fout komt ook in het logboek van de server.

- Frontend: `src/error-reporting.ts` (in `main.ts`) vangt fouten uit Vue, `window` en onafgehandelde promises op,
  toont één foutmelding tegelijk en stuurt hoogstens 5 rapporten per pagina naar de API (soort, melding, routenaam;
  nooit het pad met id's of formuliergegevens). API-fouten blijven bij het scherm; `ApiContractError` wordt wel gemeld.
- Backend: `POST /api/client-errors` (ingelogd, limiet 10 per minuut en 200 per dag per gebruiker) schrijft een
  waarschuwing `client-error` in het log met gebruikers-id; e-mailadressen en reeksen van 4 of meer cijfers worden
  gemaskeerd (structuurcheck M0-07).

## 1.2.5 — 2026-12-12 — Scherm Reisleiders in de nieuwe stack

- Nieuw scherm Reisleiders onder Reizen: zoeken, nieuwe reisleider, profiel, online/offline, volgorde, portret, tweede foto en een galerij uit de fotobibliotheek.

- Scherm `/app/reisleiders` (recht `reizen`, menu Reizen): `frontend/src/views/guides/` met lijst, zijpaneel en
  foto's; API-client `src/api/guides.ts`; e2e `e2e/guides.spec.ts` als kantoorgebruiker.
- Componentenbibliotheek: `PhotoPicker` (dialoog, één of meer foto's kiezen), `PhotoField` (één foto als veld),
  `PhotoListField` (foto's in volgorde, eerder/later/weghalen, toevoegen); `PhotoGrid` kan meerdere foto's markeren
  (`selectedIds`). Composable `photoLibrary.ts` (`loadLibraryTiles`, `photoTile`). De foto van een reistype of land
  gebruikt nu ook `PhotoField`.
- `backend/CLAUDE.md`: kaartregels `Guides` en `MediaCatalog`.

## 1.2.4 — 2026-12-12 — Deelnemers samenvoegen, inzage en wissen in de nieuwe stack

- Nieuwe stack, fase 2.B2: een mogelijk dubbel samenvoegen in het tabblad *Dubbel* van een deelnemer (per afwijkend
  veld kiezen welke waarde blijft, per ingevuld blok aanvullen, houden of overnemen; dat laatste alleen met het recht
  van het blok), of de markering weghalen met *Geen dubbel*. Toestemmingen gaan mee, het dubbel wordt verwijderd.
- Tabblad *AVG* (recht `avg`): inzage-export als Excel (alle gegevens, bijzondere alleen met het recht van het blok,
  max. 20 per 10 minuten, in het auditlog) en een persoon wissen (typ WISSEN; anonimiseert naam, adres, contact en
  bijzondere gegevens; toestemmingen blijven als bewijs).
- Wijzigen van een deelnemer controleert *gewist* nu op de vergrendelde rij, zodat een gelijktijdige wissing nooit
  wordt overschreven.

## 1.2.3 — 2026-12-12 — Kleine punten uit structuurcheck M0 in de nieuwe stack

- Foutmeldingen bij formulieren in het nieuwe CRM zijn nu altijd in het Nederlands, ook bij regels die nog geen scherm gebruikt.

- `backend/lang/nl/validation.php` bevat alle validatieregels van Laravel; `tests/Unit/DutchTranslationsTest.php`
  vergelijkt `validation`, `auth` en `passwords` met de Engelse bestanden van het framework (M0-11).
- `MigrationConventionsTest` herkent ook een verwijzing met benoemd argument, zoals `->integer(column: 'trip_id')`
  (M0-10).
- `composer.json`: `php` `^8.5` met `config.platform.php` 8.5.0, gelijk aan CI en het API-image (M0-12).
- Test: `PUT /api/account/wachtwoord` blijft bereikbaar (422, niet 403) als tweestapsverificatie verplicht is en nog
  niet aan staat (toezegging #208).

## 1.2.2 — 2026-12-12 — Reisleiders in de nieuwe stack (backend)

- Migratie `0011_create_guides_table`: tabel `guides` (uuid, adres/slug, voornaam, achternaam, woonplaats, sinds,
  citaat, inleiding, portret en tweede foto uit de fotobibliotheek, titel en ondertitel van de galerij, online,
  volgorde, `legacy_post` voor de import) en `guide_media` (galerij in vaste volgorde).
- API `/api/reisleiders` (recht `reizen`, limiet `guides`): lijst met zoeken, nieuw (adres uit de voornaam, start
  offline, komt achteraan), wijzigen, portret/tweede foto (`PUT …/foto/{portret|kopfoto}`), galerij
  (`PUT …/galerij`, hooguit 40 foto's, in volgorde) en verwijderen. Elke wijziging in de auditlog.
- Nieuwe overzichtsservice `Media\MediaCatalog` (foto's vergrendelen en controleren, kleine tegels voor een scherm)
  voor andere domeinen.

## 1.2.1 — 2026-12-12 — Scherm Deelnemers in de nieuwe stack

- Nieuwe stack, fase 2.B1: scherm Deelnemers (`/app/deelnemers`, recht `deelnemers`) met zoeken, filter op mogelijke
  dubbelen en paginering; zijpaneel met Gegevens (NAW wijzigen met `deelnemers.wijzigen`), Bijzondere gegevens (per
  blok afgeschermd, *Toon* vraagt de server en komt in het auditlog, wijzigen of invullen met het recht van het blok;
  art. 9 alleen met geldige toestemming) en Toestemmingen (art. 9 intrekken met bevestiging, wist het blok).
  Nieuw component `SensitiveBlock` en icoon `lock`. Artisan-commando `persons:demo` (verzonnen deelnemers, niet in
  productie) voor e2e en testomgeving; e2e `e2e/persons.spec.ts` op 1440 en 375 px met axe.

## 1.2.0 — 2026-12-11 — Tweestapsverificatie in de nieuwe stack (fase 3.6)

- Tweestapsverificatie in het nieuwe CRM: onder Mijn account zet je het aan met een authenticator-app (QR-code en eerste code) en krijg je herstelcodes. Daarna vraagt het inloggen na het wachtwoord om een code of een herstelcode.
- Beheer > Instellingen > Toegang en beveiliging: kies of tweestapsverificatie verplicht is voor niemand (standaard), voor gebruikers met rechten op bijzondere gegevens, of voor iedereen. Wie het dan nog niet heeft, kan alleen Mijn account gebruiken tot het aan staat.
- Een beheerder kan bij Gebruikers de tweestapsverificatie van iemand anders uitzetten (telefoon kwijt en geen herstelcodes meer); de gebruiker krijgt daarover een mail.

- Backend: Fortify-functie `twoFactorAuthentication` (bevestigen met een eerste code, wachtwoord opnieuw bevestigen
  binnen 15 minuten) onder `/api/auth`; migratie 0010 (`two_factor_secret`, `two_factor_recovery_codes`,
  `two_factor_confirmed_at` op `users`); geheim en herstelcodes versleuteld met de app-sleutel. Limiet op de
  inlogcode per gebruiker: 5 per minuut, 20 per uur en 50 per dag (opnieuw inloggen zet de teller niet terug).
- Instelling `two_factor_required_for` (groep `toegang`); middleware `RequireTwoFactor` in de groep `api` weigert
  alles behalve `/api/user`, `/api/auth/*` en `/api/account*` met 403 `two_factor_required` zolang het verplicht is
  en nog niet aan staat. `/api/user` geeft `two_factor_enabled` en `two_factor_required`.
- `POST /api/gebruikers/{id}/tweestapsverificatie-uitzetten` (recht `gebruikers`, niet voor het eigen account).
- Auditlog: aanzetten, uitzetten, uitzetten door een beheerder, nieuwe herstelcodes, gebruikte herstelcode en
  mislukte code; mail bij aan- en uitzetten.
- Frontend: tweede stap in het inlogscherm (code of herstelcode), blok Tweestapsverificatie in Mijn account, knop in
  het zijpaneel van Gebruikers; de router stuurt naar Mijn account als het verplicht is. `TextInput` kreeg
  `inputmode`. E2E opent de QR-stap in de bestaande inlogtest.

## 1.1.9 — 2026-12-11 — Landen kiezen bij een foto in de nieuwe fotobibliotheek

- In de nieuwe fotobibliotheek kiest u bij een foto welke landen erop staan. Zo vindt u de foto terug bij een reis of land.

- Nieuw component `MultiSelect` in de componentenbibliotheek: meerdere keuzes uit een lange lijst, gekozen waarden als
  chips met een knop om ze weg te halen, zoekveld met een korte lijst vinkjes en een maximum. Herbruikbaar voor de
  categorieën van een reis.
- Zijpaneel van de fotobibliotheek: veld "Landen op deze foto"; opslaan stuurt `country_ids` alleen mee als de keuze
  veranderde.
- Backend: `GET /api/media/landen` (recht `media`, limiet `media`) geeft id en naam van alle landen via de nieuwe
  overzichtsservice `Trips\CountryDirectory`, zodat een redacteur zonder recht `reizen` toch landen kan kiezen.

## 1.1.8 — 2026-12-11 — Deelnemers in de nieuwe stack (API)

- Nieuwe stack, fase 2.B1: tabellen `persons` en `consents` (migratie 0009) en de API `/api/deelnemers`: lijst met
  zoeken en filter op mogelijke dubbelen, detail zonder bijzondere gegevens, een blok inzien (POST, recht per blok,
  auditlog), NAW wijzigen, een blok wijzigen (art. 9 alleen met geldige toestemming) en een art. 9-toestemming
  intrekken (wist het blok). Blokken versleuteld met de kluis (`SealedJson`); `match_key` (HMAC) en `PersonRegistry`
  voor ontdubbelen bij openbare formulieren. Artisan-commando `vault:rotate [--dry-run]` voor sleutelrotatie.

## 1.1.7 — 2026-12-11 — Kluis voor gevoelige velden in de nieuwe stack

- Nieuwe stack: kluis in `backend/app/Support/Vault/` in het formaat van de huidige app (`v2.<sleutel-id>.<iv>.<tag>.<data>`,
  AES-256-GCM, verplichte context per record en kolom, afgeleide sleutels met HKDF). Eloquent-cast `SealedJson` voor
  blokken met bijzondere gegevens, `SealedColumns` en `VaultRotator` voor sleutelrotatie. Sleutels via
  `config/vault.php` (`AVANTA_MASTER_KEY`, `AVANTA_MASTER_KEY_FILE`, `AVANTA_MASTER_KEY_PREVIOUS`). Sleutelbeleid in
  `docs/beveiliging/SLEUTELBELEID.md` (fase 2.B1, deel 1).

## 1.1.6 — 2026-12-11 — Scherm Reistypes en landen in de nieuwe stack (fase 2.A3)

- Scherm Reizen > Reistypes en landen in de nieuwe SPA (`/app/reistypes-en-landen`, recht `reizen`): alle reistypes,
  landen en overige categorieën in een lijst met een snelfilter per soort en zoeken op naam, slug of landcode.
- In het zijpaneel: gegevens wijzigen, een foto uit de fotobibliotheek kiezen of weghalen, een dubbeling samenvoegen
  met een categorie van dezelfde soort, en verwijderen na bevestiging. Een nieuwe categorie via "Nieuwe categorie".

## 1.1.5 — 2026-12-11 — Auditlog-scherm met Excel-export in de nieuwe stack (fase 1.4)

- Nieuw scherm Auditlog in het nieuwe CRM (Beheer > Auditlog, recht gebruikers): wie wat deed en wanneer, met filters op gebruiker, actie, soort record en periode, zoeken, details per regel in het zijpaneel en een export naar Excel.

- Backend: `GET /api/auditlog` (50 per pagina, nieuwste eerst; filters `gebruiker` (id of `systeem`), `actie`, `soort`,
  `record`, `van`/`tot` als kalenderdagen in Europe/Amsterdam, `zoek` in actie, record-id en metadata),
  `GET /api/auditlog/keuzes` (keuzes voor de filters) en `GET /api/auditlog.xlsx` (zelfde filters, maximaal 50.000
  regels, anders 422; de export komt eerst zelf in het auditlog als `audit.exported`; limiet 10 per 10 minuten per
  gebruiker). Alles alleen met recht `gebruikers`, net als in het huidige CRM.
- `AuditLabels`: Nederlandse omschrijving per actie en soort record; elk domein registreert de zijne in zijn eigen
  service provider (`callAfterResolving`). Een actie zonder omschrijving verschijnt met haar technische naam.
- `Identity\UserDirectory`: leesservice met alleen id en naam van gebruikers voor andere domeinen (geen N+1).
- Excel-export met OpenSpout (`openspout/openspout` 5.3): tabblad *Auditlog* (vetgedrukte, vaste kopregel, filter,
  tijden in Europe/Amsterdam) en *Over deze export*. Het API-image krijgt de PHP-extensie `zip`.
- Frontend: scherm `/app/auditlog` (lijst, filters, zoeken, bladeren, zijpaneel, `ExportButton`), API-client
  `src/api/audit.ts` met Zod; `DateInput` accepteert `undefined` voor `min`/`max`. E2E controleert het scherm in de
  bestaande gebruikersspec (zelfde login).

## 1.1.4 — 2026-12-11 — Reistypes en landen in de nieuwe stack (fase 2.A3, backend)

- Nieuw domein `backend/app/Domains/Trips`: tabel `trip_categories` (migratie 0008) met alle 250 landen van de wereld
  (ISO 3166-1) als beginstand, en koppeltabel `media_countries` voor de landen op een foto.
- API (recht `reizen`): `GET /api/reistypes-en-landen` (filter op soort, zoeken op naam, slug en ISO-code), aanmaken,
  wijzigen, verwijderen, foto kiezen uit de fotobibliotheek en samenvoegen van dubbelingen (zelfde soort; foto's gaan
  mee). Elke wijziging staat in het auditlog.
- Een land met foto's houdt zijn soort; een categorie met foto's kan niet weg (eerst samenvoegen).
- Fotobibliotheek: `PATCH /api/media/{id}` neemt `country_ids` aan (alleen landen) en het detail geeft `countries`.

## 1.1.3 — 2026-12-11 — Fotobibliotheek in de nieuwe stack (fase 2.A2)

- Nieuw domein `backend/app/Domains/Media`: tabel `media` (migratie 0007), foto's alleen op schijf (disk `media`,
  besluit 11-12-2026), nooit in de database.
- API (recht `media`, eigen limieten): `GET /api/media` (nieuwste eerst, zoeken op titel en beschrijving, 48 per
  pagina), `POST /api/media` (upload, 202), `GET`/`PATCH`/`DELETE /api/media/{id}`.
- Een upload wordt op inhoud gecontroleerd (JPEG, PNG of WebP, maximaal 15 MB) en in een queue-job omgezet naar
  WebP-varianten van 400, 800, 1600 en 2400 px breed (nooit vergroot), rechtgezet volgens EXIF en zonder EXIF/GPS.
  Het origineel blijft niet bewaard. Upload, wijzigen en verwijderen staan in het auditlog.
- Een foto waarvan de upload ontbreekt (bijvoorbeeld na een herstel: de uploadmap zit niet in de back-up) eindigt als
  "mislukt" zonder nieuwe pogingen.
- Scherm Website > Fotobibliotheek in de nieuwe SPA (`/app/fotobibliotheek`): foto's als raster met zoeken en
  bladeren, uploaden van een of meer foto's, een nieuwe foto opent meteen in het zijpaneel voor titel en beschrijving,
  teksten wijzigen en verwijderen na bevestiging. Foto's in verwerking worden vanzelf bijgewerkt.
- Nieuwe componenten `PhotoGrid` (raster van foto's, ook voor de fotokiezer later) en `FileInput` (bestand kiezen).

## 1.1.2 — 2026-12-11 — Wachtwoord vergeten en Mijn account in de nieuwe stack

- Nieuw CRM in opbouw: via "Wachtwoord vergeten?" op het inlogscherm vraag je een link aan om een nieuw wachtwoord te kiezen.
- Onder Mijn account wijzig je je naam en je wachtwoord, en log je op al je apparaten tegelijk uit.
- Na elk nieuw wachtwoord krijg je een beveiligingsmail.

- Nieuwe stack (fase 1.3): `POST /api/auth/wachtwoord-vergeten` (zelfde antwoord voor elk adres, geen link voor geblokkeerde gebruikers, limiet 3 per minuut per adres) en `POST /api/auth/wachtwoord-herstellen` (broker `users`, 60 minuten).
- `PATCH /api/account` (naam), `PUT /api/account/wachtwoord` (met het huidige wachtwoord; andere sessies en "ingelogd blijven" elders eindigen) en `POST /api/account/overal-uitloggen`, alle met audit.
- `PasswordChangedNotification` na wijzigen of herstellen; `UserSessions` beëindigt sessies en remember-token, ook bij blokkeren en het accepteren van een uitnodiging.
- Schermen `/wachtwoord-vergeten`, `/wachtwoord-herstellen` (zelfde scherm als `/wachtwoord-instellen`) en `/app/account`, link in het gebruikersmenu.

## 1.1.1 — 2026-12-11 — Gebruikersbeheer in de nieuwe omgeving

- Nieuwe stack (`backend/`): `/api/gebruikers` (recht `gebruikers`): lijst, uitnodigen met een mail via de queue
  (link 72 uur geldig), naam en rol wijzigen, blokkeren (beëindigt alle sessies) en deblokkeren, nieuwe uitnodiging;
  elke wijziging in het auditlog. Niemand wijzigt de eigen rol of blokkeert zichzelf, en de laatste actieve beheerder
  blijft. `/api/auth/uitnodiging` zet het eerste wachtwoord (minimaal 12 tekens, controle op gelekte wachtwoorden die
  open faalt). Een geblokkeerde gebruiker kan niet inloggen. Migratie 0006: `users.blocked_at`, `users.last_login_at`,
  tabel `password_reset_tokens`.
- Nieuwe stack (`frontend/`): scherm Gebruikers (lijst + zijpaneel, `/app/gebruikers/:id`) en `/wachtwoord-instellen`.

## 1.1.0 — 2026-12-11 — Instellingenscherm in de nieuwe SPA (fase 2.A1, deel 2)

- Beheer > Instellingen in de nieuwe SPA (`/app/beheer/instellingen`, recht `systeem`): groepen en secties in een
  submenu, per sectie een formulier dat alleen gewijzigde velden opslaat. Geheimen blijven leeg en tonen alleen of ze
  gezet zijn; met "wissen" haal je een geheim weg. Foutmeldingen van de server staan bij het veld.
- Nieuwe componenten `SubNav` (submenu met titels per groep) en `SettingsForm` (formulier uit de velddefinities).

## 1.0.9 — 2026-12-11 — Instellingen in de nieuwe backend (fase 2.A1, deel 1)

- Nieuw domein `backend/app/Domains/Settings`: tabel `settings` (migratie 0005), velddefinities per groep en sectie
  (`SettingField`, `SettingSection`, `SettingGroup`, `SettingsRegistry`), `SettingsService::get()` voor andere domeinen
  en de groep Organisatie (contact, weblog, balk "in ontwikkeling") met dezelfde standaardwaarden als de huidige app.
- API voor Beheer > Instellingen, alleen met het recht `systeem` en een eigen limiet: `GET /api/instellingen`,
  `GET` en `PATCH /api/instellingen/{groep}/{sectie}`. Invoer per veld gecontroleerd, opgeslagen in één transactie met
  één auditregel (alleen de gewijzigde sleutels, nooit waarden). Geheimen versleuteld opgeslagen en nooit teruggegeven.
- Nederlandse meldingen voor `url`, `regex`, `not_regex` en `between`; `in` zegt nu "kies een van de mogelijkheden".

## 1.0.8 — 2026-12-11 — CRM-schil in de nieuwe omgeving

- Nieuwe stack (`frontend/`): CRM-schil op `/app` met hoofdmenu (alleen onderdelen waarvoor de gebruiker het recht
  heeft), kruimelpad uit `meta.title`, uitloggen en een eerste overzichtsscherm. Routes en menu-onderdelen per domein
  worden vanzelf geladen uit `src/views/<domein>/routes.ts` en `nav.ts`.
- Nieuwe stack (`backend/`): disks `media` (fotobibliotheek, URL `MEDIA_URL`) en `media-incoming` (uploads voor
  verwerking, niet publiek).

## 1.0.7 — 2026-12-11 — Rollen en rechten in de nieuwe omgeving

- Nieuwe stack (`backend/`): de 5 rollen en 18 rechten van het CRM als `Role`/`Permission`, kolom `users.role`
  (migratie 0004, met controle op geldige waarden), één Gate per recht (`can:<recht>` op een route), `user:create --role=`,
  `/api/user` geeft rol, rechten en of ze alleen voor eigen reizen gelden. Serviceproviders van domeinen worden vanzelf geladen.
- Nieuwe stack (`frontend/`): rechten in de sessie, `meta.permission` op een route met scherm "Geen toegang", menu
  zonder links waarvoor het recht ontbreekt (`visibleNav`).

## 1.0.6 — 2026-12-11 — Inlogscherm in de nieuwe stack

- Nieuwe stack, `frontend/`: inlogscherm op `/inloggen` met e-mailadres, wachtwoord en "Ingelogd blijven", gebouwd
  uit de componentenbibliotheek. Na het inloggen gaat de gebruiker terug naar de pagina die eerst gevraagd werd (alleen
  een pad op deze site). Uitloggen vanaf de startpagina.
- Nieuwe stack, `backend/`: CORS uit (alleen dezelfde origin), limiet van 30 per minuut per IP op `/sanctum/csrf-cookie`; Nederlandse meldingen bij inloggen en invoercontrole (`lang/nl`); te veel pogingen geeft
  in de SPA een Nederlandse melding.
- E2E-test van inloggen en uitloggen op 1440 en 375 px met axe; CI maakt per run een testgebruiker aan.

## 1.0.5 — 2026-12-11 — Componentenbibliotheek voor de nieuwe CRM-schermen

- `frontend/src/components/`: eigen componentenbibliotheek (fase 0.7a, ADR 0009) volgens de gekozen schermopbouw
  (optie B, gedeeld scherm): AppShell (menu, kopbalk, kruimelpad, gebruikersmenu, meldingen), PageHeader, FilterBar en
  FilterChips, DataList (tabel vanaf 720 px, kaarten daaronder, sorteren, selectie, kolomprioriteit), ListPagination,
  SplitView, SidePanel, PanelTabs, FormField met TextInput, EmailInput, TextArea, SelectInput, CheckboxInput,
  RadioGroup, DateInput en MoneyInput (in centen), ActionBar, ConfirmDialog, StatusBadge, NoticeMessage, toasts,
  Empty/Loading/ErrorState en ExportButton (alleen .xlsx). Huisstijl en lettertype uit het huidige CRM.
- Elk component met Vitest- en axe-tests; conventietest en ESLint-regel `vue/no-restricted-html-elements`: views
  bouwen geen eigen tabel, invoerveld, knop of dialoog.
- Voorbeeldpagina `/componenten`, alleen in ontwikkeling (`router/dev-routes.ts`).

## 1.0.4 — 2026-12-11 — Inloggen en auditlog in de nieuwe backend

- Nieuwe stack, `backend/`: gebruikers (uuid, e-mail in kleine letters), inloggen en uitloggen via Fortify headless
  en Sanctum in SPA-modus (`/api/auth/login`, `/api/auth/logout`, `/api/user`), limiet van vijf pogingen per minuut,
  "ingelogd blijven" alleen voor gebruikers zonder `gegevens.*`-rechten (`docs/adr/0007`), sessiecookie
  `avanta_api_session`.
- Append-only auditlog (`audit_log`, trigger weigert UPDATE, DELETE en TRUNCATE) met inloggen, mislukte pogingen,
  blokkades en uitloggen; IP ingekort, nooit het getypte e-mailadres.
- `php artisan user:create` maakt een gebruiker aan (wachtwoord minimaal 12 tekens, controle op datalekken).
- Migraties 0001–0003 (`users`, `sessions`, `audit_log`).

## 1.0.3 — 2026-12-11 — E2E-tests wachten op het juiste adres

- `frontend/playwright.config.ts`: `vite preview` luistert expliciet op 127.0.0.1 (op de CI-runner wees `localhost`
  naar ::1, waardoor de job `e2e` bleef wachten tot de time-out), ruimere time-out en de uitvoer van de server in het log.

## 1.0.2 — 2026-12-11 — End-to-end tests voor de nieuwe stack

- Nieuwe stack: Playwright-tests (`frontend/e2e/`) tegen Laravel en de gebouwde Vue-SPA op 1440 en 375 px, met
  axe op WCAG 2.2 AA en een controle op horizontaal scrollen (`e2e.yml`, job `e2e`). Lokaal: `npm run test:e2e`
  in `frontend/` met Laravel op poort 8000.

## 1.0.1 — 2026-12-11 — CI en vangrails voor de nieuwe stack

- Nieuwe stack (Laravel + Vue): CodeQL op `frontend/` (`codeql.yml`, verplichte controle), Semgrep op `backend/` en
  `frontend/` (`semgrep.yml`), vangrails `tools/stack-guards.js` (`guards.yml`: één API-client, geen web-routes,
  `env()` alleen in config, geen IP-adressen of modelnamen), images bouwen, rooktest en Trivy voor `ops/`
  (`images.yml`), wekelijkse `composer audit` en `npm audit` (`security.yml`).
- Releases: na elke nieuwe versie een git-tag `v<versie>` met GitHub Release (`release.yml`); een wijziging in
  `backend/` of `frontend/` vraagt nu ook om een fragment in `changes/`.
- `.githooks/pre-push` draait vóór een push de snelle controles van de geraakte delen; `docs/GITHUB-INSTELLINGEN.md`
  is de afvinklijst voor de repo-instellingen.
- Vue-SPA: gebouwde bestanden onder `/spa-assets/`, zodat nginx ze naast de oude app kan serveren.

## 1.0.0 — 2026-12-02 — Versie 1.0.0

- De nieuwe website en het CRM gaan verder als versie 1.0.0.

- Versienummer naar 1.0.0 (major, op woord van de beheerder). Het releasescript kent daarvoor nu `bump: major`
  in `changes/<naam>.md` (`tools/release-notes.js`, `changes/README.md`).
- Image: `apk upgrade` bij het bouwen, zodat beveiligingsupdates van Alpine (OpenSSL: `libssl3`, `libcrypto3`)
  meekomen voordat het basisimage is bijgewerkt (`app/Dockerfile`).

## 0.37.8 — 2026-11-29 — Invoercontrole met Zod voor het CMS, de blokken en Beheer

- Een te lange titel, inleiding of SEO-tekst bij een pagina, bericht, menu-item, FAQ of lijstkop geeft nu een melding bij het veld, in plaats van dat de invoer stil werd ingekort.

- Pagina's (`PAGE_SCHEMA`, ook de titel van een nieuwe pagina), blog (`POST_SCHEMA`), categorieën en tags
  (`TERM_SCHEMA`), menu-items (`MENU_ITEM_SCHEMA`), FAQ-categorieën en -vragen, lijstkoppen en doorverwijzingen
  (`REDIRECT_SCHEMA`, met de notitie en de homepage-regel die eerst in de route stonden) gebruiken een Zod-schema uit
  hun velddefinitie (`shared/form-schema.js`); de losse controles per veld (`readSortOrder`, de titelcontrole in
  `create`) zijn weg.
- Blokken: `validateBlockForm` maakt per bloktype één Zod-schema uit `BLOCK_TYPES` (`formFieldOf` per soort veld,
  `checkBlockRules` als `superRefine` voor de regels over meer velden); `validateField`, `validatePlainField` en
  `repeatRowsFromForm` zijn weg. Gegevens blijven in de volgorde van de velddefinitie.
- Instellingen in Beheer: `validateValue` en `coerce` controleren met een Zod-schema per soort instelling
  (`settingSchema`); meldingen en volgorde zijn gelijk gebleven.

## 0.37.7 — 2026-11-29 — Invoercontrole met Zod voor reizen, reisleiders, betalingen en de infobrief

- Een te lange titel, tekst of toelichting bij een reis, reistype, reisleider of betaling geeft nu een melding bij het veld, in plaats van dat de invoer stil werd ingekort.

- Reizen (`TRIP_SCHEMA`), reistypes en landen (`CATEGORY_SCHEMA`), reisleiders (profiel en *Nieuwe reisleider*,
  `validateNewGuide`), betalingen en bedragen (`validatePayment`, `validateCharge`) en het concept van een infobrief
  (`parseInput`) gebruiken nu een Zod-schema uit hun velddefinitie (`shared/form-schema.js`); de losse controles per
  veld zijn weg. Regels over meer velden (afgeleide slug, negatief bedrag alleen als correctie) met `superRefine`.
- `firstMessage` in `shared/form-schema.js` voor schermen die één melding boven het formulier tonen (betalingen): de
  eerste in de volgorde van de velden, zoals voorheen.
- Dubbele hulpfuncties weg: `isDate` in `trips/trips.js` gebruikt `isValidDate`, id-lijsten via `idList`, id's via
  `validId`, notities bij aanmeldingen en berichten via `cleanFieldInput`.

## 0.37.6 — 2026-11-29 — Invoercontrole met Zod voor account, inloggen en gebruikers

- Een te lange naam of een ongeldig e-mailadres bij een gebruiker in het CRM geeft nu een melding bij het veld, in plaats van dat de invoer stil werd ingekort.

- `shared/form-schema.js` uitgebreid voor alle formulieren: veldsoorten `integer` (met `min`/`max`), `richtext` en
  `password` (invoer ongewijzigd), een eigen vormcontrole `check`, eigen meldingen per veld (`messages.required`,
  `messages.max`, `messages.invalid`), `checkedValue` voor een vinkje, `parseFormAsync` voor een schema met een
  controle die moet wachten, en `idList` voor herhaalde id-velden. Alleen eigen velden van de invoer tellen.
- `security/password-check.js`: `newPasswordRule` en `NEW_PASSWORD_FIELDS`, één regel voor elk formulier met een nieuw
  wachtwoord (eerst de wachtwoordcontrole, dan de herhaling).
- Reizigersaccount (registreren, inloggen, bevestigen, wachtwoord vergeten, herstellen en wijzigen), CRM-inloggen, de
  installatie, eigen wachtwoord wijzigen en het gebruikersbeheer gebruiken nu een Zod-schema; de losse controles per
  veld (en `passwordField`) zijn weg.

## 0.37.5 — 2026-11-29 — Invoercontrole met Zod voor contact- en aanmeldformulier

- Nieuwe afhankelijkheid `zod` (4.6.7) en `src/shared/form-schema.js`: het Zod-schema van een formulier wordt gemaakt
  uit dezelfde velddefinitie die het formulier tekent (`schemaFromFields`), `parseForm` maakt de invoer schoon en geeft
  per veld de eerste melding. Het type van de waarden volgt met `z.infer` uit het schema.
- Contactformulier (`CONTACT_SCHEMA`, type `ContactValues`) en aanmeldformulier (`bookingSchema`, met de regels over
  meer velden: toestemmingsvinkje bij een bijzonder veld, geboortedatum, postcode) gebruiken het; de eigen
  controlefuncties per veld zijn weg. Het CRM gebruikt hetzelfde schema bij het wijzigen van persoonsgegevens.
- Meldingen en gedrag zijn gelijk gebleven (zelfde teksten, zelfde volgorde per veld).

## 0.37.4 — 2026-11-29 — Strengere typecontrole, fase 3b (noImplicitAny per bestand bewaakt)

- `npm run typecheck` draait nu `tools/typecheck.js`: `tsc` moet foutloos zijn, en daarbovenop telt hij de meldingen
  van `noImplicitAny` per bestand. Geen bestand mag boven zijn grens in `app/typecheck-baseline.json` komen; een nieuw
  bestand begint op nul. Na het toevoegen van types faalt hij tot `npm run typecheck:update` de lagere grens vastlegt,
  zodat een bestand geen nieuwe meldingen kan krijgen tot de oude grens (SC07). Draait `tsc` niet goed (crash,
  onbekende optie), dan faalt de controle in plaats van een lege telling goed te keuren.
- 38 vaste opzoeklijsten met teksten hebben `@type {Record<string, string>}`; de meldingen voor `noImplicitAny` gaan
  daarmee van 1106 naar 1043. Staat de grens overal op nul, dan kan `strict: true` aan.

## 0.37.3 — 2026-11-29 — Strengere typecontrole, fase 3a (echte typen voor Express en de database)

- De typecontrole kent nu de echte typen van Express, pg en busboy (`@types/express`, `@types/pg`, `@types/busboy` als
  ontwikkelafhankelijkheid; niet in het image).
- Nieuw `app/src/types/` met alleen typen (`.d.ts`, geen bouwstap): `express.d.ts` voor de velden die de eigen
  middleware op een verzoek zet (`req.user`, `req.session`, `req.pending`, `req.customer`) en `database.d.ts` met
  `AvantaDb` en `AvantaDbClient`. Alle JSDoc met `{query: Function}` of `db: any` gebruikt die nu, zodat de uitkomst
  van een transactie getypt is.
- Waarden uit de querystring gaan via `queryText` en `allowedKey` (`shared/text.js`): een herhaalde parameter
  (`?status=a&status=b`) of een object (`?status[x]=1`) telt als leeg in plaats van als lijst door te lopen.
- Middleware en `guard` in JSDoc als `RequestHandler` in plaats van `Function`; `createAccountRouter` geeft
  `customerFor` en `prefillFor` getypt terug.
- Openstaande meldingen voor `noImplicitAny` van 2047 naar 1106; die optie zelf volgt in de volgende fase.

## 0.37.2 — 2026-11-29 — Strengere typecontrole, fase 2 (strictNullChecks)

- `strictNullChecks` staat aan in `app/tsconfig.json` (SC07, fase 2). De 205 meldingen zijn opgelost: variabelen die
  met `null` beginnen hebben een `@type` met het echte type, functies die een lege waarde aankunnen zeggen dat in hun
  JSDoc, en waar een waarde echt kan ontbreken staat een controle (bijv. `match(...) || []`, `currentAccount` in
  `crm/two-factor.js`, de kluis die alleen nodig is voor het 2FA-geheim).
- `crm/ui.js`: `renderActions` en `renderTabNav` nemen expliciet lege waarden aan (een actie of tabblad dat niet van
  toepassing is).
- Geen zichtbare wijzigingen.

## 0.37.1 — 2026-11-29 — Strengere typecontrole, fase 1

- Typecontrole (`npm run typecheck`) strenger, eerste fase van SC07: `useUnknownInCatchVariables`, `noUnusedLocals`,
  `noUnusedParameters`, `noImplicitReturns`, `noFallthroughCasesInSwitch`, `strictFunctionTypes`, `strictBindCallApply`,
  `noImplicitThis` en `alwaysStrict` staan aan in `app/tsconfig.json`.
- Nieuw: `src/shared/errors.js` met `asError`, dat een opgevangen waarde (`unknown` in een `catch`) als fout teruggeeft
  met `code`, `status` en de andere velden die de app leest; de 82 plekken die zo'n veld lazen gebruiken het nu.
- Ongebruikte parameters die op hun plaats moeten blijven (Express-handlers, `replace`-callbacks) beginnen met `_`.

## 0.37.0 — 2026-11-29 — Migraties werken ook met de vorige versie

- Nieuwe regel *achterwaarts compatibel* voor migraties (`docs/ARCHITECTUUR.md` §3): een migratie voegt in één stap
  alleen toe (expand); weghalen, hernoemen, type wijzigen of verplicht maken (contract) komt in een latere release.
  Reden: bij een mislukte update zet het updatescript de vorige code terug, maar niet de database.
- `test/migrations-compatible.test.js` weigert in migraties vanaf 36 een kolom, tabel of view weghalen,
  `DROP CONSTRAINT`/`DROP INDEX`, `RENAME`, `ALTER [COLUMN] … TYPE`, `SET NOT NULL`, `DROP DEFAULT` en een nieuwe
  `NOT NULL`-kolom zonder `DEFAULT` (ook zonder het woord `COLUMN`), tenzij het bestand een veld `contract` met de reden
  heeft.

## 0.36.9 — 2026-11-29 — Betalingenoverzicht bladert per 50 en kleine technische verbeteringen

- Het betalingenoverzicht toont 50 aanmeldingen per pagina, met Vorige en Volgende eronder. De totalen bovenaan (aantal, openstaand, te laat) tellen nog steeds de hele weergave; de Excel-export bevat alles.

Uit de technische audit van 29-11-2026 (T02, T03, T20, T21, T23).

- `/app/betalingen/`: de tabel toont één pagina (`?pagina=<n>`, 50 per pagina), zodat het scherm klein blijft als het
  bestand groeit; de totalen en de export gaan over de hele weergave.
- `server.js` geeft de diensten uit `services.js` in één keer door aan de CRM-router, en die aan Beheer; een nieuwe
  dienst hoeft niet meer op drie plekken te worden doorgegeven.
- `site/content.js`: gelijke aanroepen van `categories` en `upcomingTrips` die tegelijk lopen delen één query (de
  homepage vroeg de reistypes en de reizen meer dan eens op). Er wordt niets bewaard, dus een wijziging in het CRM staat
  meteen op de site.
- `node-html-parser` van 7 naar 9.
- Pagina's en blog delen één logica, zonder gedragswijziging (schermen, adressen, meldingen en auditacties zijn gelijk):
  - Nieuw `cms/drafts.js`: de opslag die voor pagina's en blogberichten gelijk was (concept wijzigen met controle op
    `draft_version`, versies, concept weggooien, offline/online, de eerste helft van publiceren, foto bij een adres,
    menu-item bij een adres) staat nu op één plek. `pages.js` en `posts.js` houden alleen hun eigen kolommen en regels.
  - Nieuw `cms/draft-routes.js`: de 404, audit, het afhandelen van een uitkomst en de routes bewerkscherm, publiceren,
    concept weggooien, versie terugzetten, offline/online en verwijderen zijn gedeeld; `page-routes.js` en
    `post-routes.js` leveren de teksten en hun eigen schermen.

## 0.36.8 — 2026-11-29 — Dubbele hulpfuncties en dode code opgeruimd

Uit de technische audit van 29-11-2026 (T14, T15, T16, T19; T08 en T13 vastgelegd in de documentatie). Geen
gedragswijziging voor gebruikers.

- Nieuwe map `app/src/shared/`: `text.js` (tekstinvoer, e-mailadres, id), `dates.js` (tijdzone, vandaag, opmaak van
  tijdstippen, `TODAY_SQL`) en `cli-env.js` (database-URL en hoofdsleutel voor de opdrachtregelhulpmiddelen). De
  kopieën in de modules zijn vervangen; `crm/input.js` is vervallen.
- `hashToken` staat in `security/tokens.js` (CRM en reizigersaccount), `isDuplicateSlug` en `slugBase` in
  `trips/slugs.js` (ook voor het FAQ-anker en de bestandsnaam van de deelnemerslijst); de sitemap gebruikt de
  XML-escape van de Excel-export en laat daardoor ook tekens weg die XML niet toestaat.
- Verwijderd: `formatLongDate`, de ongebruikte opmaak `.hero`, `.uppercase-text`, `.container--narrow` en
  `.crm-rights`, en 144 exports die geen ander bestand of test gebruikte.
- `docs/ARCHITECTUUR.md` beschrijft de bewuste kopieën in de database (aanmelding als momentopname, afbeeldingen van
  een reis).

## 0.36.7 — 2026-11-29 — Database dwingt meer regels zelf af

Uit de technische audit van 29-11-2026 (T01, T04, T06, T09, T10); voor gebruikers verandert er niets zichtbaars.

- Migratie 35: een reis heeft in de database hoogstens één reisleider (unieke index op `trip_guides.trip_id`; van een
  oude reis met meer reisleiders blijft de eerste staan). Vaste keuzes en bedragen krijgen een CHECK: geslacht en
  betaalkeuze van een aanmelding, geslacht van een persoon, de statussen in de historie van een aanmelding, de soort
  van een reistype of land, en geen negatieve bedragen bij reizen en aanmeldingen. Staat er onverhoopt een oude rij
  die niet voldoet, dan geldt de regel alleen voor nieuwe en gewijzigde rijen en start de app gewoon.
- Index op de statuswijzigingen (`booking_events`, nieuwste eerst) voor *recente activiteit* op het overzicht; het
  openstaande bedrag per reis telt alleen nog de aanmeldingen van de getoonde reizen op.
- Databasepool: tijdslimiet per query (`DATABASE_STATEMENT_TIMEOUT_MS`, standaard 30 seconden; migraties en de
  opdrachtregel vallen erbuiten) en de verbindingsnaam `avanta-app`.
- Transacties: valt de verbinding weg, dan krijgt de aanroeper de oorspronkelijke fout, sluit de pool die verbinding en
  stopt het proces niet meer op het foutsignaal van de verbinding.

## 0.36.6 — 2026-11-28 — Microsoft Clarity op de website, alleen na toestemming

- Bezoekersgedrag bekijken met Microsoft Clarity (heatmaps en opnames): vul in Beheer > Vindbaarheid > Statistieken en cookies het project-ID in. Clarity laadt pas als de bezoeker in de cookiebalk toestemming geeft, maskeert altijd wat er in formulieren staat en draait nooit op Mijn Avanta, het aanmeldformulier, online betalen of in het CRM.

- Nieuwe instelling `clarityProjectId` (groep Vindbaarheid, sectie *Statistieken en cookies*, leeg = uit).
- `site/analytics.js`: `activeClarityId`, `clarityAllowedOn` (niet op `/app/`, `/account/`, `/aanmelden/`,
  `/betalen/`) en `cspWith` met de Clarity-adressen (`www.clarity.ms`, `scripts.clarity.ms`, `*.clarity.ms`; geen
  `c.bing.com`).
- `public/js/analytics.js`: cookiebalk voor Google Analytics en Clarity samen; Clarity pas na toestemming met
  `consentv2` (alleen statistieken), `data-clarity-mask` op elk formulier, intrekken wist `_clck`/`_clsk` en laadt de
  pagina opnieuw. De bewaarde keuze noemt de diensten; een nieuwe dienst vraagt opnieuw om toestemming.
- Layout: `data-clarity` op `<body>`, cookiescript en knop *Cookie-instellingen* zodra één van beide actief is.

## 0.36.5 — 2026-11-25 — Ombouw naar Vue teruggedraaid

- De veelgestelde vragen in het CRM hebben weer de vertrouwde schermen, die meteen geladen zijn. De proef met de nieuwe schermen is gestopt.

- Ombouw naar Vue gestopt (besluit 25-11-2026): de merges van #150 (fase V1 en V2) en #151 zijn teruggedraaid. Weg:
  `app/web/` met de bouwstap `web` in het image en de CI-stappen van de frontend, het API-fundament onder `/app/api/`
  (`app/src/api/`, `faq-api.js`), het koppelpunt (`crm/web-bundle.js`, `/bundel/`), het scherm Beheer > Systeem >
  Bouwstenen en `zod`. De FAQ in het CRM heeft weer de schermen van de server (`faq-routes.js`).
- Stagingomgeving weg (besluit 25-11-2026): `deploy/staging/`, servertaak 002, de stand van staging bij Updates en
  onderhoud (#146), `develop-sync.yml` en de werkwijze met `develop` zijn teruggedraaid. Nieuwe servertaak
  `003-staging-verwijderen` haalt timer, containers, volumes, image en `/opt/apps/avanta-staging` van de server.

## 0.36.4 — 2026-11-25 — Oude FAQ-schermen van de server weg

- De veelgestelde vragen in het CRM werken alleen nog met de nieuwe schermen. De oude formulieren zijn weggehaald.

- `cms/faq-routes.js` geeft alleen nog de pagina's met het koppelpunt van de module `faq` (titel per scherm, 404 bij
  een onbekende vraag of categorie, zonder bundel de melding "niet beschikbaar"). De oude schermen en de POST-routes
  zijn weg; wijzigen loopt via `cms/faq-api.js`. Tests in `cms-faq.test.js` en `web-bundle.test.js` aangepast.

## 0.36.3 — 2026-11-25 — Opslaan en Verwijderen in één balk bij de FAQ

- Bij een vraag of categorie in de nieuwe FAQ-schermen staan Opslaan en Verwijderen nu samen in de balk onder het formulier: Verwijderen links, Opslaan rechts.

- `save-bar.vue` krijgt een slot `links` voor een tweede actie (`.crm-savebar-actions` in `crm.css`); de schermen
  `faq-question-screen.vue` en `faq-category-screen.vue` gebruiken het in plaats van een los blok Verwijderen, en de
  balk staat niet meer binnen het kader van de velden.

## 0.36.2 — 2026-11-25 — Veelgestelde vragen in de nieuwe schermen

- De veelgestelde vragen in het CRM werken nu met de nieuwe schermen: zelfde adressen en opmaak, wisselen zonder de pagina te herladen, en categorieën en vragen zet je met Omhoog en Omlaag op hun plaats.

- Nieuw: module `faq` in `app/web/src/modules/faq/` (overzicht, vraag toevoegen/wijzigen, categorie wijzigen) op de
  API uit `cms/faq-api.js`, met de bouwstenen uit V1. Proef van fase V2 van de ombouw naar Vue.
- `faq-routes.js`: de GET-routes geven het koppelpunt van de bundel `faq` als die er is (in het image altijd); zonder
  bundel blijven de schermen van de server werken. Een onbekend id blijft een 404 van de server.
- `web/src/shell/page-title.ts`: titel in tabblad en kop bij een wissel binnen een module.
- Design-controle: `app/web/src/modules/faq/` raakt alleen de schermen onder `/app/faq/`.

## 0.36.1 — 2026-11-25 — JSON-API voor de veelgestelde vragen

- Nieuw: `app/src/cms/faq-api.js`, de eerste module op de JSON-API (fase V2 van de ombouw naar Vue): onder
  `/app/api/faq/` het overzicht, vragen en categorieën lezen, toevoegen, wijzigen en verwijderen (categorie alleen
  leeg) en de volgorde van categorieën en van de vragen in een categorie (`PUT /faq/volgorde/`,
  `PUT /faq/categorieen/:id/volgorde/`). Recht `content`, dezelfde veldcontrole, opschoning en audit als de oude
  schermen, invoer eerst via een schema met `.strict()`, en een limiet van 60 wijzigingen per minuut per gebruiker.
- `faqs.js`: `reorderCategories` en `reorderQuestions` (alleen een volledige lijst zonder dubbele of vreemde id's;
  volgorde 10, 20, 30, …). Nieuwe auditactie `faq.volgorde-gewijzigd`.
- `createApiRouter` krijgt de database en de klok mee voor de modules.

## 0.36.0 — 2026-11-25 — Bouwstenen voor de nieuwe schermen (teksteditor, fotokiezer, uploaden)

- Het scherm Beheer > Systeem > Bouwstenen toont nu ook de teksteditor, de fotokiezer en het uploadveld van de nieuwe schermen.

- Frontend (`app/web/src/components/`): `rich-text-editor` (zelfde knoppen en opschoner als `public/js/rich-editor.js`
  via `rich-text-tools.ts`; geen `v-html`, inhoud alleen via DOM-knopen na `DOMParser` en de opschoner; link via een
  veld in plaats van een venster van de browser; HTML-code wijzigen; teller bij `maxlength`), `photo-picker`
  (keuzerondjes of vinkjes, zoeken zonder eigen formulier, bladeren, *Geen foto*, oude antwoorden genegeerd, alleen
  lokale adressen) en `upload-field` (soort, grootte en aantal vooraf, melding per veld van de server).

## 0.35.9 — 2026-11-25 — Bouwstenen voor de nieuwe schermen (lijsten, formulieren, meldingen)

- Het scherm Beheer > Systeem > Bouwstenen toont nu voorbeelden van de lijst, het filter, zoeken, bladeren, tabbladen, de opslaanbalk, formuliervelden, meldingen en het bevestigvenster.

- Frontend (`app/web/src/components/`): `data-table`, `status-badge`, `filter-tabs`, `search-field`, `pager-nav`,
  `tab-panels`, `save-bar`, `form-field`, `text-field`, `confirm-dialog` (modaal `<dialog>`) en `status-message`, met
  de opmaak en het gedrag van de bestaande schermen (`crm.css`, `crm/ui.js`, `public/js/crm.js`): kaarten op mobiel,
  `aria-current`, gekoppelde labels, hulp en fouten, focus terug na het venster, `role` alert of status.
- `beheer/routes.js`: commentaar weer bij de juiste regel (review van de vorige PR).

## 0.35.8 — 2026-11-25 — Eerste scherm in Vue in de bestaande schil (Bouwstenen)

- Nieuw onder Beheer > Systeem: *Bouwstenen*, het eerste scherm van de nieuwe opbouw van het CRM. Het toont de bouwstenen van de nieuwe schermen; verder verandert er niets.

- `crm/web-bundle.js`: leest het manifest van Vite per module (script, opmaak, voorladers) en tekent het koppelpunt
  `#crm-app`; `renderCrmPage` zet de koppen van de bundel in de `<head>` (`page.bundle`). De CSP blijft gelijk.
- `server.js` serveert `web/dist/assets/` onder `/bundel/assets/` (een jaar in de cache, het manifest nooit).
- `beheer/bouwstenen-routes.js`: `/app/beheer/bouwstenen/` (recht `systeem`) met de module `beheer`.
- Frontend: het koppelpunt krijgt `data-klaar` als het eerste scherm er staat; `npm run check:bundle` weigert `eval`,
  `new Function` en HTML in de uitvoer.
- Design-controle: de job `design` bouwt eerst de frontend en `check.js` wacht op `data-klaar`; `changed-screens.js`
  kent `app/web/` (fundament en bouwstenen, en modules via hun map op de server).

## 0.35.7 — 2026-11-25 — JSON-API als fundament voor de nieuwe schermen

- Nieuw: `app/src/api/` met de router voor `/app/api/` (in de schil van het CRM, na de sessie): vaste kop
  `X-Avanta-Api: 1`, herkomstcontrole en `application/json` bij schrijven tegen CSRF, `Cache-Control: no-store`,
  401/403 in JSON in plaats van een doorverwijzing, één foutformaat (ook 404, 413, 415, 429, 500 met foutcode en 503
  bij onderhoud) en invoer via zod met een melding per veld. `GET /app/api/sessie/` geeft naam, rol en rechten.
- Nieuwe afhankelijkheid: `zod` (alleen in de API-routes).
- Frontend: getypte client `app/web/src/api/client.ts` (zelfde herkomst, vaste kop, geen cache, 401 naar het
  inlogscherm, nette meldingen bij 403/404/429/503).

## 0.35.6 — 2026-11-25 — Fundament voor de nieuwe schermen van het CRM (Vue)

- Nieuw project `app/web/` voor de frontend van het CRM: Vue 3 + TypeScript, gebouwd met Vite, met een eigen bundel
  per module (`src/modules/<module>/main.ts`) en een manifest. `mountModule` start een module op het koppelpunt van de
  schil, met vue-router in history-modus onder het pad van de module (adressen blijven gelijk).
- Het image krijgt de bouwstap `web`; alleen de uitvoer (`web/dist/`) gaat het image in. Nog geen scherm gebruikt
  de bundel.
- CI controleert de frontend: ESLint met TypeScript en Vue (`v-html`, `innerHTML` en `eval` verboden), `vue-tsc`,
  Vitest met een dekkingsdrempel, een proefbouw en `npm audit`.
- Proef: de opschoner van de teksteditor (`public/js/rich-text-clean.js`) is in de frontend te importeren.

## 0.35.5 — 2026-11-25 — Staging toont zelf of ze is bijgewerkt

- Op de stagingomgeving toont Beheer > Systeem > Updates en onderhoud nu welke branch ze volgt, welke commit er draait, wanneer ze is bijgewerkt en wanneer er voor het laatst is gecontroleerd. Eerder stond daar de tekst van een server zonder updates.

- `system/system-update.js`: leest `staging.json` uit `STAGING_STATUS_DIR` (gesaneerd: branch, commits, tijdstippen); `beheer/update-routes.js` toont die stand in plaats van het updateblok.
- `deploy/staging/install-staging.sh` schrijft `status/staging.json` bij elke run (ook als er niets te doen is) en na elke uitrol; `compose.yml` koppelt de map alleen-lezen in de app.
- De slottekst van het script noemt de testgebruikers en het inlogadres in plaats van een installatiecode (staging heeft na de testdata al gebruikers).
- Tests: `test/system-update.test.js` en `tests/deploy-staging.test.js`.

## 0.35.4 — 2026-11-25 — Stagingomgeving voor de ombouw naar Vue

- Beheer > Systeem > Servertaken heeft een nieuwe taak: de stagingomgeving voor de ombouw naar Vue inrichten. Dat is een tweede opstelling naast de testomgeving, met een eigen database en alleen testdata.

- Servertaak `002-staging-inrichten` (`system/host-tasks.js`, `deploy/apps01/servertaken.sh`).
- `deploy/staging/`: `compose.yml` (project `avanta-staging`, eigen database en volumes, eigen imagenaam, nooit vindbaar, geen updatemappen), `.env.example` en `install-staging.sh` (volgt `develop`, anders `main`; eigen geheimen; neemt alleen naam en netwerk van de bestaande cloudflared over van de testomgeving; timer elke 15 minuten; terugval en overslaan bij een commit die niet start; testdata bij een lege database).
- Tests: `tests/deploy-staging.test.js` (nagebootste docker, curl en systemctl); het compose-bestand van staging valt onder de controle op vastgepinde images.

## 0.35.3 — 2026-11-24 — Typecontrole op alle bestanden (B08, deel 2)

- `// @ts-check` in de laatste 28 bestanden van `src/` en `tools/` (de bestanden die W28 tegelijk aanpaste en wat op hun
  typen leunt); alle meldingen opgelost zonder gedragswijziging (JSDoc-typen rechtgezet, ontbrekende opties aangevuld).
- `tsconfig.json`: `checkJs` staat aan, dus elk bestand onder `src/` en `tools/` wordt gecontroleerd, ook zonder de
  regel. De lijst met tijdelijke uitzonderingen in `test/ts-check.test.js` is weg.

## 0.35.2 — 2026-11-24 — Vaste inhoud helemaal in het CRM, JSON-terugval weg

- De fotogalerijen onder berichten en pagina's, de tags, het uitgelichte bericht, de link naar het oude blogarchief en de homepage staan nu in het CRM; de site gebruikt de losse bestanden van de import niet meer. Voor bezoekers verandert er niets.
- Een galerijblok kan nu ook als strook op volle breedte (zoals de galerij onder een reis).
- De link naar het oude blogarchief stel je in bij Beheer > Organisatie > Weblog.

- `site/content-transfer.js`: nieuwe delen `galerijen` (galerijblok met `weergave: strook` achteraan de blokken en het
  open concept; het bericht of de pagina krijgt `managed_in_crm`), `blog` (`copySiteTags`, instellingen
  `blogArchiveLabel`/`blogArchiveUrl` als ze afwijken van de standaard) en `homepage` (gepubliceerde blokpagina `/` met
  eerste versie, alleen als die nog niet bestaat). `start()` leest `site-content.json` en `homepage.json` eenmalig
  (`readSiteContentFile`, `readHomepageFile`) en laadt daarna de instellingen opnieuw.
- JSON-terugval verwijderd: geen `siteContent`/`homepage`-lezers meer in diensten, site, CRM en Beheer; reisleiders,
  tags, uitgelicht en galerijen alleen uit de database; offline homepage = `normalizeHomepage(null)`; onbekende tag 301
  naar `/blog/`. `json-store.js` leest alleen nog eenmalig (`readJsonFile`).
- Galerijblok: veld `weergave` (`tekst`/`strook`); `renderBlocks` zet een strook buiten `page-content`.
- Instellingen `blogArchiveLabel` en `blogArchiveUrl` (Organisatie, sectie Weblog), op de site via
  `res.locals.site.blogArchiveLink`.
- Fotobibliotheek *gebruikt in*: categorieën en tags van het blog erbij, JSON-bestanden eraf.
- Blog > Categorieën en tags: route `overnemen/` weg. Livegang: twee regels (homepage, alle delen overgezet).

## 0.35.1 — 2026-11-24 — Typecontrole op bijna alle bestanden (B08, deel 1)

- `// @ts-check` (JSDoc-typecontrole) in 138 bestanden van `src/` en `tools/` die het nog niet hadden; `tools/` valt
  nu ook onder `npm run typecheck`. Geen gedragswijziging: alleen JSDoc-typen rechtgezet (`object` → `any` of de echte
  vorm, ontbrekende opties en uitkomsten aangevuld) en een paar typeaanwijzingen.
- `crm/ui.js`: `renderTable` is generiek over het soort rij, zodat de cellen de velden van hun rij kennen.
- Nieuwe test `test/ts-check.test.js`: elk bestand in `src/` en `tools/` begint met `// @ts-check` en `@ts-nocheck` is
  niet toegestaan. De bestanden die tegelijk in W28 veranderen (28) volgen in deel 2.

## 0.35.0 — 2026-11-24 — Koppen van de lijstpagina's en galerij en volgorde van reisleiders in het CRM

- Nieuw scherm **Website > Lijstpagina's**: pas de kop (pretitel, titel, inleiding en foto) aan van Reizen, Reisleiders, Blog, Veelgestelde vragen en het aanmeldformulier.
- Bij een reisleider stel je nu zelf de **volgorde** in de lijst op de site in (Profiel > Volgorde) en beheer je de **galerij** onderaan zijn pagina (tabblad Foto's: foto's toevoegen uit de fotobibliotheek, volgorde wijzigen, weghalen, titel en subtitel).
- De bestaande koppen, volgorde en galerijen van de huidige site worden bij de update automatisch overgenomen; voor bezoekers verandert er niets.

- Migratie 34: tabel `list_headers` (beginwaarden = de teksten van de huidige site, `source` standaard/bestand/crm), `guides.gallery`/`gallery_title`/`gallery_subtitle` en `content_transfers`.
- `cms/list-headers.js` en `list-header-routes.js` (`/app/lijstpaginas/`, recht `content`, audit `lijstkop.gewijzigd`/`lijstkop.foto`); site en aanmeldformulier lezen de kop synchroon via `listHeaders.get(key)` (kopie in het geheugen, ververst bij elke wijziging en hooguit elke minuut).
- Reisleiders: `sort_order` in het profiel, lijst op de site en in het CRM op volgorde; galerij met toevoegen (meerdere foto's tegelijk), volgnummers/weghalen met vingerafdruk tegen een oude stand (409) en tekst; audit `reisleider.galerij`. `guideExtra` neemt de galerij uit de database.
- `site/content-transfer.js`: zet `site-content.json` per deel één keer over (koppen die nog standaard zijn; reisleiders: gegevens, galerij en volgorde van de huidige site); draait bij de start van de app en na de import.
- "Gebruikt in" van de fotobibliotheek kent de lijstkoppen en de galerij van reisleiders; Livegang toont koppen en reisleiders als klaar zodra ze in het CRM staan.

## 0.34.6 — 2026-11-24 — Servertaak schijf

- Nieuwe servertaak `schijf`: laat zien waar de schijfruimte op de server zit en ruimt na bevestiging de Docker- buildcache van de server op die een week niet gebruikt is. Te vinden onder Beheer > Systeem > Servertaken.

- `deploy/apps01/servertaken.sh schijf`: ruimte per onderdeel (schijf, Docker per soort, volumes van de eigen
  containers, back-ups, foto's, journal, `/var/log`); na bevestiging `docker builder prune --filter until=168h` en
  `docker image prune` op het label van de stack; de buildcache-opruiming geldt voor de hele server (geen labelfilter),
  dat staat in de bevestigingstekst. Uitleg in Beheer > Servertaken en README.

## 0.34.5 — 2026-11-24 — Uitkomst van de hersteltest breekt niet meer af

- In Beheer > Hersteltest staat de uitkomst ("Geslaagd", "Mislukt") weer op één regel.

- `beheer/restore-test-routes.js` en `crm.css`: de kolommen Uitkomst en Tabellen / rijen breken niet meer midden in een
  woord af; de toelichting krijgt de rest van de breedte.

## 0.34.4 — 2026-11-24 — Lichtere foto's op de homepage, het blog en in blokken

- Ook de homepage, het blog en pagina's in blokken laden nu kleinere versies van de foto's.

- Homepage: slider en inspiratie als achtergrond in de versie van 1600 px, bestemmingen 800 px; reiskaarten, blogberichten
  en "over ons" met `srcset`/`sizes` (`media/formats.js`).
- Blokken: afbeelding en media-met-tekst met `srcset`, banner (1600 px) en bestemmingen (800 px) als lichtere
  achtergrond.
- Losse foto's in opgeschoonde teksten worden opnieuw opgebouwd met `srcset` en `loading="lazy"` (alleen `src`, `alt` en
  numerieke `width`/`height` uit de opgeschoonde HTML).

## 0.34.3 — 2026-11-24 — Lichtere foto's op de site (WebP, srcset, lazy loading)

- Pagina's met veel foto's laden veel sneller, vooral de reisleiderspagina: de site laadt nu een passende, kleinere versie van elke foto en pas als die in beeld komt. De originele foto's blijven bewaard.

- Nieuw `media/formats.js`: achtergrondtaak die van elke importfoto WebP-versies van 400/800/1600 px maakt in
  `DATA_DIR/media/formaten/` en van een JPEG een opnieuw gecomprimeerde JPEG (maximaal 2000 px, mozjpeg), die onder het
  oude adres wordt uitgeserveerd als hij minstens 15% kleiner is. Eén foto tegelijk, stopt onder 1 GB vrije schijf,
  ruimt afgeleide bestanden van verwijderde foto's op; originelen en back-up ongewijzigd.
- Index in het geheugen met de beschikbare breedtes (ook van bibliotheekvarianten); `imageAttributes` geeft
  `src`/`srcset`/`sizes`, `sizedImageUrl` een passend adres voor een achtergrondfoto.
- Reisleiderslijst: portret als `<img loading="lazy">` met `srcset` in plaats van een achtergrondfoto (de lijst laadde
  alle portretten tegelijk, circa 11 MB). Ook reisleiderdetail, reisleider bij een reis, reiskaarten (zonder dubbele
  achtergrondfoto), galerijen en paginakop (versie van 1600 px) gebruiken de lichtere versies. Minder inline
  style-attributen (A22).

## 0.34.2 — 2026-11-24 — Hersteltest zegt waarom de app niet start

- Start de app niet op de teruggezette back-up, dan noemt de hersteltest nu de reden.

- `deploy/apps01/restore-test.sh`: start de wegwerp-app niet, dan geeft het script de reden door aan Beheer: de
  geheugenlimiet is bereikt (OOM), de app stopte met een eigen foutmelding (alleen een soort fout uit een vaste lijst, zoals "Starten mislukt: ECONNREFUSED"; andere tekst uit de melding nooit), of `/api/health` gaf binnen de wachttijd geen antwoord. Een gestopte app wordt niet
  meer de hele wachttijd geprobeerd.
- Geheugenlimiet van de wegwerp-app van 384 naar 768 MB: bij het starten zet de app alle foto's uit de database terug
  en na een minuut maakt hij een back-up, wat met de foto's in de database te krap was.
- `backup/restore-test.js`: de melding "De app start niet op de teruggezette database" krijgt de reden erachter.
- Tests voor de reden en de maskering van waarden.

## 0.34.1 — 2026-11-24 — Logboek in Beheer leesbaar

- Beheer > Logboek breekt woorden niet meer midden door: tijd, niveau en bron staan op één regel, het niveau als gekleurd label, en elke bron heeft een nette naam (ook in het filter). Op de telefoon staat elke regel als blok.

- `system/app-log.js`: `SOURCE_LABELS` en `sourceLabel()` met leesbare namen voor alle bronnen in het logboek
  (onbekende bron: hoofdletter); `beheer/log-routes.js` gebruikt ze voor de kolom Bron en het filter (alle bronnen,
  op naam gesorteerd).
- Niveau als label (`monitor-state--info|warn|error`); kolommen Tijd, Niveau en Bron zonder afbreking
  (`beheer-log__*` in `crm.css`), alleen de melding breekt lange woorden; onder 800 px een blok per regel.
- `backup/cli.js` (`decrypt`): het `.part`-bestand wordt synchroon geopend, zodat het opruimen na een snelle fout
  (verkeerde sleutel) niet meer kan voorlopen op het aanmaken; dat liet soms een `.part` achter (wisselende testfout).

## 0.34.0 — 2026-11-24 — Standaard 15 plaatsen bij een nieuwe reis

- Bij een nieuwe reis staat het aantal plaatsen vooraf op 15, het normale maximum aantal deelnemers. Kantoor past de standaard aan in Beheer > CRM > Reizen; bestaande reizen veranderen niet.

- Nieuwe instelling `tripDefaultCapacity` (Beheer > CRM, sectie Reizen; standaard 15, 1 tot en met 10000). `/app/reizen/nieuw/` vult *Aantal plaatsen* daarmee in (`defaultCapacity` in `trips/trip-routes.js`, terugval 15); de module Reisaanbod krijgt de instellingen mee.
- Testdata: alle reizen 15 plaatsen; aanmeldingen per reis passen daarbinnen, Wintersport Tirol blijft vol.

## 0.33.9 — 2026-11-24 — Leesbare code in cms/, trips/, media/ en tools/ (P6a.5)

- `cms/block-render.js` (nieuw): het tekenen van blokken staat nu los van `cms/blocks.js`, met één renderer per bloktype
  in `BLOCK_RENDERERS`; `blocks.js` houdt de velden, de controle en de samenvatting per blok (`BLOCK_SUMMARIES`).
- `cms/block-editor.js`: de zijkolom van pagina's en blog (concept, versies, zichtbaarheid) is gedeeld in
  `renderDraftStatus`, `renderRevisions` en `renderVisibilityActions`; `page-routes.js` en `post-routes.js` gebruiken
  die en tekenen hun tabbladen in eigen functies.
- `trips/trip-routes.js` en `trips/guide-routes.js`: veldbouwers, categoriegroepen, reisleiderkeuze en statusblok in
  eigen functies; `media/routes.js`: het opslaan van uploads in `storeFiles`.
- `services.js`: de back-updiensten in `createBackupServices`.
- Hulpmiddelen: `tools/import/parse.js` (`readTripFacts`, `readTripPrices`, `readTripGallery`),
  `tools/import/sanitize.js` (controle per attribuut in `cleanAttributeValue`, afbeelding en video-link apart) en
  `tools/layout-compare.js` (`compareElement`).
- ESLint bewaakt nu complexiteit (20) en bestandslengte (600) in alle app-code en hulpmiddelen; de lijst met nog na te
  lopen mappen is weg. De metingen van de design-controle blijven met een gemotiveerde uitzondering één functie, omdat
  Playwright ze als tekst naar de browser stuurt.
- Geen verandering in gedrag.

## 0.33.8 — 2026-11-24 — Leesbare code in site/, booking/, account/, mail/, contact/ en infobrief/ (P6a.4)

- `booking/fields.js`: `cleanFieldInput` en `formatProblem` uit `validateFields`.
- `booking/routes.js` en `booking/manual-routes.js`: het invoerelement van een veld in `renderFormControl` en
  `renderControl`.
- `infobrief/infobrief-routes.js`: de pagina van een infobrief is opgesplitst in concept (`renderConcept`) en verstuurd
  (`renderSent`), met de feiten in `infobriefFacts`.
- `mail/mailer.js`: `connectionAdvice` (uitleg bij een verbindingsfout) uit `mailFailure`.
- `site/layout.js`: `pageSettings` (waarden met standaarden) uit `renderPage`; `site/site-content.js`:
  `plainObject`, `normalizeGuides`, `normalizeTags` en `normalizeGalleries` uit `normalizeSiteContent`.
- ESLint bewaakt nu ook complexiteit (20) en bestandslengte (600) in deze zes mappen.

## 0.33.7 — 2026-11-24 — Leesbare code in beheer/, system/, backup/ en security/ (P6a.3)

- `beheer/routes.js`: het invoerelement van een instelling staat in `renderSettingInput`.
- `beheer/settings.js`: `normalizeUrl` (webadres controleren) en `planChanges` (wat een wijziging schrijft of
  terugzet) uit `validateText` en `update`.
- `beheer/update-routes.js`: versietabel (`renderVersionFacts`) en installatieblok (`renderInstallForm`) apart.
- `beheer/backup-routes.js`: lijst met back-ups in `renderBackupList`.
- `beheer/go-live-check.js`: regels die klaar of open zijn via `readinessRow`.
- `backup/restore-test.js`: `baseRun` en `rowDifferences` uit `evaluateRun`.
- `system/app-log.js`: `cleanDetails` uit `log`; `system/monitor.js`: `recordProblem` en `closeIncidents` uit `runOnce`.
- ESLint bewaakt nu ook complexiteit (20) en bestandslengte (600) in deze vier mappen.

## 0.33.6 — 2026-11-24 — Hersteltest zet ook een grote back-up terug

- De hersteltest van de back-ups slaagt weer nu de foto's in de database staan.

- `deploy/apps01/restore-test.sh`: de wegwerpdatabase staat in een eigen Docker-volume op schijf in plaats van tmpfs.
  tmpfs telt mee in de geheugenlimiet van de container (768 MB). Met de foto's in de database (enkele honderden MB)
  stopte de kernel PostgreSQL midden in het terugzetten ("server closed the connection unexpectedly").
- Containers, volume en netwerk van de test krijgen een label; het volume verdwijnt bij het opruimen, en resten van een
  afgebroken run (stroomuitval, kill) ruimt de volgende run eerst op, zodat er geen onversleutelde kopie achterblijft.
- `docs/avg/VERWERKINGSREGISTER.md`: de tijdelijke kopie tijdens de hersteltest beschreven.
- Test bewaakt dat de data niet weer in tmpfs komt en dat resten worden opgeruimd.

## 0.33.5 — 2026-11-24 — Leesbare code in crm/, persons/ en payments/ (P6a.2)

- `payments/payment-routes.js`: de betaalpagina is opgesplitst in losse tekenfuncties per blok (stand, aanmelding,
  bedragen, ontvangen betalingen, herinneringen, online betalen, formulieren); dezelfde HTML.
- `crm/login-routes.js`: het tellen van mislukte inlogpogingen (`countLoginAttempt`) en de actie in het auditlog
  (`failedLoginAction`) staan in eigen functies; limieten en volgorde ongewijzigd (tellen vóór de wachtwoordcontrole).
- `crm/qr-code.js`: `build` zet de vaste patronen en de data via eigen functies (zoekers en tijdlijnen, uitlijning,
  formaat en versie, data).
- `persons/person-routes.js`: de deelnemerslijst is opgesplitst in laden (`loadPersonList`) en tekenen
  (`renderPersonList`).
- ESLint bewaakt nu ook complexiteit (20) en bestandslengte (600) in `crm/`, `persons/` en `payments/`.

## 0.33.4 — 2026-11-24 — Maatstaf voor leesbare code en bewaking in ESLint (P6a.1)

- Maatstaf voor leesbare code vastgelegd in `docs/WERKWIJZE.md` (*Leesbare code*): namen, lengte en vertakkingen van
  functies, bestandslengte, opbouw van een routebestand en commentaar.
- ESLint bewaakt die maatstaf: `id-length` (één letter alleen voor `i`, `j`, `x`, `y`), `max-depth` 4, `max-params` 5
  en `max-nested-callbacks` 4 overal; `complexity` 20 en `max-lines` 600 per map zodra die in P6a is nagelopen
  (`P6A_NOG_NALOPEN` in `app/eslint.config.js`).
- De bestaande overtredingen opgelost zonder gedragswijziging: korte namen hernoemd (vergelijkers, testcontext,
  scrypt-parameters), `fieldControl` en het tekstvak van het reisformulier krijgen hun opties als object, de
  wachtwoordbevestiging in Beheer, de foto- en herhaalvelden van blokken en de import van alleen de vaste inhoud staan
  in eigen functies.

## 0.33.3 — 2026-11-24 — Overstap naar Express 5

- De app draait op Express 5 (was 4). Routes met een patroon per parameter (`:id(\d{1,9})`), die Express 5 niet meer
  kent, lopen via de nieuwe hulpfunctie `routePath` (`src/route-path.js`): een reguliere expressie met benoemde groepen,
  hoofdletterongevoelig en met een optionele `/` aan het eind, zodat elke URL zich gedraagt als voorheen.
- `req.body` begint per verzoek als leeg object; Express 5 laat het anders leeg als er geen formulier is ingelezen.
- Downloads van back-ups hebben de bestandsnaam nu zonder aanhalingstekens in `Content-Disposition` (geldig volgens
  RFC 6266).
- Tests voor `routePath`, het doorvallen naar een volgende route, afgewezen promises naar de foutafhandelaar en een
  POST zonder inhoud.

## 0.33.2 — 2026-11-24 — Hersteltest herkent een afgebroken pijp en wacht op de echte database

- `deploy/apps01/restore-test.sh`: stopt `pg_restore` bij een fout, dan kan `docker compose exec` zelf door SIGPIPE
  stoppen (code 141, zonder melding). Dat werd als "Ontsleutelen mislukt" gemeld. Het ontsleutelen is nu alleen de
  oorzaak bij een eigen fout van `cli.js` (geen EPIPE), of als `pg_restore` slaagde of alleen te weinig invoer kreeg;
  anders staat de fout van `pg_restore` in de melding. Zonder eigen melding staat de afsluitcode erbij.
- De wegwerpdatabase telt pas als gereed als hij via TCP bereikbaar is: de tijdelijke server van het opstartscript van
  het image luistert alleen op de socket en stopt daarna weer.
- Tests voor beide gevallen in `app/test/backup.test.js`.

## 0.33.1 — 2026-11-24 — Alle landen van de wereld bij Reistypes en landen

- Bij Reistypes en landen staan nu alle landen van de wereld, met hun Nederlandse naam en landcode. Bestaande landen houden hun naam, adres, reizen en foto's.
- De overgebleven lege categorieën uit de oude site (Bestemming, Type, NaN, nederland en de tweede Saudi Arabië) zijn opgeruimd; het oude adres van de dubbele Saudi Arabië verwijst door.
- Bij een reis staat boven de landen een zoekveld, zodat je een land snel vindt.

- Migratie 33 (`033-website-alle-landen.js`): kolom `trip_categories.iso_code` (uniek, twee hoofdletters) en de vaste
  lijst van alle 249 ISO 3166-1-codes plus Kosovo (XK). Eerst gaan ongebruikte restcategorieën weg (plaatshouders, namen
  zonder hoofdletter, dubbelingen met een 301 naar de categorie die blijft); dan krijgen bestaande landen hun code
  (herkend op slug of naam en op andere namen zoals `vs`, `saudi-arabie`, `macedonie`), en daarna komen de overige
  landen erbij (slug uit de naam; bezet door een reistype: met de code erachter).
- CRM: kolom *Code* bij de landen en *Landcode (ISO)* op de pagina van een land; zoekveld boven de landen bij een reis
  (`data-checklist-filter` in `public/js/crm.js`; aangevinkte landen blijven zichtbaar; zonder JavaScript de hele lijst).
- Sitemap: alleen reistypes en landen met komende gepubliceerde reizen of eigen inhoud; `llms.txt`: alleen landen met komende reizen of op de
  homepage.
- Tests: `countries-migration.test.js` (lijst en migratie op een database zoals na de import); tests die zelf landen
  maken, beginnen zonder de landenlijst.

## 0.33.0 — 2026-11-24 — Infobrief aan de deelnemers van een vertrek

- Kantoor stuurt de infobrief nu vanuit het CRM (Boekingen > Infobrieven): kies het vertrek, schrijf de tekst met de teksteditor, bekijk het voorbeeld, stuur een testmail naar jezelf en verstuur hem naar alle deelnemers (en de ouder of voogd van deelnemers onder de 16). Per infobrief zie je daarna aan wie hij is verzonden, met een export naar Excel.

- Nieuwe module `app/src/infobrief/` met migratie 32 (`infobrieven`, `infobrief_recipients`), recht `infobrief`
  (beheerder, kantoor) en menu-item *Infobrieven*.
- Versturen in de achtergrond (`sender.js`): rondes elke 15 seconden, limiet per minuut in Beheer > E-mail > Infobrief
  (`infobriefPerMinute`, standaard 20). Nooit dubbel: één keer van concept naar verzenden onder `FOR UPDATE`, unieke
  sleutel per ontvanger, *bezig* vóór het versturen en *niet zeker verzonden* na een herstart. Alleen mislukte kunnen
  opnieuw.
- Geen e-mailadressen in de wachtrij of op het scherm: het adres wordt pas bij het versturen opgezocht (persoon, anders
  formulier; de ouder uit het versleutelde blok). Hetzelfde adres krijgt de brief één keer.
- Mailvoorbeeld in een frame met een eigen, strenge CSP; testmail naar het eigen adres (limiet 10 per 10 minuten);
  verzendoverzicht als .xlsx; alle acties in het auditlog.
- `mail/rich-text.js`: opgemaakte tekst naar e-mail (opnieuw opschonen, volledige adressen, inline stijlen, platte
  tekst); `renderMail` kent `richHtml`/`richText`.

## 0.32.2 — 2026-11-24 — Wat is er nieuw: de wijzigingen per versie in het CRM

- In het CRM staat in het menu onder je naam (rechtsboven) nu *Wat is er nieuw*: per versie, de nieuwste bovenaan, wat er in de app is veranderd. Beheerders kunnen per versie ook de technische details openklappen.
- Lange nieuwspunten in de releasenotes worden niet meer halverwege afgekapt; de afgekapte punten van eerdere versies zijn aangevuld.

- Nieuw `crm/whats-new.js` (leest `app/CHANGELOG.md` met cache op wijzigtijd: per versie titel, datum, nieuws en technische punten; weergave met `code`, vet en cursief, alles ge-escapet) en `crm/whats-new-routes.js` (`/app/wat-is-er-nieuw/`, `requireLogin`, technische details alleen met recht `systeem`). Link in het gebruikersmenu (`crm/layout.js`).
- `Dockerfile`: `CHANGELOG.md` gaat mee in het image.
- `tools/release-notes.js`: een ingesprongen vervolgregel van een nieuwspunt hoort bij dat punt (viel eerder weg). Afgekapte nieuwspunten in `app/CHANGELOG.md` aangevuld uit de oorspronkelijke fragmenten (correctie, evenveel regels).
- Design-controle: `crm/whats-new*` → scherm `/app/wat-is-er-nieuw/`.

## 0.32.1 — 2026-11-24 — Hersteltest noemt de stap die echt mislukte

- Mislukt de hersteltest, dan staat in Beheer nu de echte oorzaak: de fout van het terugzetten of de reden waarom het ontsleutelen mislukte, in plaats van steeds "Ontsleutelen mislukt".

- `deploy/apps01/restore-test.sh`: stopt `pg_restore` bij een fout, dan eindigt het ontsleutelen met een gesloten pijp
  (EPIPE) en werd dat als oorzaak gemeld. Nieuwe functie `restore_failure` kiest de echte oorzaak: het ontsleutelen
  alleen bij een andere fout dan EPIPE, anders de foutregel van `pg_restore`. De melding van `cli.js decrypt` (eigen
  tekst, geen gegevens uit de back-up) komt nu ook in de uitslag.
- Test op de keuze van de oorzaak in `app/test/backup.test.js`.

## 0.32.0 — 2026-11-24 — Teksteditor (WYSIWYG) voor blokken en reisomschrijving

- Tekstblokken, de reisomschrijving, reistypes en landen, reisleiders en FAQ-antwoorden bewerk je nu in een teksteditor: je ziet de tekst zoals op de site, Enter begint een nieuwe alinea en kopjes, vet, cursief, lijsten, citaat en links zet je met de knoppen. Geen `<p>` of `<br>` meer typen; met de knop *HTML* kan het nog wel.
- Een reis met een lange omschrijving of veel velden opslaan gaf soms een fout; dat is opgelost.

- Nieuwe eigen teksteditor zonder externe bibliotheek: `public/js/rich-editor.js` (contenteditable met knoppenbalk, plakken opgeschoond, HTML-weergave) en `public/js/rich-text-clean.js` (opschoner met dezelfde allowlist als `sanitizeHtml`, ook in Node getest). Zet zich op elk `textarea.cms-richtext`; zonder JavaScript blijft het tekstvak. Vervangt de oude opmaakknoppen in `crm.js`.
- Reisomschrijving (`/app/reizen/`) en tekst van reistypes en landen gebruiken de editor; nieuwe uitleg `RICHTEXT_HELP`.
- Formulieren onder `/app/reizen/` en `/app/reistypes-en-landen/` krijgen een eigen limiet (512 kB, 400 velden); de algemene limiet van 20 velden liet het opslaan van een reis mislukken.
- Bij velden met een maximum (reisleiders, FAQ) toont de editor een teller met de lengte van de HTML.
- Server-side opschoning (`sanitizeHtml`) ongewijzigd.

## 0.31.4 — 2026-11-24 — Mobiele site gelijk aan de huidige site, opschonen in Beheer netjes en één keer per dag

- De zoekfilters op de homepage en het reisaanbod zien er op de telefoon weer uit als op de huidige site: geen kaders, alles links uitgelijnd, de schakelaar Nieuwe reizen op één lijn en de menuknop met stevige streepjes.
- Reispagina: de kenmerken zijn weer vakjes met alleen het icoon, en de tekst springt op de telefoon in zoals op de huidige site. Reiskaarten: Bijkomende kosten staat links onder de prijs.
- Reisleider: het citaat staat tussen aanhalingstekens en de afstanden rond naam, woonplaats en jaar zijn gelijk aan de huidige site.
- Beheer > AVG en bewaartermijnen: het bevestigingsvinkje staat boven de knoppen, en Voorbeeld berekenen en Nu opschonen staan op één lijn.
- De automatische AVG-opschoning draait echt één keer per dag; eerder startte elke herstart van de app (bij elke update) een extra ronde.

- `site.css`: zoekfilter op ≤ 768 px zonder rand en zonder binnenmarge (label, icoon en schakelaar tegen de linkerrand,
  pijltje tegen de rechterrand, geen witruimte onder het derde keuzevak, 22 px boven de zoekknop); `.filter__select-info`
  19 px van de schakelaar; `.menutoggle__open` lijndikte 2,3.
- Reisdetail: de tekstkolom-correctie uit de designcontrole teruggedraaid (op de huidige site springt de tekst in);
  op mobiel `padding: 0 15px` voor `.page-content__text`. Kenmerken (`.trip-types--compact`): vakjes van 60 px met alleen
  het icoon (30 px), die doorlopen op een volgende regel; de naam staat in `title` en voor schermlezers.
- Reiskaart op mobiel: `Bijkomende kosten` en de actiedatum links uitgelijnd.
- Reisleider: `quoteText` (`site/trip-view.js`) zet het citaat tussen “ en ” (zonder dubbele aanhalingstekens);
  `.guide__name` regelhoogte 1, citaat op mobiel 15 px marge onder; correcties op naam, statistieken en jaar uit de
  designcontrole teruggedraaid; stempel op ≤ 1024 px op `right: -40px` en 100 px, zoals de huidige site.
- Beheer > AVG: bevestigingsvinkje in een eigen formulier (`.beheer-confirm`) boven de rij knoppen; *Nu opschonen*
  hoort er via `form=` bij.
- `persons/retention.js`: de planner controleert elk uur (`tick`) en start alleen een dagelijkse ronde als de vorige
  dagelijkse ronde in `retention_runs` minstens 23 uur geleden begon, ook over een herstart heen.

## 0.31.3 — 2026-11-24 — Eigen databaserol voor de app

- apps01 en nieuwe servers: de app verbindt als `avanta_app` in plaats van als de superuser `avanta`. De rol is
  eigenaar van de database en het schema (migraties blijven werken), maar mag geen rollen of databases maken en geen
  bestanden of programma's op de databaseserver gebruiken (A08).
- `install.sh` maakt `APP_DB_PASSWORD` aan in `.env` en richt de rol bij elke installatie en update in met
  `deploy/apps01/app-rol.sql` (herhaalbaar; bestaande tabellen, reeksen, typen en functies gaan over naar de rol).
  Er is geen handmatige stap op de server nodig. Back-ups en herstellen werken als `avanta_app`, ook met oude back-ups.

## 0.31.2 — 2026-11-24 — Tabellen bij een betaling met het toetsenbord te scrollen

- CRM > Betalingen > aanmelding: de tabellen *Bedragen* en *Ontvangen betalingen* krijgen de toetsenbordfocus en een
  naam, zodat je ze op een smal scherm ook zonder muis kunt scrollen (axe `scrollable-region-focusable`, WCAG 2.1.1).

## 0.31.1 — 2026-11-24 — Sleutelrotatie voor de hoofdsleutel

- Kluis (`security/vault.js`): nieuw formaat `v2.<sleutel-id>.…`; leest ook met vorige sleutels
  (`AVANTA_MASTER_KEY_PREVIOUS` of `DATA_DIR/master-key.previous`). Het oude formaat `v1` blijft leesbaar.
- `security/key-rotation.js` en `key-rotation-cli.js` (`status`, `herversleutelen`): personen (blokken en `match_key`),
  oude aanmeldingen, tweestapsgeheimen en geheime instellingen opnieuw versleuteld, in porties en zonder gelijktijdige
  wijzigingen te overschrijven; auditregel *Hoofdsleutel geroteerd*.
- Na een rotatie blijven werken: zoeken van dezelfde persoon (match_key met de vorige sleutel), back-ups en hersteltests
  van vóór de rotatie (sleutel op id), betaallinks in verstuurde mails.
- apps01: `servertaken.sh sleutel-roteren` (back-up, nieuwe sleutel in `.env`, herstart, opnieuw versleutelen); procedure
  in `docs/DRAAIBOEK-VPS-VERHUIZING.md` §8 (A13).

## 0.31.0 — 2026-11-24 — Hersteltest zet de back-up weer terug

- De wekelijkse hersteltest van de back-ups slaagt weer en toont bij een mislukking de echte foutmelding van het terugzetten.

- `deploy/apps01/restore-test.sh`: `pg_restore` met `--clean --if-exists`, net als bij een echt herstel
  (`restore-backup.sh`). De dump van één schema bevat `CREATE SCHEMA public`, wat botste met het lege schema `public`
  van de wegwerpdatabase ("schema public already exists") en de hele transactie afbrak.
- Een mislukt terugzetten zet de eerste foutregel van `pg_restore` in de uitslag en de melding van de bewaking; waarden
  tussen aanhalingstekens die geen tabel-, kolom- of schemanaam zijn worden weggelaten en DETAIL/CONTEXT-regels niet
  overgenomen (geen persoonsgegevens in meldingen). Het hostlog krijgt alle fout- en waarschuwingsregels, op dezelfde
  manier geschoond.
- Test: de back-up wordt teruggezet met de opties uit het hostscript in een nieuwe database waarin het schema al bestaat.

## 0.30.9 — 2026-11-24 — Actions en images vastgepind, image-scan en SBOM

- Alle GitHub Actions op een volledige commit-SHA en alle container-images (workflows, `app/Dockerfile`,
  `docker-compose.yml`, `deploy/apps01`) op een digest; `tests/vastgepind.test.js` bewaakt dat, Renovate houdt ze bij
  (`helpers:pinGitHubActionDigests`, `docker:pinDigests` en een eigen regel voor images in `docker run`).
- CI (job `image`) scant het image met Trivy (HIGH/CRITICAL met oplossing laat de job falen; uitzonderingen in
  `app/.trivyignore`) en bewaart een SBOM (CycloneDX). `release.yml` scant vóór het pushen en zet SBOM en herkomst als
  attestatie bij het image in GHCR.
- De geheimenscan (`secrets`) wordt een verplichte controle in de ruleset (A12, A26).

## 0.30.8 — 2026-11-24 — Toegankelijkheidscontrole met axe in de design-controle

- `tools/design-check/accessibility.js`: axe-core (WCAG 2.1 A en AA) per pagina en breedte, aan te zetten met
  `check.js --axe`. Impact critical/serious is ernst hoog en laat de CI-job `design` falen; moderate/minor staat als
  laag in het rapport. axe wordt via `page.evaluate` geladen, de CSP van de app blijft streng.
- CI (job `design`) draait de controle altijd met `--axe` op de gewijzigde schermen; axe-core wordt daar naast
  Playwright geïnstalleerd, geen dependency van de app.
- Nulmeting 24-11-2026 op 70 schermen (site, account, CRM, Beheer): alleen kleurcontrast van de huisstijl en links in
  lopende tekst in het CRM; die tellen tot de oplossing (wachtlijst W26) als midden (A20).

## 0.30.7 — 2026-11-24 — Lijsten in het CRM blijven tabellen voor schermlezers

`crm/ui.js` `renderTable`: expliciete rollen (`table`, `rowgroup`, `row`, `columnheader`, `cell`), zodat de
tabelsemantiek en de kolomnamen behouden blijven in de kaartweergave op mobiel (`display: block`; Safari/VoiceOver).
Tests bijgewerkt (`crm-ui`, `crm-audit`, `dashboard`, `trips`, `beheer-livegang`).

## 0.30.6 — 2026-11-24 — Publieke site netjes uitgelijnd en import zonder restcategorieën

- Reizen met een actieprijs: 'Bijkomende kosten' en '* Bij boeking voor …' staan niet meer over elkaar.
- Reisleiderpagina: label en waarde ('Bij Avanta sinds 2026') staan los van elkaar en de naam raakt de lijn niet meer; op de telefoon steekt de pagina niet meer buiten het scherm.
- Homepage: in het zoekfilter staat 'Maak jouw keuze' weer helemaal in beeld; op de telefoon hebben de keuzevakken een binnenmarge.
- Reisdetail: terug-link en tekst beginnen op dezelfde lijn als de titel; bij de kenmerken staat de naam naast elk icoon.
- Op de telefoon zijn links in de reisgegevens en het telefoonnummer op Contact beter te raken.
- Een nieuwe import van de huidige site neemt restcategorieën ('Bestemming', 'Type', 'NaN', 'nederland', dubbel 'Saudi Arabië') niet meer over.

Designbevindingen W18–W21, het site-deel van W22 en W25 uit de designcontrole van 23-11-2026.
- `site.css`: prijsblok (`trip__additional-costs`/`trip__offer-date` volle breedte, regelhoogte 1,5), reisleider
  (`guide__year` zonder negatieve marge, ruimte boven `guide__stats`, `.page-content` in een flex-kolom met
  `min-width: 0`, stempel binnen het scherm), zoekfilter (breedtes per vak vanaf 1025 px, binnenmarge op mobiel),
  reisdetail (terug-link en tekstkolom op de rand van de titel), kenmerken als raster met icoon en naam, klikdoelen
  ≥ 24 px (reisgegevens) en 44 px (telefoonnummer) op mobiel.
- `site/trip-view.js`: `compactTripTypes` toont de naam zichtbaar (`trip-type__label`) in plaats van alleen voor
  schermlezers.
- `tools/import-wordpress.js`: `withoutLeftoverCategories` slaat ongebruikte plaatshouders, namen zonder hoofdletter en
  dubbelen van een gebruikte categorie over; bestaande rijen ruimt kantoor op in Reistypes en landen.

## 0.30.5 — 2026-11-24 — CRM netjes uitgelijnd op desktop en mobiel

- Lijsten in het CRM (aanmeldingen, deelnemers, betalingen, reizen) tonen op de telefoon elke regel als kaart met alle gegevens, in plaats van een tabel waar je zijwaarts door moest scrollen.
- De knop Zoeken staat even hoog en op één lijn met de zoekvelden.
- Vinkjes staan voor hun tekst (Persoon wissen, Deelnemerslijsten en andere formulieren).
- Op het Overzicht past de tabel Komende vertrekken weer in zijn kolom; lange reisnamen lopen door op een tweede regel.
- Op de telefoon wordt de paginatitel niet meer afgekapt in de kopbalk; reiscodes en datums breken niet meer midden in.
- Betalingen: de knop Herinnering sturen staat onder de uitleg en de totaalregel loopt over de hele rij.
- De status van een aanmelding bij een deelnemer staat als gekleurd label, net als in de lijst Aanmeldingen.
- Beheer: gelijke afstanden tussen de secties op de startpagina.

Designbevindingen W13–W17, W22 (CRM-deel), W23 en W24 uit de designcontrole van 23-11-2026.
- `crm/ui.js` `renderTable`: `data-label` per cel, klassen `crm-table--cards` en kolomoptie `wrap` (`crm-wrap`); onder
  800 px in `crm.css` als kaarten.
- `crm.css`: knop in `.crm-search` 40 px (mobiel 44 px), `label.choice` met vinkje links, `tfoot` met doorlopende
  achtergrond, groepstitels zijbalk 12 px, kruimelpad verborgen op mobiel (titel staat als kop op de pagina),
  klikdoelen ≥ 24 px (terug naar het CRM, feitenlijsten, Gebruikt op), vaste sectie-afstand in Beheer, `.crm-nowrap`.
- Overzicht: kolom Reis mag afbreken, reiscode niet; reiskop: code, datum en plaatsen elk zonder afbreken.
- Deelnemer: status als `renderStatus`; nieuwe gebruiker: Annuleren als knop; betaling: knop Herinnering sturen op
  een eigen regel.

## 0.30.4 — 2026-11-24 — ESLint, typecontrole op de JSDoc en een dekkingsdrempel in CI

- ESLint (aanbevolen regels plus `eslint-plugin-security`) in `app/eslint.config.js`; `npm run lint` draait in CI. Alle
  meldingen opgelost: ongebruikte variabelen en toewijzingen weg, foutoorzaak (`cause`) doorgegeven bij opnieuw gegooide
  fouten, uitzonderingen alleen per regel met reden.
- Typecontrole op de JSDoc met TypeScript (`npm run typecheck`, `app/tsconfig.json`): bestanden met `// @ts-check`
  bovenaan worden gecontroleerd; 40 bestanden doen al mee (o.a. kluis, netguard, limieten, database, Excel-schrijver).
  Nieuwe bestanden krijgen de regel altijd.
- CI draait de tests met dekkingsmeting en een drempel (`npm run test:coverage`: regels 95%, takken 85%, functies 93%).
- Geen gedragswijziging in de app (A19).

## 0.30.3 — 2026-11-24 — Auditlog filteren en exporteren naar Excel

- Het auditlog in Beheer heeft nu filters: op gebruiker (ook systeem of onbekend), actie, soort record, recordnummer en periode. Een record met een eigen pagina is aanklikbaar en de filters blijven staan bij het bladeren.
- Met **Excel (.xlsx)** exporteer je dezelfde selectie, met een tweede blad dat vermeldt welke filters zijn gebruikt, door wie en wanneer. Een export komt zelf ook in het auditlog.

Pakket P4.4 (bevinding F06).
- `crm/audit-log.js` (filters, `auditWhere` met parameters en hele dagen in Europe/Amsterdam, pagina's op id, export met
  maximum van 50.000 regels, werkboek) en `crm/audit-routes.js` (`/app/auditlog/` en `/app/auditlog/export.xlsx`,
  recht `gebruikers`, 10 exports per 10 minuten per gebruiker, 422 boven het maximum); de oude route uit `crm/users.js`
  is vervallen.
- Migratie 31: indexen `audit_log (user_id, id)`, `(action, id)` en `(entity_id, id)`; de keuzelijst *Soort record* komt uit `ENTITIES` in plaats van uit het log.
- Opmaak `.crm-audit-filter` in `crm.css`; design-controle koppelt `crm/audit-*` aan `/app/auditlog/`.

## 0.30.2 — 2026-11-24 — Zoeken over het hele CRM vanuit de kopbalk

- Bovenin het CRM staat nu een zoekveld (op de telefoon een zoekknop). Je zoekt in één keer in aanmeldingen, deelnemers, berichten, reizen, reisleiders, pagina's, blog, veelgestelde vragen en gebruikers, en ziet per onderdeel de eerste vijf treffers. Je vindt alleen wat je ook mag openen.

Pakket P4.3 (bevinding B03).
- `crm/search.js` (`SEARCH_SOURCES`: per bron het recht, vaste SQL, link en toelichting; `searchCrm` met
  `searchPatterns`) en `crm/search-routes.js` (`/app/zoeken/`, 403 zonder doorzoekbare bron).
- Kopbalk (`crm/layout.js`): zoekveld met de zoekterm, op ≤ 800 px een knop naar de zoekpagina; opmaak in `crm.css`.
- Design-controle: `crm/search*` koppelt aan `/app/zoeken/?q=test`.

## 0.30.1 — 2026-11-24 — Aanmelding handmatig invoeren in het CRM

- Kantoor kan een aanmelding die per telefoon, mail of op papier binnenkomt zelf invoeren: knop **Aanmelding invoeren** bij Aanmeldingen. Eerst kies je de reis, daarna vul je dezelfde gegevens in als op het aanmeldformulier van de site, met dezelfde controles (ook de toestemming van een ouder of voogd onder de 16).
- Je kiest hoe de aanmelding binnenkwam; dat staat daarna in de historie. De bevestiging aan de deelnemer gaat alleen als je dat aanvinkt.

Pakket P4.2 (bevinding F02).
- `booking/manual-routes.js`: `/app/aanmeldingen/nieuw/` (recht `aanmeldingen` plus `deelnemers.wijzigen`,
  `gegevens.identiteit`, `gegevens.gezondheid`); velden uit `FIELD_GROUPS` met `validateBooking`, kerkgenootschap alleen
  met `gegevens.religie` (anders genegeerd), bron en toelichting naar `booking_events`, audit `aanmelding.handmatig`,
  bevestiging naar keuze; een bestaande aanmelding voor dezelfde reis, e-mail, achternaam en voornamen houdt het opslaan tegen
  (409, onder het slot op de reis) tot *Toch opslaan* is aangevinkt. Formuliergrootte voor dit pad in `crm/routes.js` gelijk aan `/aanmelden/`.
- `booking/save-booking.js`: het opslaan (slot op de reis, persoon, aanmelding, bedragen, toestemmingen, nieuwe
  referentie bij een botsing) uit `booking/routes.js` gehaald en gedeeld; gedrag van het formulier ongewijzigd.
- `server.js` geeft `notifications` door aan het CRM.

## 0.30.0 — 2026-11-24 — Berichten van het contactformulier afhandelen in het CRM

- Nieuw in het CRM onder Boekingen: **Berichten**. Hier staan de vragen die via het contactformulier binnenkomen, met een teller in het menu voor het aantal nieuwe berichten.
- Per bericht zie je de tekst, de afzender (met knop om te mailen of te bellen) en de reis waar de vraag over gaat. Met *Afhandelen* leg je vast dat het beantwoord is, eventueel met een korte notitie; een afgehandeld bericht kan weer op nieuw, en spam kun je verwijderen.

Pakket P4.1 (bevinding F01).
- Migratie 30: `contact_messages` krijgt `handled_at`, `handled_by` (gebruiker, `ON DELETE SET NULL`), `note` en een
  controle op de status (`nieuw`, `afgehandeld`).
- Nieuw recht `berichten` (beheerder, kantoor) en schermen `/app/berichten/` in `contact/messages.js` en
  `contact/message-routes.js` (ingang `contact/index.js`): lijst met filter en zoeken, afhandelen met notitie,
  weer openen en verwijderen met bevestiging, met audit (`bericht.afgehandeld`, `bericht.heropend`,
  `bericht.verwijderd`) en 409 bij een verouderde stand.
- `crm/menu-counters.js`: tellers naast menu-items (`counter` in `CRM_MENU`), alleen bij een GET en met het recht.

## 0.29.9 — 2026-11-24 — HSTS-preload als instelling voor na de livegang

- Beheer > Toegang en beveiliging heeft een schakelaar *HSTS-preload*. Zet hem pas aan na een stabiele periode na de livegang; de controle voor de livegang toont hem als stap voor later.

- `server.js`: `hstsValue()` stuurt `max-age=63072000; includeSubDomains; preload` alleen als `hstsPreload` aan staat, de site live is (`seoIndexing`) en het verzoek op de host van het basisadres (`siteUrl`) binnenkomt; anders blijft het `max-age=31536000`. De testomgeving (altijd noindex, eigen host) krijgt nooit `preload`. De kop wordt pas gezet na `settings.ready()`, dus ook het eerste verzoek na een start volgt Beheer; de instelling heeft geen omgevingsvariabele.
- Nieuwe instelling `hstsPreload` (sectie *HSTS-preload* in Toegang en beveiliging, bevestiging bij aanzetten) en een regel in de controle voor de livegang (`later` tot hij aan staat).
- Tests voor alle voorwaarden, de livegangregel en een integratietest via de echte app (`test/hsts-preload.test.js`); `docs/GO-LIVE.md` §4.5 beschrijft de stappen (subdomeinen, kale domein, hstspreload.org).

## 0.29.8 — 2026-11-24 — Art. 9-gegevens van het oude formulier opruimen

- Kerkgenootschap en medische bijzonderheden uit aanmeldingen van het oude formulier worden niet meer overgenomen en, waar dat eerder wel gebeurde, gewist: het oude formulier vroeg daar geen losse toestemming voor.

- `persons/persons.js`: `backfillPersons` neemt `church` en `particulars` niet meer over en legt geen regel `oud-formulier, geen losse art. 9-toestemming` meer vast; nieuwe `purgeLegacyArt9` wist bij het starten de blokken met zo'n regel (behalve bij een latere echte toestemming van dezelfde soort) en trekt die regels in (bevinding A10). `backfillPersons` geeft nu ook `purged` en `purgeFailed` terug, alleen als aantallen in het log; een fout bij één persoon houdt de opschoning van de anderen niet tegen; per opgeschoonde persoon een auditregel `deelnemer.art9-oud-formulier.gewist` (door het systeem, zonder gegevens).
- `persons/participant-lists.js`: een toestemming uit het oude formulier telt ook in de deelnemerslijst nooit als toestemming.

## 0.29.7 — 2026-11-24 — Toestemming van ouder of voogd bij deelnemers onder de 16

- Is een deelnemer op de dag van aanmelden jonger dan 16, dan vraagt het aanmeldformulier de gegevens en de toestemming van een ouder of voogd. De ouder krijgt een eigen bevestiging per mail.
- In het CRM staat bij de deelnemer een blok *Ouder of voogd* en bij elke toestemming wie hem gaf. De deelnemerslijst neemt de ouder mee bij de categorie gezondheid.

- Migratie 29: `persons.guardian_data` (versleuteld blok, AAD `persons:guardian_data:<id>`), `consents.given_by` (`deelnemer` of `ouder_voogd`) en soort `ouder_voogd` (A02 uit de audit).
- `booking/fields.js`: groep *Ouder of voogd* (`guardian: true`), `ageOn`, `needsGuardian`, `GUARDIAN_AGE = 16`; boven de grens worden de velden leeggemaakt. Tekstversie toestemmingen naar `2026-11-23`.
- `persons/persons.js`: blok `guardian_data` (recht `gegevens.gezondheid`), `recordConsents` legt vast wie de toestemming gaf. De toestemming `ouder_voogd` is niet los in te trekken in het CRM.
- `mail/notifications.js`: `guardianConfirmation` (soort `bevestiging-ouder`, nooit bijzondere gegevens, vaste aanhef zonder vrije tekst in de lopende tekst, hoogstens 10 per ontvangend adres per etmaal, overslaan zichtbaar in het logboek zonder persoonsgegevens), onder dezelfde instelling als de bevestiging aan de reiziger.
- AVG-opschoning, anonimiseren, samenvoegen, inzage-export en deelnemerslijst nemen het nieuwe blok mee. Testdata: deelnemers onder de 16 krijgen een verzonnen ouder.

## 0.29.6 — 2026-11-24 — Design-controle in CI op de gewijzigde schermen

- Nieuwe CI-job `design` (`ci.yml`): draait de design-controle met Playwright alleen op de schermen die een PR raakt, op
  1440 en 375 px, en faalt bij bevindingen met ernst hoog. Een PR zonder geraakt scherm (docs, migraties, beveiliging,
  tests) slaat de job over; op `main` draait hij niet.
- `tools/design-check/changed-screens.js`: koppelt gewijzigde bestanden aan schermen (`SCREEN_RULES`); gedeelde opmaak
  (`site.css`, `crm.css`, `crm/ui.js`, layout) geeft een vaste set kernschermen van dat deel.
- `tools/design-check/ci-summary.js`: korte samenvatting bij de job; het rapport (.xlsx met uitsneden) staat in het
  artefact `design-controle` (7 dagen).
- `check.js`: een pad met `*` volgt in de gerichte run ook op de publieke site links onder dat pad (maximaal twee per
  soort scherm), bijvoorbeeld `/reis/*` voor de reislijst en twee reispagina's.
- `seed.js`: maakt de testbeheerder ook aan als er al gebruikers zijn (bijvoorbeeld na de testdata uit `src/dev/seed/`).
- `page-checks.js`: "afgekapt" telt geen tekst meer mee die in een eigen scroll- of afknipvak ligt (schuifbalk met
  reizen) of verborgen is (inactieve dia's); dat gaf op de homepage een valse melding met ernst hoog.
- Documentatie (`.md`) in een map met schermen start de job niet; mislukt het ophalen van de gewijzigde bestanden, dan
  draait de job op een kleine vaste set (`/` en `/app/`).

## 0.29.5 — 2026-11-24 — Design-controle met Playwright

- Nieuw hulpmiddel `app/tools/design-check/`: Playwright-controle van alle schermen (site, reizigersaccount, CRM,
  Beheer) op 1440 en 375 px op overloop, afgekapte tekst, overlap, ongelijke knophoogtes, scheve randen, tekst tegen de
  schermrand, kapotte afbeeldingen, kleine tekst en kleine klikdoelen; volledige run (`--full`) of alleen opgegeven
  schermen (`--paths=`), uitsneden per bevinding en een Excel-rapport via de eigen .xlsx-schrijver. Geen wijziging aan
  de app zelf; Playwright blijft een ontwikkelhulpmiddel.
- Het wachtwoord van de lokale testaccounts staat niet in de repository: het komt uit `DESIGN_WACHTWOORD` of uit
  `~/.cache/avanta-design-check/wachtwoord`, dat alleen `seed.js` exclusief aanmaakt. Alle scripts weigeren een
  niet-lokale app; `seed.js` ook een database die geen lokale test- of ontwerpdatabase is.

## 0.29.4 — 2026-11-24 — Controle voor de livegang in Beheer

- Nieuw in Beheer > Systeem: **Livegang**. Eén pagina die laat zien wat er nog moet gebeuren voor de overstap naar de

- `beheer/go-live-check.js` (alleen lezen, één query met aantallen) en `beheer/go-live-routes.js`
  (`/app/beheer/livegang/`, recht `systeem`, limiet 60 per minuut); sectie `livegang` in `beheer/instellingen/systeem.js`.
- Plan P6.3/P6.5, bevinding F09: homepage, reisleiders, blogtags en uitgelicht bericht: *Klaar* als ze in het CRM
  staan, anders *Open*; koppen van lijstpagina's, volgorde/galerij van reisleiders en fotogalerijen: *Later* (nog geen
  plek in het CRM, opruimen in P7).
- Tests: `test/beheer-livegang.test.js` (beoordeling zonder database, route: 303 zonder sessie, 403 zonder recht,
  standen, geen e-mailadressen op de pagina).

## 0.29.3 — 2026-11-23 — Afbeeldingen uit de import in de back-up

- De afbeeldingen die van de oude website zijn overgenomen zitten nu ook in elke back-up en worden na het terugzetten

- Bevinding A14 (plan PR 6.2): `backfillImportFiles` in `media/library.js` zet elk importbestand (JPEG, PNG, WebP,
  GIF, tot 15 MB, alleen namen zoals de import ze maakt) byte voor byte in `media_files`, één tegelijk, bij het starten
  en daarna dagelijks. `restoreMissingFiles` zet ook importbestanden ongewijzigd terug (SHA-256-controle).
- Nieuw in `media/images.js`: `importImageWidth` (breedte lezen zonder omzetten). Geen migratie.
- Logboek (bron *fotobibliotheek*): aantal importfoto's in de database gezet en aantal zonder bruikbaar bestand.
- De back-up groeit met de grootte van de import (circa 250 MB). README en draaiboek bijgewerkt.

## 0.29.2 — 2026-11-23 — Publieke CSS en JavaScript verkleind uitgeleverd

- De website laadt sneller: de opmaak en scripts worden verkleind uitgeleverd (samen ongeveer 30% kleiner, de scripts

- Nieuwe bouwstap `minify` in `app/Dockerfile`: `app/tools/minify-public.js` verkleint `public/css/*.css` en
  `public/js/*.js` met esbuild (alleen een ontwikkelafhankelijkheid, vastgepind op 0.28.2) en het image krijgt die
  bestanden over de bron heen. Geen bundelen of omzetten: `url()`-verwijzingen, volgorde en syntaxis blijven gelijk,
  commentaar verdwijnt. Een fout in een bestand laat het bouwen mislukken.
- De bron in `app/public/` blijft leesbaar; lokaal en in de tests draait de app op de bron.
- Meting: 144,7 KB naar 102,4 KB (-29%); site.css -17%, crm.css -20%, scripts -57 tot -65%.
- Tests: `test/minify-public.test.js` (geldige uitkomst, zelfde verwijzingen en CSS-variabelen, bron nooit overschreven).

## 0.29.1 — 2026-11-23 — Inloggen op het reizigersaccount werkt weer in Chrome

- Inloggen, registreren en wachtwoord herstellen op het reizigersaccount werken weer in Chrome, net als de knop

- `/account/` en de betaalpagina `/betalen/` sturen `Referrer-Policy: same-origin` in plaats van `no-referrer`. Bij
  `no-referrer` stuurt Chrome bij een formulier `Origin: null`, waardoor de herkomstcontrole elke POST weigerde (403).
  Links met een token lekken nog steeds niet als Referer naar een andere site.
- `isCrossSite` (`security/form-guard.js`) accepteert `Origin: null` alleen als de browser `Sec-Fetch-Site: same-origin`
  meldt; zonder die kop blijft het een verzoek van een andere site.
- Tests bootsen het verzoek van Chrome na (`Origin: null` met en zonder `Sec-Fetch-Site`).

## 0.29.0 — 2026-11-23 — Eigen overzicht voor de reisleider en instelbaar venster

- De reisleider ziet op het overzicht van het CRM zijn eigen vertrekken: datums, aantal deelnemers, of het venster
- Het venster waarin de reisleider identiteits- en gezondheidsgegevens mag exporteren is instelbaar in

- Nieuw `crm/guide-dashboard.js`: overzicht `/app/` voor rollen in `TRIP_SCOPED_ROLES`, alleen reizen van het
  gekoppelde reisleidersprofiel, alleen aantallen (geen persoonsgegevens); vertrekken verdwijnen als het venster na
  de terugkomst dicht is. `crm/dashboard-routes.js` kiest per rol.
- Nieuw `trips/guide-window.js`: venster uit de instellingen `guideWindowDaysBefore` en `guideWindowDaysAfter`
  (groep CRM, sectie Reisleider, 0 tot 60) en de gedeelde SQL voor venster en eigen vertrekken, met gebonden
  parameters. De vaste `GUIDE_WINDOW_DAYS` in de deelnemerslijsten is vervangen.
- Tests: `test/guide-dashboard.test.js` (eigen reizen, andere reisleider, aantallen, venster uit Beheer in overzicht
  en export, 403 buiten het venster).

## 0.28.5 — 2026-11-23 — Geen verwijzingen naar andere projecten

- Alle verwijzingen naar een ander project zijn uit code, commentaar en documentatie gehaald; de app zelf
  doet hetzelfde als voorheen (alleen commentaar gewijzigd).
- `deploy/apps01/install.sh` heeft geen vaste naam meer voor de cloudflared-container: de naam komt uit
  `TUNNEL_CONTAINER`, anders uit de `.env` van een eerdere installatie, anders is het de enige draaiende container
  waarvan de naam op `cloudflared` eindigt (bij geen of meerdere stopt het script met een melding). Een bestaande
  installatie verandert niet: daar staat de naam al in `.env`. `update.sh` en `pve-setup.sh` volgen dezelfde regel.
- Vier oude regels in `app/CHANGELOG.md` noemen het andere project nog: een PR mag dat bestand niet wijzigen.
- Nieuwe harde regel in `CLAUDE.md`, bewaakt door `tests/geen-andere-projecten.test.js`.

## 0.28.4 — 2026-11-23 — Diensten en achtergrondtaken in services.js

Modulestructuur, stap 4 (geen gedragswijziging). Herstel: de testdata (`src/dev/seed/seed.js` en `test/seed.test.js`)
verwees nog naar `crm/persons` en `crm/payments`, die in de vorige stap zijn verplaatst; de test faalde daardoor op
`main`. Verder: het aanmaken van alle gedeelde diensten (instellingen, logboek,
captcha, menu's, mail, back-ups, Google Drive, hersteltest, bewaking, AVG-opschoning, betalingen, reizigersaccounts)
is van `app/src/server.js` naar `app/src/services.js` verhuisd (`createServices`), gegroepeerd per module; de timers
en planners starten in `startBackgroundTasks`. `server.js` (408 → 299 regels) bevat alleen nog de beveiligingskoppen,
de volgorde van de middleware en de routes. De diensten staan onder dezelfde namen op `app.locals`; volgorde van
middleware en routes is ongewijzigd.

## 0.28.3 — 2026-11-23 — Personen en betalingen in een eigen map

Modulestructuur, stap 2b (geen gedragswijziging, alleen bestanden verplaatst): uit `app/src/crm/` zijn de personen
(`persons.js`, `person-*.js`, `participant-list*.js`, `retention.js`) naar `app/src/persons/` gegaan, de betalingen
(`payments.js`, `payment-*.js`, `mollie.js`, `online-payment*.js`) naar `app/src/payments/` en de aanmeldingen in het
CRM naar `app/src/booking/crm-routes.js`. Elke module koppelt haar routes via een eigen ingang `index.js`.
`crm/` bevat nu alleen de schil van het CRM: toegang, gebruikers, rechten, opmaak en het overzicht. Adressen,
rechten en gedrag zijn ongewijzigd; alleen de `require`-paden en verwijzingen in commentaar en documentatie zijn
aangepast.

## 0.28.2 — 2026-11-23 — Testdata voor de testomgeving

- De testomgeving kan gevuld worden met verzonnen, realistische testdata (reizen, reisleiders, deelnemers, aanmeldingen, betalingen, blog, FAQ, pagina's en een testgebruiker per rol), en die ook weer verwijderen.

- Nieuw: `app/src/dev/seed/` (`data.js`, `seed.js`, `cli.js`) met de opdrachten `vullen`, `opnieuw` en `verwijderen`
  (`--testomgeving` verplicht). Weigert op `avantareizen.nl` en als zoekmachines mogen indexeren; één transactie;
  personen via `crm/persons.js` (versleutelde blokken, toestemmingen), bedragen via `crm/payments.js`; statussen
  passen bij de betalingen; auditregel `testdata.<opdracht>`. Herkenbaar aan `test-`-slugs en `@example.com`-adressen.
- `deploy/apps01/servertaken.sh testdata [vullen|opnieuw|verwijderen]` met bevestigingsvraag.
- `crm/cli.js` exporteert `connectionString` voor hergebruik.
- Tests: `test/seed.test.js` (blokkade, samenhang van statussen en betalingen, echte gegevens blijven staan, site).

## 0.28.1 — 2026-11-23 — Instellingen per groep van Beheer in een eigen bestand

Modulestructuur, stap 3 (geen gedragswijziging): de 91 instellingen en de secties van Beheer staan niet meer in twee
grote lijsten (`beheer/settings.js` en `beheer/indeling.js`) maar per groep in `app/src/beheer/instellingen/<groep>.js`
(Systeem, Organisatie, E-mail, CRM, Toegang en beveiliging, Back-ups en herstel, Vindbaarheid), elk met `FIELDS` en
`GROUP`. `settings.js` voegt ze samen tot `SETTING_FIELDS` en weigert een dubbele naam; `indeling.js` leest `GROUPS`
uit dezelfde bestanden. Alle instellingen, standaardwaarden, controles, secties en hun volgorde zijn identiek
(vooraf en achteraf geserialiseerd en vergeleken). Een nieuwe instelling raakt alleen het bestand van haar groep.

## 0.28.0 — 2026-11-23 — Routes van het CRM per module

Modulestructuur, stap 2 (geen gedragswijziging): `app/src/crm/routes.js` is alleen nog de schil van `/app/` (limiet,
formuliergrootte, sessie laden, 404). Inloggen, uitloggen, installatie en wachtwoord wijzigen staan in
`crm/login-routes.js`, het overzicht in `crm/dashboard-routes.js`, de invoerhulpjes in `crm/input.js`. De modules
Reisaanbod, Website-inhoud en Foto's koppelen hun eigen routes via een ingang `trips/index.js`, `cms/index.js` en
`media/index.js`; een nieuw scherm in zo'n module raakt `crm/routes.js` niet meer. Alle adressen, de volgorde van de
routes en de limieten zijn ongewijzigd. `docs/ARCHITECTUUR.md` beschrijft de ingang per module.

## 0.27.9 — 2026-11-23 — Migraties in één bestand per migratie

Modulestructuur, stap 1 (geen gedragswijziging): de 28 databasemigraties staan niet meer in één groot
`app/src/database/migrations.js` maar elk in een eigen bestand `app/src/database/migrations/NNN-korte-naam.js`.
`migrations.js` is de lader: hij leest de map op volgorde en weigert te starten bij een gat, een dubbel nummer, een
afwijkend `id` of een verkeerde bestandsnaam. De inhoud van elke migratie (nummer, naam en SQL) is byte voor byte
gelijk gebleven. Een nieuwe migratie is voortaan een nieuw bestand, zodat twee takken niet meer in hetzelfde bestand
werken. `migrations/laatste-migratie.txt` bevat de bestandsnaam van de laatste migratie, zodat twee takken met hetzelfde nummer een
git-conflict krijgen in plaats van een app die na de merge niet start. Nieuw: `docs/ARCHITECTUUR.md` met de indeling in modules, de gedeelde kernbestanden en de regels voor
parallel werken.

## 0.27.8 — 2026-11-23 — Weer toegang als beheerder via de server

- Komt een beheerder er niet meer in en is er geen tweede beheerder, dan herstelt het vaste servercommando de toegang (`beheerder-herstel`); de stappen staan in het draaiboek.

- Nieuw `app/src/crm/cli.js` met `beheerder-herstel <e-mailadres>` (bevinding F07): alleen voor een actieve beheerder;
  in één transactie een tijdelijk wachtwoord (24 tekens, alleen in de terminal), 2FA uit en een nieuwe activatiecode,
  alle sessies van die beheerder weg en auditregel `gebruiker.hersteld-server` (zonder IP). Onbekend adres: gemaskeerde
  lijst met actieve beheerders, niets veranderd.
- `deploy/apps01/servertaken.sh beheerder-herstel <e-mailadres>` (met bevestiging) roept de opdracht in de container aan.
- `docs/DRAAIBOEK-VPS-VERHUIZING.md` §7: weer toegang als beheerder en het advies om twee beheerders aan te houden.

## 0.27.7 — 2026-11-23 — Kortere CRM-sessie en waarschuwingen over toegang in Beheer

- Het CRM logt standaard uit na een uur zonder activiteit en uiterlijk na een dag (was 8 uur en 7 dagen); instelbaar in Beheer > Toegang en beveiliging > Sessies en bewaartermijnen.
- De startpagina van Beheer meldt het als tweestapsverificatie nog optioneel is of als er maar één actieve beheerder is.

- Standaard sessieduur CRM: `IDLE_HOURS` 1 en `MAX_DAYS` 1 (`crm/auth.js`), standaard van `sessionIdleHours` en
  `sessionMaxDays` mee (audit A07). Een in Beheer opgeslagen waarde blijft gelden. Het reizigersaccount verandert niet.
- Startpagina Beheer: tegels *Tweestapsverificatie* (open zolang `mfaRequiredFor` op `niemand` staat; audit A05, besluit
  23-11-2026: verplicht maken bij de livegang) en *Actieve beheerders* (open bij minder dan twee; bevinding F07), met een
  melding bovenaan. Zes tegels in drie kolommen (`crm-tiles--three`), op mobiel twee.

## 0.27.6 — 2026-11-23 — Controle op gelekte en veelgebruikte wachtwoorden

- Een nieuw wachtwoord in het CRM of het reizigersaccount mag geen veelgebruikt woord of reeks meer zijn en wordt vergeleken met wachtwoorden uit bekende datalekken (Have I Been Pwned). Aan- en uitzetten in Beheer > Toegang en beveiliging > Wachtwoorden.

- Nieuw `app/src/security/password-check.js` (audit A09, ASVS 2.1.7): vaste regels uit `crm/passwords.js`, lokale
  controle (veelgebruikte woorden, samenstellingen en herhalingen daarvan, toetsenbord- en telreeksen, met hoogstens
  een jaartal of tekens eromheen) en de range-API van Have I Been Pwned (k-anonimiteit: 5 tekens van de SHA-1,
  `Add-Padding`, 3 s tijdslimiet, antwoord hoogstens 1 MB, ook zonder `Content-Length`). Onbereikbaar: alleen lokaal, logboekregel (bron
  `wachtwoordcontrole`) hoogstens eens per kwartier.
- Gebruikt bij installatie, eigen wachtwoord wijzigen, nieuwe gebruiker en wachtwoord instellen door de beheerder
  (CRM), en bij registreren, wachtwoord wijzigen en wachtwoord herstellen (reizigersaccount).
- Instelling `passwordBreachCheck` (standaard aan, startwaarde via `PASSWORD_BREACH_CHECK`) in de nieuwe sectie
  Beheer > Toegang en beveiliging > Wachtwoorden, met een paneel met de stand en de laatste uitkomsten (zonder
  wachtwoord, hash of gebruiker; `beheer/password-check-panel.js`).
- `npm test` draait met `PASSWORD_BREACH_CHECK=false`.

## 0.27.5 — 2026-11-23 — HSTS, /api/health zonder versie en security.txt

- De site stuurt via https een HSTS-kop mee, zodat browsers alleen nog https gebruiken.
- Beveiligingsproblemen kunnen gemeld worden via `/.well-known/security.txt` (meldadres uit Beheer > Organisatie > Contact).

- Beveiligingskoppen: `Strict-Transport-Security: max-age=31536000` als het verzoek via https binnenkomt (`req.secure`,
  achter de vertrouwde proxy), zonder `includeSubDomains` (audit A06).
- `/api/health` (nieuw `app/src/system/health.js`) geeft publiek alleen `{"ok":true}`; het versienummer alleen voor
  verzoeken van binnen de server: directe verbinding van loopback of een privénetwerk, niet van de vertrouwde proxy en
  zonder doorstuurkop. `update.sh` en `servertaken.sh` werken daardoor ongewijzigd (audit A23). Ook `Cache-Control: no-store`.
- Nieuw `/.well-known/security.txt` (RFC 9116) met `Contact`, `Expires` (180 dagen vooruit), `Preferred-Languages` en
  `Canonical` (bevinding V01).
- `docker-compose.yml`: de poort standaard alleen op `127.0.0.1` (`APP_BIND`), net als op apps01.

## 0.27.4 — 2026-11-23 — Startpagina van Beheer en een strengere Content-Security-Policy

- Beheer opent met een startpagina: de stand van de bewaking, de laatste back-up, de versie en open servertaken, en daaronder elk onderwerp als kaart met zijn onderdelen. Zoeken beperkt ook de kaarten.
- De lange tabel met alle instellingen staat nu op een eigen pagina: *Alle instellingen en hun bron*. Het systeemoverzicht (versie, database, laatste migratie) blijft onder Systeem.

`/app/beheer/` toont `renderStart` (vervolgplan P1.5, bevinding B04); `/app/beheer/overzicht/` het systeemoverzicht en
de nieuwe sectie `/app/beheer/instellingen/` de instellingen met hun bron. De Content-Security-Policy heeft
`style-src 'self'` zonder `'unsafe-inline'` en staat alleen nog het `style`-attribuut toe via `style-src-attr`
(achtergrondfoto's op de publieke site); op de formulierpagina's met reCAPTCHA komt `style-src-elem 'unsafe-inline'`
erbij (bevinding A22, deels: het attribuut blijft tot de achtergrondfoto's zijn omgebouwd). Geen migratie.

## 0.27.3 — 2026-11-23 — Bewerkschermen in het CRM met tabbladen en een vaste opslaanbalk

- Het scherm van een reis is opgedeeld in tabbladen: Algemeen, Prijs, Tekst en programma, Foto's en Aanmeldingen. Zichtbaarheid staat in een eigen kolom rechts en de knop *Opslaan* blijft onderaan in beeld.
- Pagina's, blogberichten en reisleiders hebben dezelfde opzet met tabbladen.
- Zit er een fout in een veld, dan opent het tabblad waar dat veld staat.
- *Bekijk op de site* en *Voorbeeld* staan als knop naast de titel.

Tabbladen en opslaanbalk als bouwstenen in `app/src/crm/ui.js` (`renderTabNav`, `renderTabPanel`, `renderSaveBar`) met
het bijbehorende script in `app/public/js/crm.js` (vervolgplan P1.4, bevinding B05). Toegepast op `trips/trip-routes.js`,
`cms/page-routes.js`, `cms/post-routes.js` en `trips/guide-routes.js`. Routes, veldnamen, ankers en validatie zijn
ongewijzigd; zonder JavaScript staan alle panelen onder elkaar. Geen migratie.

## 0.27.2 — 2026-11-23 — Overzicht in het CRM met Te doen en komende vertrekken

- De startpagina van het CRM laat nu zien wat aandacht vraagt: nieuwe aanmeldingen, te late betalingen, mogelijk dubbele deelnemers en reizen in concept. Een klik op een tegel opent de lijst met dat filter.
- Daaronder staan de komende vertrekken met het aantal bezette plaatsen en het openstaande bedrag, en de laatste wijzigingen aan aanmeldingen. De beheerder ziet ook de stand van de bewaking, de laatste back-up en de versie.
- Iedereen ziet alleen de onderdelen die bij de eigen rol horen.
- De lijst *Jouw rechten* en de losse knoppen staan niet meer op de startpagina; wachtwoord en tweestapsverificatie staan in het gebruikersmenu rechtsboven.

Nieuw `app/src/crm/dashboard.js` (`loadDashboard`, `renderDashboard`, `dashboardAccess`) voor `/app/` (vervolgplan
P1.3, bevinding B01); de tijdelijke tekst en de lijst met rechten zijn weg. Per recht één query, parallel; een onderdeel
zonder recht wordt niet opgehaald. *Te late betalingen* gebruikt `loadOverview` (hoogstens 500 aanmeldingen, daarboven
`500+`); openstaand per vertrek komt uit `outstandingByTrip` in het betaaloverzicht en is gelijk aan *openstaand* op
`/app/betalingen/?reis=<id>`. Elke tegel telt hetzelfde als de lijst waar hij naartoe linkt. Mislukt één onderdeel, dan
toont alleen dat onderdeel een melding en komt de fout (zonder inhoud) in het logboek. Geen migratie.

## 0.27.1 — 2026-11-23 — Lijsten in het CRM in één opzet

- De lijsten Aanmeldingen, Deelnemers, Betalingen en Reizen zien er nu hetzelfde uit: filterknoppen bovenaan (bij aanmeldingen en deelnemers met het aantal erbij), daaronder zoeken, statussen als gekleurd label en onderaan bladeren.
- Knoppen als *Nieuwe reis* en *Excel (.xlsx)* staan rechts naast de titel van de pagina.

Gedeelde bouwstenen voor lijsten in `app/src/crm/ui.js` (`renderActions`, `renderFilterTabs`, `renderSearch`,
`renderTable`, `renderStatus`, `renderPager`, `listUrl`), toegepast op Aanmeldingen, Deelnemers, Betalingen en Reizen
(vervolgplan P1.2, bevinding B05). `renderCrmPage` kent `actions` voor de knoppen naast de titel. Aanmeldingen en
Deelnemers tellen per filter binnen de gekozen reis en zoektekst (één extra query per lijst, zelfde voorwaarden en
gebonden parameters). Adressen, filters en rechten zijn ongewijzigd; geen migratie.

## 0.27.0 — 2026-11-23 — CRM met kopbalk, menu in vier groepen en eigen opmaak

- Het menu van het CRM is opnieuw ingedeeld in vier groepen: Boekingen, Reisaanbod, Website en Beheer. Reizen, reistypes en reisleiders staan nu onder Reisaanbod.
- Bovenaan elke pagina staat een kopbalk met het kruimelpad, een link naar de site en een gebruikersmenu met wachtwoord, tweestapsverificatie en uitloggen.
- Het CRM is rustiger en compacter opgemaakt, met beter leesbare knoppen en links.

Eerste stap van het nieuwe backend-ontwerp (vervolgplan P1, bevindingen B02, B03, B05 en B06).
- `crm/layout.js`: `CRM_MENU` in de groepen Boekingen, Reisaanbod en Website, als vaste groepen (`renderMainGroup`) in
  plaats van inklapbare; de tweede zijbalk van Beheer houdt haar inklapbare groepen. Nieuwe kopbalk (`renderHeader`) met
  het kruimelpad (`breadcrumbsFor`: groep, onderdeel en paginatitel uit het menu en de rechten van de gebruiker),
  *Bekijk de site* en het gebruikersmenu (`details.crm-user`); die drie regels zijn uit de zijbalk.
- `public/css/crm.css`: alle opmaak van het CRM en Beheer is uit `site.css` gehaald (site.css 95 → 72 kB) en wordt
  alleen in het CRM geladen, na `site.css`. Nieuwe maten (15 px, koppen in Open Sans, velden 40 px, op een telefoon
  44 px en 16 px) en binnen `.crm` een donkerdere accentkleur `#a8503f` (contrast met wit 5,4:1 in plaats van 3,5:1).
- `public/js/crm.js`: het gebruikersmenu sluit bij een klik ernaast of Esc.
- URL's, rechten en routes zijn ongewijzigd.

## 0.26.5 — 2026-11-23 — Eén reisleider per reis

- Een reis heeft voortaan één reisleider. Het bewerkscherm van een reis toont één keuzeveld *Reisleider* in plaats van drie.

Een reis heeft hoogstens één reisleider (besluit 23-11-2026). `validateTrip` leest het veld `reisleider` en bewaart
hoogstens één id; de drie velden `reisleider_1` t/m `reisleider_3` en `MAX_GUIDES` vervallen. De koppeltabel
`trip_guides` blijft ongewijzigd (geen migratie): een reis die nog meer dan één reisleider heeft, houdt die tot hij
opnieuw wordt opgeslagen; daarna blijft alleen de gekozen reisleider over.

## 0.26.4 — 2026-11-21 — Beheer als eigen omgeving met een tweede zijbalk

- Beheer staat nu in een eigen omgeving: in de hoofdzijbalk staat één knop *Beheer*, en daarin

- `crm/layout.js`: de groepen van Beheer en het zoekveld zijn uit de hoofdzijbalk; daar staat één ingang *Beheer*
  (`/app/beheer/` met recht `systeem`, anders `/app/gebruikers/` met recht `gebruikers`). Op paden onder
  `/app/beheer/`, `/app/gebruikers/` en `/app/auditlog/` (`isBeheerPath`) tekent `renderCrmPage` een tweede zijbalk
  (`aside.crm-sub`) met *Terug naar het CRM*, het zoekveld en de groepen; Gebruikers en Auditlog zijn daarheen
  verhuisd en tellen mee bij het zoeken.
- `public/js/crm.js`: inklapbare groepen gedeeld door beide zijbalken; knop `data-sub-toggle` voor de tweede zijbalk op
  een smal scherm.
- `site.css`: stijl `.crm-beheer`/`.crm-sub` (licht, terracotta markering, sticky); regels van de ingeklapte
  hoofdzijbalk gelden alleen nog binnen `.crm-nav`.

## 0.26.3 — 2026-11-21 — Online betalen via Mollie (iDEAL)

- Reizigers kunnen het openstaande bedrag online betalen met iDEAL via een persoonlijke betaallink in de

- Migratie 28: `online_payments` (Mollie-id, termijn, bedrag, stand, betaald op).
- `crm/mollie.js`: koppeling met de Mollie-API (vast adres, sleutel nooit in fouten of logboek), instellingen
  `mollieEnabled` en `mollieApiKey` (geheim).
- `crm/online-payments.js` en `crm/online-payment-routes.js`: betaallink `/betalen/<id>-<token>/` (HMAC), betaling
  starten met herkomstcontrole en limiet, terugkeerpagina, webhook `/betalen/webhook/` die de betaling zelf opvraagt en
  een geslaagde betaling één keer registreert (status schuift door).
- Betaalherinnering: knop *online betalen* (mail-opmaak kreeg een optionele knop, alleen https). Betaalpagina in het
  CRM: betaallink en lijst met online betalingen.
- Betaalherinneringen: een poging die door een herstart bleef hangen krijgt bij de volgende ronde de melding *afgebroken, niet zeker verstuurd*.

## 0.26.2 — 2026-11-21 — Betaalherinneringen aan de reiziger

- Op de betaalpagina van een aanmelding stuur je met één knop een herinnering met het openstaande bedrag en de

- Migratie 27: `payment_reminders` (termijn, handmatig/automatisch, gelukt of foutmelding zonder adres, wie, wanneer).
- `crm/payment-reminders.js`: herinnering voor de aanbetaling of het restant (te laat of de eerstvolgende), adres van
  de persoon of anders van het formulier, poging eerst vastgelegd onder slot van de aanmelding; dagelijkse ronde met
  `paymentReminderAuto` (standaard uit), `paymentReminderEveryDays` en `paymentReminderMax`.
- Betaalpagina: knop *Herinnering sturen* en lijst met herinneringen; geen mailserver 503, dubbel 409, geannuleerd of
  niets open 422, mislukt 502; audit `betaling.herinnering`; limiet 30 per medewerker per 10 minuten.
- Betaaloverzicht en Excel-export: kolom *Laatste herinnering*.

## 0.26.1 — 2026-11-21 — Overzicht openstaande betalingen met Excel-export

- Onder Reizigers > Betalingen zie je in één lijst wie nog moet betalen, wie te laat is en waar te veel is betaald,

- `/app/betalingen/` (recht `betalingen`, `crm/payment-overview-routes.js`): weergaven nog te betalen, te laat, te veel
  betaald en alles; filter op reis; totaal openstaand. Totalen per aanmelding in één query, berekening via
  `payments.summarize`.
- `/app/betalingen/overzicht.xlsx`: zelfde lijst als .xlsx met blad *Over deze export*; audit `export.betalingen`,
  limiet 30 per 10 minuten per gebruiker.
- Menu-item *Betalingen* onder Reizigers met een eigen euro-icoon.

## 0.26.0 — 2026-11-21 — Betalingen per aanmelding registreren

- Per aanmelding zie je in het CRM wat er verwacht wordt (reissom, SGR-garantie, boekingskosten, kortingen) en wat er

- Migratie 26: `booking_charges` (verwachte bedragen), `payments` (ontvangen betalingen, nooit wijzigen of
  verwijderen; correctie met toelichting) en `bookings.deposit_cents`. Bestaande aanmeldingen krijgen reissom, SGR en
  boekingskosten zoals het formulier ze toonde.
- `crm/payments.js`: bedragen lezen, saldo, aanbetaling, vervaldatums, betaalstatus en achterstand berekenen.
- `/app/betalingen/<aanmelding>/` (recht `betalingen`): betaling registreren, korting/annuleringskosten/overig
  toevoegen of weghalen (gemarkeerd met `removed_at`, blijft zichtbaar), controle op dubbel of verouderd formulier (409),
  automatische statusovergang alleen vooruit met historie, waarschuwing als de status voorloopt op de betaalstand,
  audit zonder bedragen. Betaalstand op de pagina van de aanmelding.
- Instellingen `paymentDepositDays` en `paymentBalanceDaysBefore` (Beheer > CRM > Betalingen).
- Aanmeldformulier zet de verwachte bedragen en de aanbetaling van de reis bij de aanmelding.
- AVG: anonimiseren wist toelichtingen bij betalingen en bedragen; geannuleerde aanmeldingen met een betaling worden
  niet meer verwijderd; inzage-export krijgt een blad *Betalingen*.

## 0.25.1 — 2026-11-21 — Inzage-export en persoon wissen bij AVG-verzoeken

- Bij een deelnemer staan nu de AVG-verzoeken: *Gegevens exporteren* geeft een Excel-bestand met alles wat het CRM van die persoon bewaart, en *Persoon wissen* anonimiseert de persoon direct (ook het reizigersaccount). *Nu opschonen* in Beheer vraagt nu een bevestiging.

- Nieuw recht `avg` (beheerder, kantoor) en `crm/person-privacy-routes.js`: POST `/app/deelnemers/:id/inzage/` (.xlsx met bladen Persoon, Aanmeldingen, Historie, Toestemmingen en Over deze export; blokken alleen met het recht van dat blok; audit `deelnemer.inzage` + per blok; limiet 20 per 10 min) en POST `/app/deelnemers/:id/wissen/` (bevestiging WISSEN, `anonymizePerson`, reizigersaccount met hetzelfde e-mailadres verwijderd, audit `deelnemer.gewist`).
- *Nu opschonen* vraagt een bevestigingsvinkje (422 zonder); de auditregel `avg.opschonen` verwijst nu naar de ronde in `retention_runs` (`run.runId`).

## 0.25.0 — 2026-11-21 — AVG-opschoning met instelbare bewaartermijnen

- Het CRM schoont elke dag zelf persoonsgegevens op volgens de bewaartermijnen: bijzondere en paspoortgegevens een maand na terugkomst, personen twee jaar na de laatste reis (geanonimiseerd), geannuleerde aanmeldingen zonder betaling na zes maanden en oude contactberichten na een jaar. De termijnen, een voorbeeld en *Nu opschonen* staan in Beheer > AVG en bewaartermijnen.

- Migratie 25: `persons.blocks_purged_at`, `persons.anonymized_at`, `bookings.anonymized_at`, tabel `retention_runs` en indexen voor de opschoning.
- `crm/retention.js`: dagelijkse ronde (eerste na vijf minuten) met regels voor blokken (geboortedatum blijft), anonimiseren van personen en hun aanmeldingen (ook notities in `booking_events`), losse aanmeldingen, geannuleerd zonder (aan)betaling, aanmeldingen na de fiscale termijn, anonieme personen zonder aanmeldingen, ongebruikte reizigersaccounts en contactberichten. Per record een eigen transactie met rijvergrendeling en hercontrole van de termijn; alleen aantallen in `retention_runs` en het logboek.
- Instellingen `retentionEnabled`, `retentionSpecialMonths`, `retentionPersonMonths`, `retentionCancelledMonths`, `retentionBookingYears`, `retentionContactMonths` in een nieuwe sectie *AVG en bewaartermijnen*, met paneel (`beheer/retention-routes.js`): laatste rondes, *Voorbeeld berekenen*, *Nu opschonen* (audit `avg.opschonen`, limiet 10 per tien minuten).
- Deelnemers: badge *geanonimiseerd*, melding op de detailpagina en een geanonimiseerde persoon is niet meer te wijzigen (409).

## 0.24.1 — 2026-11-21 — Deelnemerslijst voor de reisleider

- Reisleiders zien nu in het CRM *Deelnemerslijsten* van hun eigen vertrekken, met naam, mobiel en e-mail.
- In *Gebruikers* koppel je een reisleider-account aan een reisleidersprofiel.

- `users.guide_id` in te stellen bij Gebruikers (alleen rol reisleider; onbekend profiel geeft 422; audit
  `gebruiker.reisleidersprofiel`).
- `/app/deelnemerslijsten/` nu met `requireRight`: de reisleider (`TRIP_SCOPED_ROLES`) ziet alleen reizen via
  `users.guide_id` naar `trip_guides`; andere reis geeft 404. Beperkte kolommen (Nr., naam, mobiel, e-mail).
- Venster voor `identiteit`/`gezondheid` in SQL (Europe/Amsterdam): vertrek - 14 dagen t/m vertrek + duur - 1;
  daarbuiten niet aangeboden en 403. Kerkgenootschap nooit (geen recht).
- Een lijst heeft hoogstens 1000 deelnemers (`MAX_ROWS`; meer geeft 422 zonder bestand of auditregel, met test).
  De melding bij de exportlimiet (429) is een CRM-pagina met een link terug.

## 0.24.0 — 2026-11-21 — Deelnemerslijst per vertrek als Excel-bestand

- Nieuw in het CRM: *Deelnemerslijsten*. Per vertrek download je een Excel-bestand met alle deelnemers. Bijzondere

- `/app/deelnemerslijsten/` (recht `export.deelnemers`, nog niet voor de reisleider): overzicht van reizen met
  aanmeldingen en per reis een POST-export (.xlsx via `export/xlsx.js`) met blad *Deelnemers* en *Over deze lijst*.
- Geannuleerde aanmeldingen vallen weg; NAW uit `persons`, anders de momentopname van de aanmelding.
- Categorieën per vinkje, server-side op recht gecontroleerd (403); art. 9-blokken alleen met een niet ingetrokken
  toestemming, anders "(geen toestemming)". Audit `export.deelnemers` en `export.deelnemers.<categorie>` per reis.
- Limiet 30 exports per gebruiker per 10 minuten; `Cache-Control: no-store`. Link vanuit de aanmeldingenlijst per reis.

## 0.23.2 — 2026-11-21 — Opnieuw boeken met je gegevens alvast ingevuld

- Ben je ingelogd met je reizigersaccount en meld je je aan voor een reis, dan staan je naam, adres en telefoon van je vorige aanmelding (ingelogd gedaan) al ingevuld. Bijzondere gegevens en je paspoort vragen we elke keer opnieuw.

- Migratie 24 `aanmelding-bij-account`: kolom `bookings.customer_account_id` (met index). Een aanmelding van een ingelogde reiziger met het e-mailadres van het account krijgt het account-id.
- `booking/routes.js`: opties `prefill` en `customerFor`; bij een ingelogde reiziger vult GET `/aanmelden/` de gewone velden in uit de laatste eigen aanmelding (`account/routes.js` → `prefillFor`, velden `PREFILL_FIELDS`), met een melding boven het formulier. Op e-mailadres alleen nooit: het formulier bevestigt dat adres niet.
- Cookie `avanta_reiziger` staat nu op pad `/` (de oude cookie op `/account` wordt bij inloggen en uitloggen gewist).

## 0.23.1 — 2026-11-21 — Mijn reizen en Mijn gegevens in het reizigersaccount

- In je account onder /account/ zie je je komende en eerdere reizen met status en betaalstand. Onder Mijn gegevens download je je gegevens als Excel en wijzig je je wachtwoord; daarvoor vragen we eerst een code per e-mail.

- `account/my-trips.js`: Mijn reizen (aanmeldingen op het bevestigde e-mailadres, komend/eerder, link naar de reis als die online staat) en Mijn gegevens (alleen accountgegevens: naam, adres en telefoon uit aanmeldingen niet, omdat het aanmeldformulier het e-mailadres niet bevestigt; nooit bijzondere gegevens).
- Code per e-mail (`customer_tokens` met soort `code`: zes cijfers, 10 minuten, 5 pogingen, 3 per uur) zet `customer_sessions.step_up_until` op een kwartier; vereist voor `/account/gegevens/export.xlsx` en `/account/wachtwoord/`.
- `export/xlsx.js`: .xlsx-schrijver zonder extra pakket (inline strings, getallen, vette kop, formule-injectie onschadelijk).
- Auditacties `reiziger.code-*`, `reiziger.export`, `reiziger.wachtwoord-gewijzigd`.

## 0.23.0 — 2026-11-21 — Reizigersaccount: registreren, bevestigen, inloggen en wachtwoord herstellen

- Reizigers kunnen op de website een account aanmaken onder /account/: registreren met e-mailadres en wachtwoord, bevestigen via de mail, inloggen en een vergeten wachtwoord opnieuw instellen. In een volgende versie zie je daar je komende en eerdere reizen.

- Migratie 23: `customer_accounts`, `customer_sessions` (met `step_up_until` voor de code per e-mail in J3) en `customer_tokens` (bevestigen, herstellen, code, melding).
- `app/src/account/`: `accounts.js` (opslag, sessies, eenmalige links met hash, max. 3 per soort per uur, opruimen van onbevestigde accounts na 7 dagen), `routes.js` (`/account/`, `/account/inloggen/`, `/account/uitloggen/`, `/account/registreren/`, `/account/bevestigen/`, `/account/wachtwoord-vergeten/`, `/account/wachtwoord-herstellen/`), `mails.js`, `views.js`.
- Bevestigen vraagt link én wachtwoord; opnieuw registreren verandert een bestaand account nooit (alleen een nieuwe bevestigingslink, of bij een bevestigd account een mail zonder link). Limiet per account en soort onder een slot op het account; mails zonder link tellen apart (soort `melding`).
- Inloglimieten gelijk aan het CRM; cookie `avanta_reiziger` (HttpOnly, SameSite=Strict, Secure, pad `/account`), eigen CSRF-sleutel; `Referrer-Policy: no-referrer` en `no-store` op alle accountpagina's.
- Captcha-acties `registreren` en `wachtwoord`; auditacties `reiziger.*` met omschrijving in het CRM-auditlog.

## 0.22.1 — 2026-11-21 — Bevestiging aan de reiziger na een aanmelding

- Wie zich aanmeldt voor een reis krijgt meteen een bevestiging per mail: referentie, reisgegevens, bedragen en de betaalinstructie. De tekst van de betaalinstructie pas je aan in Beheer > E-mail > Bevestiging aan de reiziger.

- `mail/notifications.js`: `bookingConfirmation` stuurt na een aanmelding een mail aan de reiziger (soort `bevestiging-aanmelding`) met referentie, reis, vertrek, betaalkeuze, bedragen (reissom, SGR, boekingskosten alleen bij de aanbetaling, totaal, aanbetaling van de reis, bijkomende kosten) en de betaalinstructie; nooit bijzondere gegevens. Gooit nooit en wacht niet op de mailserver.
- Instellingen `bookingConfirmEnabled` en `bookingPaymentText` in de nieuwe sectie *E-mail > Bevestiging aan de reiziger*.
- `SGR_CENTS` en `BOOKING_FEE_CENTS` staan nu in `booking/fields.js` (ook nog geëxporteerd door `booking/routes.js`); bij het opslaan van een aanmelding komt de aanbetaling van de vergrendelde reis mee.

## 0.22.0 — 2026-11-21 — Reisleiders beheren

- Onder *Website > Reisleiders* beheer je de reisleiders: naam, adres, woonplaats, sinds wanneer bij Avanta, citaat, tekst, portret en tweede foto uit de fotobibliotheek, en online of offline. Je kunt ook een nieuwe reisleider aanmaken.
- Tot je een reisleider voor het eerst opslaat, toont de site de gegevens van de huidige site; die staan al in het formulier en gaan bij opslaan mee.

- Migratie 22: bij `guides` de kolommen `surname`, `city`, `since`, `quote`, `image_url`, `managed_in_crm`, `updated_at` en `updated_by`.
- `trips/guides.js` en `trips/guide-routes.js` (`/app/reisleiders/`, recht `reizen`, audit `reisleider.*`); een ander adres geeft een 301, verwijderen kan alleen offline, zonder reizen en niet uit de import.
- Site: `guideExtra` (`site/site-content.js`) kiest de gegevens uit de database als het CRM de reisleider beheert, anders uit `site-content.json`; de galerij komt nog uit het bestand.
- De WordPress-import laat een reisleider uit het CRM staan en koppelt reizen aan hem, ook na een nieuw adres. De fotobibliotheek ziet de tweede foto als gebruik.

## 0.21.0 — 2026-11-21 — Veelgestelde vragen beheren

- Onder *Website > Veelgestelde vragen* beheer je de FAQ: vragen toevoegen, wijzigen (vraag, categorie, antwoord met opmaak, volgorde) en verwijderen, en categorieën toevoegen, hernoemen en ordenen. Wijzigingen staan meteen op de FAQ-pagina.

- Migratie 21: `faq_categories` (naam uniek zonder hoofdlettergevoeligheid, volgorde) en bij `faqs` de kolommen `category_id`, `managed_in_crm`, `updated_at` en `updated_by`. Bestaande categorieën worden alfabetisch overgenomen; een vraag zonder categorie komt in *Algemeen*.
- `cms/faqs.js` en `cms/faq-routes.js` (`/app/faq/`, recht `content`, audit `faq.*`); antwoorden gaan door `sanitizeHtml`. `faqs.category` blijft als afgeleide kopie van de categorienaam voor de site en het FAQ-blok.
- De FAQ-pagina toont de categorieën op hun volgorde (vragen zonder categorie achteraan). De WordPress-import laat vragen uit het CRM staan (telt ze als `faqUitCrm`, en maakt hun oude categorie niet opnieuw aan) en zet categorieën in `faq_categories`.

## 0.20.0 — 2026-11-21 — Categorieën en tags van het blog beheren

- Onder *Blog > Categorieën en tags* beheer je de categorieën en tags van het blog: toevoegen, naam en adres wijzigen (het oude adres verwijst automatisch door), een inleiding geven en verwijderen. Met één knop neem je de tags van de huidige site over, met hun berichten en het uitgelichte bericht.
- Bij een bericht vink je de categorieën en tags aan en kies je of het het uitgelichte bericht is (groot op het blog en de homepage). Uitlichten kan alleen bij een gepubliceerd bericht.
- Categoriepagina's (`/category/…`) zijn terug op de site en tagpagina's tonen de berichten uit het CRM.

- Migratie 20: `post_terms` (soort `categorie`/`tag`, slug uniek per soort, naam, inleiding, foto, volgorde), `post_term_links` en `posts.featured` (unieke index, hoogstens één). Categorieën uit `posts.categories` worden overgenomen met koppelingen.
- `cms/post-terms.js` en `cms/post-term-routes.js` (`/app/blog/categorieen-en-tags/`, recht `content`, audit `blog-indeling.*`); op het bewerkscherm van een bericht het blok *Categorieën, tags en uitgelicht* (`/app/blog/<id>/indeling/`, audit `blog.indeling`).
- Site: `content.blogHighlights` levert tagbalk en uitgelicht bericht uit de database, tot de overname nog uit `site-content.json`; `/category/<slug>/` en `/tag/<slug>/` tonen de zichtbare berichten; sitemap met categorieën en tags die een zichtbaar bericht hebben.
- Verwijderen van een bericht haalt doorverwijzingen naar dat bericht weg. Het blogoverzicht toont het uitgelichte bericht ook als het het enige bericht is.
- Uitlichten en adreswijzigingen van categorieën en tags lopen met een advisory lock na elkaar, zodat gelijktijdig werken geen foutpagina geeft.
- Een bericht offline zetten haalt ook het uitgelicht-vinkje weg. Een ingepland bericht blijft bewust uitgelicht: het wordt op de geplande datum vanzelf zichtbaar als uitgelicht bericht (tot dan toont de site geen uitgelicht bericht).

## 0.19.0 — 2026-11-21 — Blog bekijken en plaatsen in het CRM

- Onder *Website > Blog* in het CRM staan nu alle blogberichten. Je kunt een bericht bekijken, wijzigen in blokken (dezelfde blokken als bij pagina's), een uitgelichte afbeelding uit de fotobibliotheek kiezen, een voorbeeld bekijken en publiceren. Elke publicatie wordt bewaard als versie die je kunt terugzetten.
- Nieuwe berichten plaats je met *Nieuw bericht*. Met een publicatiedatum in de toekomst plan je een bericht in: het verschijnt dan vanzelf op de site.
- Een bericht kan een ander adres krijgen (het oude adres verwijst automatisch door), offline gehaald en, als het nieuw is, verwijderd worden.

- Migratie 19: `posts` krijgt `blocks`, `draft`, `draft_version`, `managed_in_crm`, `seo_title`, `seo_description`, `created_at`, `updated_at`, `updated_by`; nieuwe tabel `post_revisions`.
- `cms/posts.js` en `cms/post-routes.js` (`/app/blog/`, recht `content`): lijst met zoeken en statusfilter, nieuw bericht, concept, publiceren of inplannen (datum in Europe/Amsterdam), versies, adres wijzigen met 301 (`recordMove`, menu-items gaan mee), offline/online, verwijderen; audit `blog.*`.
- De blokeditor (velden, sectie *Blokken*, fotokiezer en de blok- en kopfotoroutes) staat nu in `cms/block-editor.js` en wordt gedeeld door pagina's en blogberichten.
- Site: een bericht toont zijn blokken (`renderPageArticle`); `VISIBLE_POST_SQL` (gepubliceerd en datum bereikt) in elke query op `posts`, zodat een ingepland bericht nergens verschijnt (blog, homepage, zoeken, sitemap). SEO-titel en -omschrijving per bericht.
- De WordPress-import laat een bericht met `managed_in_crm` of een open concept staan en zet een bericht met een gewijzigd adres niet terug op het oude adres. "Gebruikt in" van de fotobibliotheek kijkt ook naar de blokken en het concept van berichten.

## 0.18.0 — 2026-11-21 — Homepage als blokpagina

- De homepage is nu ook in het CRM te wijzigen. Met *Homepage als blokpagina opzetten* (bij Pagina's) komt de huidige homepage als blokken klaar te staan: slider, zoekbalk, last-minutes, reistypes, inspiratie, bestemmingen, blog en "Over Avanta". Teksten, knoppen, foto's en de volgorde kun je zelf aanpassen. Tot je publiceert blijft de huidige homepage staan.

- Nieuwe bloktypes `home-slider`, `home-zoekbalk`, `home-lastminutes`, `home-reistypes`, `home-inspiratie`, `home-bestemmingen`, `home-blog` en `home-over` (`homeOnly`), weergegeven met de functies uit `site/home-view.js`; `loadBlockData` haalt alleen de homepagegegevens op die nodig zijn.
- `pages.createHomepage` zet `homepage.json` om in blokken (foto's met hun bibliotheek-id); de route `/` toont de gepubliceerde blokpagina en valt anders terug op de vaste homepage.
- De homepage staat niet dubbel in sitemap en zoekresultaten; adres wijzigen geldt niet voor de homepage.

## 0.17.0 — 2026-11-21 — Nieuwe pagina's, adres wijzigen, SEO per pagina en menu's beheren

- In het CRM kun je nu zelf nieuwe pagina's maken (onder een bestaande pagina of op het hoofdniveau). Een nieuwe pagina staat offline tot je hem publiceert.
- Het adres van een pagina wijzigen kan ook: het oude adres verwijst automatisch door, ook voor de pagina's eronder, en het menu gaat mee.
- Pagina's kun je offline halen en weer online zetten; een zelfgemaakte pagina kun je verwijderen.
- Per pagina een titel en omschrijving voor zoekmachines.
- Nieuw scherm *Menu's*: het hoofdmenu (met submenu) en het menu in de voettekst zelf indelen.

- Migratie 18: `pages.seo_title`/`seo_description` (ook in `page_revisions`), tabel `menu_items` met de vaste menu's als beginvulling.
- `cms/pages.js`: `create`, `move` (met `recordMove` per pad, menu-items mee, slot op het pad), `setOnline`, `remove`, `parentOptions`, `buildPagePath` met gereserveerde adressen en controle op blogberichten; publiceren zet `published = true`.
- `cms/menus.js` en `cms/menu-routes.js` (`/app/menus/`, recht `content`, audit `menu.*`); `site/layout.js` toont `res.locals.site.menus` met het vaste menu als terugval.
- Site gebruikt `seo_title`/`seo_description` voor `<title>` en de meta-omschrijving.
- WordPress-import maakt een verplaatste pagina niet opnieuw aan op het oude adres.

## 0.16.1 — 2026-11-21 — Meer bloktypes voor pagina's, YouTube-video met cookiekeuze en opmaakknoppen

- Nieuwe blokken voor pagina's: tekst met foto, fotogalerij, kolommen, banner, video (YouTube), veelgestelde vragen,
- Een video laadt pas als de bezoeker op *Video afspelen* klikt; tot dan maakt de browser geen verbinding met YouTube.
- Boven tekstvakken staan knoppen voor vet, cursief, kopjes, alinea, lijst en link.

- `cms/blocks.js`: bloktypes `tekst-afbeelding`, `galerij` (veldsoort `images`), `kolommen`, `banner`, `video`
  (veldsoort `youtube`, alleen het id wordt opgeslagen), `faq`, `reizen`, `reistypes`, `bestemmingen` (veldsoort
  `source` met keuzes uit de database); standaardopmaak per type (`styleDefaults`); `loadBlockData` haalt alleen de
  gegevens op die de blokken nodig hebben.
- Fotoscherm van een blok: meer foto's tegelijk voor een galerij (vergrendeld met `lockMediaForUse`), weghalen en
  volgorde in het blokformulier.
- `public/js/site.js`: video pas laden na toestemming (onthouden in localStorage); `public/js/crm.js`: opmaakknoppen.
- CSS `cms-media-text`, `cms-columns`, `cms-banner`, `cms-video`, `cms-embed`.

## 0.16.0 — 2026-11-21 — Pagina's bewerken in blokken, met concept, voorbeeld en versies

- Nieuw in het CRM onder *Website*: **Pagina's**. Wijzig de titel, bovenkop, inleiding en kopfoto van elke pagina en
- Wijzigingen komen eerst in een concept. Bekijk het voorbeeld, publiceer als het klaar is, en zet zo nodig een eerdere
- De rol *Redacteur* en *Kantoor* kunnen pagina's bewerken (nieuw recht `content`).

- Migratie 17: `pages.blocks`, `draft`, `draft_version`, `managed_in_crm`, `created_at`, `updated_at`, `updated_by`;
  tabel `page_revisions`. Bestaande `body_html` is één tekstblok geworden; de site toont alleen nog blokken.
- `app/src/cms/`: blokken-motor (`blocks.js`), concept/publiceren/versies (`pages.js`), routes `/app/paginas/`
  (`page-routes.js`) en weergave voor site en voorbeeld (`page-render.js`). Optimistische vergrendeling via
  `draft_version` (409 bij een verouderd formulier); foto's vergrendeld met `lockMediaForUse` en opnieuw bij publiceren.
- Recht `content` (beheerder, kantoor, redacteur); auditacties `pagina.*`; fotobibliotheek ziet gebruik in blokken en
  concepten.
- Import: een in het CRM gepubliceerde pagina wordt niet meer overschreven; nieuwe tekst uit de import wordt één tekstblok.
- Video's in een tekstblok blijven video's na opnieuw opschonen (volgorde van `target`/`rel`).

## 0.15.2 — 2026-11-21 — Plaatsen van een reis en Kopiëren naar nieuw vertrek

- Bij een reis in het CRM zie je hoeveel plaatsen bezet en vrij zijn. Zijn alle plaatsen bezet, dan staat de reis
- Met *Kopiëren naar nieuw vertrek* maak je in één klik een nieuwe reis (als concept) met dezelfde teksten, prijs,

- `app/src/trips/seats.js`: `bookedSeatsSql` (aanmeldingen met status ≠ `geannuleerd`), `fullyBookedSql` (vinkje of
  bezet ≥ `capacity`) en `seatSummary`; gebruikt in de lijsten en reispagina's (`site/content.js`), het aanmeldformulier
  en het CRM.
- Aanmelden: de reis wordt bij het opslaan `FOR UPDATE` vergrendeld en opnieuw geteld; vol → 409.
- `POST /app/reizen/<id>/kopieren/` (recht `reizen`, CSRF, audit `reis.gekopieerd`): concept met teksten, prijs,
  `trip_category_links`, `trip_guides`, `trip_media` en de afgeleide fotokolommen; zonder vertrekdatum, aanbieding,
  statustekst, gegarandeerd, volgeboekt en aanmeldingen; vrije slug `<slug>-kopie[-n]` (ook niet als oud adres in
  `redirects`).
- Foto's bij een reis: het herkennen van foto's uit de import zonder rij in de bibliotheek doet nu één lookup op
  `media.local_name` (plus één variantcontrole voor de rest) in plaats van een scan per adres; de galerijlimiet van 60
  telt die foto's mee.

## 0.15.1 — 2026-11-21 — Foto's bij een reis uit de fotobibliotheek

- Bij een reis in het CRM kies je nu de kopfoto, de kaartfoto en de fotogalerij (met titel en volgorde) uit de

- Migratie 16: tabel `trip_media` (reis, foto, rol `kop`/`kaart`/`galerij`, volgorde; hoogstens één kop- en kaartfoto;
  `ON DELETE RESTRICT` op de foto), gevuld uit de bestaande `hero_image_url`, `card_image_url` en `gallery`.
- `app/src/trips/trip-media.js` en routes onder `/app/reizen/<id>/fotos/` en `/galerij/` (recht `reizen`, audit
  `reis.fotos`); de afgeleide fotokolommen van de reis worden bij elke wijziging opnieuw geschreven.
- Fotobibliotheek: *gebruikt in* kijkt ook naar `trip_media`; uploaden met `terug` stuurt terug naar de reis (alleen
  `/app/reizen/<id>/`).
- Foto's uit de import die niet in de bibliotheek staan blijven bij een fotowijziging staan (kop/kaart tot je ze
  vervangt, galerij-items achteraan) tot je ze weghaalt met *Foto's uit de import weghalen*
  (`/app/reizen/<id>/fotos/import-weghalen/`).
- Alleen de galerijtekst wijzigen herschrijft de galerij niet, maar zet wel `managed_in_crm` (de import slaat de reis
  daarna over, net als bij elke andere wijziging in het CRM).
- Reizen: een gewijzigde slug geeft altijd een 301 van het oude naar het nieuwe adres, ook bij een concept.

## 0.15.0 — 2026-11-21 — Reizen aanmaken en wijzigen in het CRM

- In het CRM staat onder *Website* het scherm **Reizen**: reizen zoeken en filteren, een nieuwe reis aanmaken en een

- Migratie 15: tabel `trip_guides` (reisleiders per reis op volgorde, gevuld uit `trips.guide_id`); `trips.guide_id`
  en `trips.destinations` vervallen (landen uit `trip_category_links`); `trips` krijgt `capacity`, `managed_in_crm`,
  `created_at`, `updated_at`, `updated_by` en een index op `lower(trip_code)`.
- Nieuw `app/src/trips/trips.js` en `trip-routes.js` onder `/app/reizen/` (recht `reizen`), auditacties `reis.*`;
  slugwijziging → 301 via `recordMove`.
- Site: reisdetail toont alle reisleiders; zoeken op land via de koppeltabel; reisleiderpagina via `trip_guides`.
- Import (`tools/import-wordpress.js`): schrijft reisleiders naar `trip_guides` en slaat reizen met `managed_in_crm` over.
- Fotobibliotheek: de controle op landen (`validCountryIds`) neemt `FOR SHARE`, zodat een foto niet aan een categorie
  komt te hangen waarvan de soort tegelijk verandert. Tekst bij samenvoegen verbeterd.

## 0.14.0 — 2026-11-21 — Reistypes en landen beheren

- In het CRM staat onder *Website* het scherm **Reistypes en landen**: reistypes en landen toevoegen en wijzigen

- Migratie 14: `trip_categories` krijgt `icon`, `sort_order`, `show_on_home` en `updated_at` (index op soort en volgorde).
- Nieuw `app/src/trips/`: `slugs.js` (slug maken en controleren, `recordMove`: 301 zonder lus of keten),
  `categories.js` en `category-routes.js` onder `/app/reistypes-en-landen/` (recht `reizen`), met auditacties
  `categorie.*`. Tekst opgeschoond met `sanitizeHtml`.
- Nieuw `app/src/media/picker.js`: foto kiezen uit de bibliotheek op een bewerkscherm; `lockMediaForUse` in
  `media/library.js` vergrendelt de foto (`FOR SHARE`) bij het opslaan van een verwijzing.
- Site: categorieën op volgorde, gekozen icoon (`categoryIconName`), homepage toont de reistypes en bestemmingen met
  *tonen op de homepage* (anders zoals voorheen).

## 0.13.1 — 2026-11-21 — Geüploade foto's in de back-up

- Foto's die je in de fotobibliotheek uploadt, zitten nu in elke back-up en in de kopie op Google Drive. Na het

- Migratie 13: tabel `media_files` (grootste WebP-variant per upload, breedte, SHA-256; `STORAGE EXTERNAL`), met
  `ON DELETE CASCADE` op `media`.
- Upload schrijft de grootste variant in dezelfde transactie naar `media_files`.
- `media/library.js`: `backfillFiles()` (uploads van vóór M13), `restoreMissingFiles()` (ontbrekende bestanden terug,
  kleinere varianten via `resizeWebp`, hash gecontroleerd); bij het starten en dagelijks, met meldingen in het logboek.
- `docs/DRAAIBOEK-VPS-VERHUIZING.md` bijgewerkt.

## 0.13.0 — 2026-11-21 — Zijbalk voor CRM en Beheer

- Het CRM en Beheer hebben een vaste zijbalk links: alle onderdelen in groepen, de huidige pagina

- `crm/layout.js`: de menubalk bovenin is vervangen door een vaste zijbalk met logo, zoekveld voor Beheer (recht
  `systeem`), groepen Reizigers, Website, Gebruikers en de groepen van Beheer (`beheer/indeling.js`), en een voet met
  wachtwoord, tweestapsverificatie en uitloggen. Items volgens de rechten; het item met het langste passende pad is
  actief, zijn groep staat open.
- `public/js/crm.js` (nieuw): inklappen tot iconenbalk (localStorage), accordeon van de groepen, lade op een smal
  scherm (menuknop, achtergrond, Esc). Zonder JavaScript staan alle groepen open.
- `beheer/routes.js`: de eigen zijbalk van Beheer is vervallen; de gefilterde groepen en zoekterm gaan naar de
  zijbalk van het CRM. Wachtwoord, tweestapsverificatie en Google Drive geven hun eigen pad door voor de markering.
- `site/icons.js`: iconen voor de zijbalk. `site.css`: stijl van de zijbalk (breekpunt 800 px).
- Tests: `test/crm-sidebar.test.js`.

## 0.12.2 — 2026-11-21 — Fotobibliotheek: foto's uit de import automatisch aan landen koppelen

- Foto's van de huidige site krijgen automatisch de landen van de reizen waarin ze staan. Bij *Zonder land* staat een

- `media/library.js`: `linkImportedMedia()` (één INSERT … SELECT: landen via `trip_category_links` van reizen die
  naar de foto verwijzen, plus landpagina's; alleen importfoto's zonder land; LIKE-patroon met escapes).
- Route `POST /app/fotobibliotheek/koppelen/` (recht `media`, CSRF, audit `media.gekoppeld`); de WordPress-import
  koppelt na het downloaden van de afbeeldingen automatisch.

## 0.12.1 — 2026-11-21 — Fotobibliotheek: mappen per land, gebruikt in en verwijderen

- De fotobibliotheek toont de landen als mappen met het aantal foto's, en een map *Zonder land*.
- Bij elke foto zie je waar hij gebruikt wordt. Een geüploade foto die nergens gebruikt wordt kun je verwijderen.

- `media/library.js`: `folders()` (aantal per land en zonder land), `usage()` (reizen, berichten, pagina's,
  reisleiders, reiscategorieën en de vaste-inhoudbestanden), `remove()` (alleen uploads die nergens gebruikt worden,
  rij onder slot in een transactie, daarna de eigen `bib-*`-bestanden), `cleanupOrphans()` + dagelijkse timer.
- Route `POST /app/fotobibliotheek/:id/verwijderen/` (recht `media`, CSRF, 409 bij gebruik of importfoto, audit
  `media.verwijderd`).

## 0.12.0 — 2026-11-21 — Fotobibliotheek per land (uploaden en beschrijven)

- Nieuw in het CRM: de **Fotobibliotheek**. Upload meerdere foto's tegelijk, koppel ze aan een of meer landen en geef
- Nieuwe rol **Redacteur**: alleen de website (nu de fotobibliotheek, later pagina's en blog).

- Migratie 12: `media` krijgt `source`, `title`, `alt_text`, `caption`, `photographer`, `width`, `height`, `variants`,
  `uploaded_by`, `created_at`, `updated_at` (`original_url` mag leeg); koppeltabel `media_countries` naar
  `trip_categories`; rol `redacteur` toegestaan in `users`.
- Recht `media` (beheerder, kantoor, redacteur); menu-item *Fotobibliotheek*.
- `app/src/media/`: soort bestand op inhoud (magic bytes + `sharp`-formaat), rechtzetten, EXIF/GPS/XMP weg, WebP in
  400/800/1600/2400 px; uploads via `busboy` met grenzen (10 bestanden, 15 MB, 60 MP, 200 per uur per gebruiker,
  2 tegelijk), CSRF- en herkomstcontrole, audit `media.geupload` en `media.gewijzigd`.
- Nieuwe afhankelijkheden: `sharp`, `busboy`.

## 0.11.5 — 2026-11-21 — Blog, pagina's, FAQ, contact en aanmelden gelijk aan de huidige site (CMS-pakket E4)

- Het weblog, de tagpagina's, berichten, pagina's, de FAQ, de contactpagina en het aanmeldformulier zien er nu uit
- Nieuw in Beheer > Organisatie > Contact: het KvK-nummer voor de contactpagina.

- Nieuw `src/site/page-view.js` (vervangt `views.js`): weblog met tagbalk en uitgelicht bericht, `/tag/<slug>/`,
  inhoud in blokken (tekst, afbeelding, galerij, youtube-nocookie-video met CSP alleen op die pagina), FAQ als
  `details` per categorie, contactlayout met adresblok.
- Samenvatting als op de huidige site (`postSummary`: 197 bytes + " ..."), berekend uit de berichttekst.
- `site-content.json` versie 2: `blogTags`, `blogArchiveLink`, `featuredPost`, `galleries` en de kop van `/aanmelden/`;
  de import leest ze van de huidige site, `install.sh` importeert opnieuw bij een oudere versie.
- Aanmelden zonder reis geeft een melding (200) in plaats van een doorverwijzing.
- Instelling `orgKvk`.
- `tools/layout-compare.js` met opgeslagen live-meting en test (`LAYOUT_BASE_URL`).

## 0.11.4 — 2026-11-21 — Reizen en reisleiders gelijk aan de huidige site; video in de homepage-slider

- Het reisoverzicht, de categoriepagina's en de reispagina zien eruit als op www.avantareizen.nl: liggende reisboxen
- De reisleiders staan in een raster met staande foto's; de pagina van een reisleider toont het citaat, de woonplaats,
- De homepage-slider speelt de YouTube-video weer af, zoals nu (stil, via youtube-nocookie.com).

CMS-pakket E3 (geen migratie). Nieuw `src/site/trip-view.js` (reisbox liggend met prijsvak, reisdetail met
`trip__single`/`trip__meta`, kenmerken als compacte icoontegels, galerijstrook, reisleiderlijst en -detail) en de CSS
uit het thema, gemeten tegen de huidige site op 1440 en 375 px. Prijzen als op de huidige site (`€1849,-`). De koppen
van de lijstpagina's (reizen, reisleiders, blog, FAQ) en de extra reisleidergegevens (achternaam, woonplaats, sinds,
citaat, portret, tweede foto, galerij, volgorde) staan tot CMS-pakket G/H in `DATA_DIR/site-content.json`
(`src/site/site-content.js`, alles gecontroleerd); de import schrijft het, los met `--alleen-vaste-inhoud`
(`--alleen-homepage` blijft werken) en `install.sh` haalt het op als het ontbreekt. Gedeelde lezer
`src/site/json-store.js`. Videodia's: `videoId` gecontroleerd (11 tekens), iframe via youtube-nocookie.com zonder
geluid en knoppen, CSP `frame-src` alleen op `/` met een videodia (`src/security/csp.js`), uit bij
`prefers-reduced-motion`. "Nieuwe reizen (n)" telt alle komende nieuwe reizen (`newTripCount`). De oude kaarten,
zoeker en reisdetail-opmaak zijn weg; zoekresultaten tonen reizen als liggende boxen.

## 0.11.3 — 2026-11-21 — Homepage gelijk aan de huidige site

- De homepage ziet eruit als die van www.avantareizen.nl: de grote slider met foto's, de filterbalk "Vind jouw reis",
- In het reisoverzicht zet "Nieuwe reizen" (`/reis/?nieuw=1`) de nieuwe reizen bovenaan.

CMS-pakket E2 (homepage, geen migratie). Nieuwe `src/site/home-view.js` (slider, filterbalk, reisbox, reistypes,
inspiratie, bestemmingen, blog, over Avanta) met de klassen en maten van het thema; gemeten tegen de huidige site op
1440 en 375 px. De vaste inhoud (dia's, inspiratie, sectietitels, "over Avanta", volgorde van de reistypes) staat tot
CMS-pakket H in `DATA_DIR/homepage.json` (`src/site/homepage.js`: alleen tekst met maximumlengte, links naar een eigen
pad of https, foto's onder `/media/`; zonder bestand de teksten van de huidige site). De import leest de huidige
homepage (`parseHome`) en schrijft dat bestand, ook los met `--alleen-homepage`; `install.sh` doet dat zelf als het
bestand ontbreekt. Een YouTube-dia wordt een foto (stilstaande afbeelding van de video), zonder iframe of extern
script. Sliders en de bestemmingsstrook in `public/js/site.js` (automatisch wisselen pauzeert bij muis of focus en
staat uit bij `prefers-reduced-motion`; zonder JavaScript staat de eerste dia er). `upcomingTrips` kent `newFirst`
(`/reis/?nieuw=1`). Mobiel schuift de homepage niet meer onder de witte kop.

## 0.11.2 — 2026-11-21 — Ontwerp gelijk aan de huidige site: basis, kop en voettekst

- De website lijkt nu op www.avantareizen.nl: dezelfde kleuren, lettertypes en knoppen, een vaste witte kop met

CMS-pakket E1 (ontwerp, geen migratie). `site.css` opnieuw opgebouwd vanuit het thema van de huidige site: achtergrond
`#f7f7f7`, tekst `#6b6b6b`, koppen Playfair Display 900 (nu lokaal), container 1280 px, breekpunten 1024 en 768 px,
secties 90/75/45 px, sectietitel 44/30 px, subtitels en knoppen in hoofdletters met letterafstand 1pt, knoppen
terracotta met korrel (20 × 40 px). Nieuwe kop (`header-main`): sticky, 92 px, papierrand, submenu bij aanwijzen,
zoekvenster als laag (`/zoeken/`), op de homepage doorzichtig met wit logo tot je scrolt; mobiel een balk van 60 px
met uitschuifmenu en uitklapbare submenu's (werkt ook zonder JavaScript). Nieuwe paginakop (titel 90/70/40 px,
cursieve pretitel, reis met landen links en "Naar overzicht") en voettekst (`footer-main`). Eigen SVG-iconen in
`src/site/icons.js`. Afbeeldingsadressen in style-attributen gaan door `cssImageUrl` (alleen eigen pad of https,
geen tekens die de CSS openbreken). Social-media-adressen uit Beheer staan nu ook in `res.locals.site.social`.
Het CRM houdt zijn rustige knoppen en koppen.

## 0.11.1 — 2026-11-21 — Oude aanmeldingen: kerkgenootschap en gezondheid gaan mee

- Bij het omzetten van aanmeldingen van vóór de personen-tabel gaan kerkgenootschap en medische bijzonderheden nu mee

- `persons.backfillPersons`: art. 9-blokken worden overgenomen; per ingevuld art. 9-veld een `consents`-regel met
  `LEGACY_ART9_TEXT_VERSION` ('oud-formulier, geen losse art. 9-toestemming') en de oorspronkelijke `consent_at`.
  Lege velden geven geen art. 9-toestemming. Al omgezette aanmeldingen veranderen niet.
- Zo'n regel telt in het CRM niet als gegeven toestemming: nieuwe art. 9-gegevens opslaan kan er niet op (422), en de
  deelnemerspagina toont "niet los gegeven". Intrekken (en daarmee wissen) kan wel.

## 0.11.0 — 2026-11-21 — Aanmeldingen in het CRM (migratie 11)

- In het CRM staat nu het scherm *Aanmeldingen*: alle aanmeldingen met filter op status en reis. Per aanmelding zet

- Migratie 11: `bookings.confirmed_at`, `cancelled_at`, `cancel_reason`, `status_changed_at`, CHECK op de status en
  index `(status, created_at)`; tabel `booking_events` (van/naar-status, gebruiker, notitie).
- `crm/booking-routes.js`: `GET /app/aanmeldingen/` (filters status, reis, zoeken; 50 per pagina), `GET …/:id/`,
  `POST …/:id/status/` (vaste overgangen, rij `FOR UPDATE`, verouderd formulier → 409, annuleren alleen met reden),
  `POST …/:id/notitie/`; recht `aanmeldingen`, reisleider tot de eigen-vertrekbeperking 403. Audit
  `aanmelding.status` en `aanmelding.notitie`, zonder de notitie zelf.
- Menu en overzicht: *Aanmeldingen*; op de deelnemerspagina linkt de referentie naar de aanmelding.
- CSS: statuslabel, historie; `.crm-facts` met vaste kolomverhouding (lange labels lopen niet meer buiten beeld op 375 px).

## 0.10.3 — 2026-11-21 — Mogelijke dubbelen samenvoegen

- Een deelnemer die als *mogelijk dubbel* is gemarkeerd, kan kantoor nu samenvoegen met de oorspronkelijke persoon:

- `crm/person-merge-routes.js`: `GET/POST /app/deelnemers/:id/samenvoegen/` (alleen voor een persoon met
  `duplicate_of`, nooit naar zichzelf; beide rijen in één query op id-volgorde `FOR UPDATE`, zodat er geen deadlock is; formulier gebonden aan het paar via `met`, anders 409) en `POST
  …/niet-dubbel/`; recht `deelnemers.wijzigen`, blokkeuze alleen met het `gegevens.*`-recht van dat blok (anders
  aanvullen). Audit `deelnemer.samengevoegd` (plus per blok met gegevens op het dubbel de keuze, nooit waarden) en `deelnemer.geen-dubbel`. Toestemmingen gaan altijd mee: ze zijn het bewijs van wat de persoon heeft gegeven.
- `persons.mergePersons`: NAW per keuze, blokken `fill`/`keep`/`remove` (opnieuw versleuteld met de AAD van de
  blijvende persoon), `bookings`, `consents` en andere dubbels verhuizen mee, dubbel verwijderd, `match_key` opnieuw.
  `persons.findPerson` voor beide routebestanden.

## 0.10.2 — 2026-11-21 — Deelnemers in het CRM

- In het CRM staat nu het scherm *Deelnemers*: zoeken, per persoon de gegevens, aanmeldingen en toestemmingen.
- Een toestemming voor kerkgenootschap of gezondheid kan worden ingetrokken; de bijbehorende gegevens worden dan gewist.

- `crm/person-routes.js`: `GET /app/deelnemers/` (zoeken per woord met LIKE-escaping, filter `dubbel=1`, pagina's van
  50), `GET /app/deelnemers/:id/`, `POST …/toon/` (blok openen, audit `deelnemer.toon.<blok>`), `POST …/` (NAW,
  `match_key` opnieuw), `POST …/blok/` (blok wijzigen; art. 9 alleen met geldige toestemming), `POST
  …/toestemming/:id/intrekken/` (alleen samen met de persoon opgezocht; wist het blok).
- Nieuw recht `deelnemers.wijzigen` (beheerder, kantoor). `TRIP_SCOPED_ROLES`, `roleHasGlobalRight` en
  `auth.requireGlobalRight`: de reisleider krijgt schermen over álle records pas met de eigen-vertrekbeperking.
- `validateFields` in `booking/fields.js` (deel van de velden controleren); `persons.writeBlock` en `refreshMatchKey`.
- CSS: zoekbalk, twee kolommen, blokken, feitenlijst; `.crm-table-wrap` met `position: relative` (geen horizontale
  scroll van de pagina door verborgen kolomkoppen).

## 0.10.1 — 2026-11-21 — Balk "Deze website is in ontwikkeling"

- Bovenaan de website staat nu een balk die bezoekers laat weten dat de site nog in ontwikkeling is. Zet hem aan of uit

- Instellingen `devBannerEnabled` (standaard aan) en `devBannerText` (één regel, verplicht, max. 200 tekens) in
  `SETTING_FIELDS`, met de sectie `ontwikkeling` in de groep Organisatie van Beheer. Geen migratie: de waarden staan in
  de bestaande tabel `settings`, wijzigen met audit zoals elke instelling.
- `site-settings.js` geeft `devBanner` (de tekst, of leeg als de balk uit staat); `renderPage` toont die ge-escaped
  boven de kop van elke publieke pagina, ook op 404, 500 en de onderhoudspagina. Het CRM gebruikt zijn eigen layout en
  toont de balk niet.
- CSS `.dev-banner` in `--av-accent-dark` met witte tekst (contrast 4,9:1), compacter onder 640 px.
- Tests: `test/dev-banner.test.js` (validatie, escaping, plek, standaard aan, wijzigen en uitzetten met audit, niet in
  het CRM, 403 zonder recht `systeem`).

## 0.10.0 — 2026-11-21 — Personen en toestemmingen in het CRM (migratie 10)

- Een aanmelding komt nu ook bij een persoon in het CRM: één persoon, meerdere reizen. Dezelfde persoon wordt herkend
- Kerkgenootschap en bijzonderheden (gezondheid) zijn vrijwillig en worden alleen bewaard met een eigen

- Migratie 10: tabellen `persons` (NAW leesbaar; `identity_data`, `special_data`, `health_data`, `emergency_data`
  apart versleuteld met AAD `persons:<blok>:<id>`; `match_key` = HMAC-SHA256 over e-mail + geboortedatum met een via
  HKDF afgeleide sleutel; `duplicate_of`) en `consents` (`voorwaarden`, `art9_religie`, `art9_gezondheid`, met
  `text_version`); `bookings.person_id`, `bookings.sensitive_data` mag leeg.
- `crm/persons.js`: zoeken of aanmaken in de transactie van de aanmelding (advisory lock per e-mailadres), alleen lege
  velden aanvullen, anders eerst een bestaand dubbel met dezelfde `match_key` hergebruiken en pas dan een nieuwe
  persoon met `duplicate_of`; een niet te openen blok geeft geen 500 maar een mogelijk dubbel; toestemmingen
  vastleggen; `backfillPersons` zet bij het starten oude aanmeldingen om (per aanmelding een transactie, een fout per
  rij telt als mislukt en houdt de rest niet tegen; art. 9-gegevens zonder losse toestemming gaan niet mee).
- `vault.deriveKey(doel)` (HKDF-SHA256) voor afgeleide sleutels.
- Aanmeldformulier: kerkgenootschap niet meer verplicht; vinkjes `consent_religion` en `consent_health` (`consentFor`),
  verplicht zodra het bijbehorende veld is ingevuld.

## 0.9.1 — 2026-11-21 — Time-out op de databaseverbinding

- Als de database even niet bereikbaar is, blijft de site niet meer eindeloos laden: na enkele seconden verschijnt een

- `database/db.js`: `connectionTimeoutMillis` (standaard 5000 ms, `DATABASE_CONNECT_TIMEOUT_MS`) en
  `idleTimeoutMillis` (30 s) op de pool; ongeldige waarden in `DATABASE_POOL_SIZE` vallen terug op 10.
- `pool.on('error')`: een verbinding die in rust wegvalt laat het proces niet meer crashen (alleen de foutcode gelogd).

## 0.9.0 — 2026-11-21 — Tweestapsverificatie voor het CRM

- Tweestapsverificatie in het CRM: na het wachtwoord een code uit een authenticator-app (bijv. Microsoft of Google
- Aanzetten kan alleen met een activatiecode van de beheerder (Gebruikers > gebruiker > Activatiecode maken), zodat een
- Een beheerder kan de tweestapsverificatie van een collega uitzetten als die zijn toestel kwijt is.
- Na deze update logt iedereen opnieuw in.

- Migratie 9: `users.totp_secret` (versleuteld, AAD `users:totp:<id>`), `totp_enabled_at`, `totp_last_step`,
  `totp_recovery` (SHA-256), `totp_activation_hash`/`totp_activation_expires_at`; `sessions.mfa_setup_ok`; bestaande
  sessies vervallen. Verkeerde codes per account in `users.totp_failures` (5 per kwartier, overleeft een herstart).
- Activatiecode (eenmalig, 7 dagen, SHA-256) nodig voor elk aanzetten van 2FA; bij gebruik meteen gewist, daarna mag alleen die sessie instellen
  (`POST /app/tweestaps/activeren/`, `POST /app/gebruikers/:id/activatiecode/`).
- `crm/totp.js` (TOTP volgens RFC 6238, herstelcodes) en `crm/qr-code.js` als eigen code zonder bibliotheek; `crm/two-factor.js`
  met de opslag, de codestap `/app/inloggen/code/` en het scherm `/app/tweestaps/` (instellen, nieuwe herstelcodes,
  uitzetten als het niet verplicht is).
- Halve sessie na het wachtwoord (`mfa_ok` onwaar, 15 minuten, alleen de tweede stap bereikbaar); na de code een nieuwe
  sessie met een nieuw token. Verkeerde codes tellen per account in de database (5 per kwartier), los van het IP-adres.
- Instelling `mfaRequiredFor` (Beheer > Toegang en beveiliging > Tweestapsverificatie): niemand (standaard, optioneel),
  rollen met `gegevens.*`-rechten of iedereen. Gebruikerslijst toont de 2FA-stand; beheerder kan 2FA uitzetten
  (`POST /app/gebruikers/:id/tweestaps/`). Nieuwe auditacties voor alle stappen.
- `vault.seal`/`open` met optionele context (AAD).

## 0.8.0 — 2026-11-21 — Bewaking en meldingen

- Beheer > Systeem > Bewaking en meldingen: de app controleert elke vijf minuten de back-up, de kopie op Google Drive, de hersteltest, het versturen van mail, de schijfruimte, het aantal fouten en de laatste update. Een probleem wordt een incident met een melding per mail en eventueel webhook (Teams, Slack, Discord, ntfy); is het opgelost, dan volgt ook een melding.
- Optioneel een heartbeat-URL (bijvoorbeeld Healthchecks.io of Uptime Kuma), zodat je ook gewaarschuwd wordt als de hele server plat ligt.

- Migratie 8 (`beheer: bewaking`): tabel `monitor_incidents` met een unieke gedeeltelijke index (hoogstens één open incident per controle) en een index op `opened_at`.
- `app/src/system/monitor.js`: controles, incidenten openen/bijwerken/sluiten, één gebundelde melding per ronde (nieuw, ernstiger, herinnering na `monitorRepeatHours`, opgelost), heartbeat zolang er geen ernstig incident open staat, gesloten incidenten een jaar bewaard. Meldingen bevatten geen persoonsgegevens, adressen of URL's.
- `app/src/security/safe-request.js`: kort https-verzoek alleen naar een openbaar adres (via `netguard`), verbinding naar het gecontroleerde IP, geen omleidingen, tijdslimiet.
- `app/src/beheer/monitor-routes.js`: stand per controle, open en gesloten incidenten, laatste meldingen, *Nu controleren* (12 per tien minuten) en *Testmelding versturen* (5 per tien minuten, in het auditlog).
- Instellingen `monitorEnabled`, `monitorEmail`, `monitorWebhookUrl` en `monitorHeartbeatUrl` (versleuteld), `monitorRepeatHours`, `monitorBackupMaxHours`, `monitorDiskMinPercent`, `monitorErrorsPerHour`. Het overzicht van Beheer toont open incidenten.

## 0.7.0 — 2026-11-21 — Logboek met foutcodes en debugmodus

- Bij een fout ziet de bezoeker een korte foutcode; onder Beheer > Systeem > Logboek staat die fout met de details, samen met trage verzoeken en waarschuwingen van achtergrondtaken.
- Beheer > Systeem > Foutopsporing: een debugmodus die beheerders de details meteen op de foutpagina toont, de drempel voor trage verzoeken en de bewaartermijn van het logboek.

- Migratie 7 (`beheer: logboek`): tabel `app_logs` met indexen op tijd, niveau, bron, foutcode en request-id, plus de gedeeltelijke index `audit_log_ip_idx` op `audit_log (created_at) WHERE ip_prefix IS NOT NULL` voor het opschonen van IP-adressen.
- `app/src/system/app-log.js`: gebufferd logboek (batch-insert, gelijke meldingen samengevoegd met teller, grens per minuut, terugval naar de console), privacyfilter (geheimen, e-mailadressen, IBAN's), genormaliseerde paden, foutcodes (8 hex) en request-id's (12 hex), opschonen op `logRetentionDays` en maximaal 100.000 regels; `console.warn`/`console.error` komen ook in het logboek.
- Elk verzoek krijgt `X-Request-Id`; trage verzoeken (`logSlowMs`) komen in het logboek. Nieuwe foutafhandeling: foutcode op de 500-pagina, details alleen in debugmodus (`debugMode`) en alleen voor gebruikers met recht `systeem`.
- `app/src/beheer/log-routes.js`: `/app/beheer/logboek/` met filters op niveau en bron, zoeken op foutcode, request-id of tekst, 50 per pagina op id (limiet 120 per minuut).

## 0.6.0 — 2026-11-21 — Updates vanuit de app, onderhoudsmodus en servertaken

- Beheer > Systeem > Updates en onderhoud: zie welke versie klaarstaat met de releasenotes, start de update zelf met
- Onderhoudsmodus: tijdens een update en met de hand kan niemand iets versturen of opslaan; elke pagina toont een
- Beheer > Systeem > Servertaken: een afvinklijst voor taken op de server, met één vast commando voor de Proxmox-host.

- `app/src/system/system-update.js`: koppeling met `deploy/apps01/update.sh` via `/update/status` (alleen-lezen:
  `status.json`, `run.json`, `changelog.md`, `maintenance.json`) en `/update/request` (`request.json` met de commit of
  `check: true`, `policy.json`); alles gesaneerd, schrijven via tijdelijk bestand + rename, een te oude uitrol of
  onderhoudsbestand verloopt; afgeronde uitrollen één keer in het auditlog.
- `app/src/system/maintenance.js` + `request-context.js`: 503 met Retry-After op elk schrijfverzoek tijdens onderhoud
  (behalve inloggen/uitloggen, en bij handmatig onderhoud het uitzetten), balk in de site- en CRM-layout via
  AsyncLocalStorage. Instellingen `updateAuto`, `maintenanceMode`, `maintenanceMessage`, `hostTasksDone`.
- `app/src/system/host-tasks.js` + `deploy/apps01/servertaken.sh`: `HOST_TASKS` met één vast commando (script op de
  exacte commit van main), acties `status`, `logs`, `update`, `openstaand`; gedane taken in `update/status/host-tasks.json`.
- `update.sh`: aanvraag eerst lezen en weghalen, bouwen vóór de onderhoudsmodus (`INSTALL_PHASE=build` in
  `install.sh`), back-up, wisselen, versiecontrole op `/api/health`, terugval en `.failed-commit`; alles in `main()`.
  `install.sh` maakt `update/status` (root) en `update/request` (uid 1000), de path-unit `avanta-update-now.path` en
  vervangt het updatescript via rename. Compose koppelt beide mappen.
- Tests: `app/test/system-update.test.js`, `tests/deploy-update.test.js` (update.sh met echte git-repo en nep-docker).

## 0.5.0 — 2026-11-20 — Wekelijkse hersteltest van de back-ups

- Beheer > Back-ups en herstel > Hersteltest: elke week controleert de server dat de nieuwste back-up echt terug te

- `deploy/apps01/restore-test.sh` + systemd (`avanta-restore-test.timer`, zondag 04:30; `avanta-restore-test-now.path`
  voor *Nu testen*), geïnstalleerd door `install.sh`: ontsleutelen als stroom (`cli.js decrypt <naam> -`), terugzetten
  in een wegwerp-PostgreSQL 17 op een intern netwerk, het huidige app-image daarop starten (health + homepage) en rijen
  per tabel vergelijken; altijd opruimen.
- `app/src/backup/restore-test.js`: uitslag bepalen en begrensd bewaren (`restore-test.json`, 12 runs; waarschuwing bij
  meer dan 25% en meer dan 20 rijen verschil), test van de Drive-kopie (download, volledig ontsleutelen, vergelijken met
  de lokale back-up; wekelijks en op verzoek, `drive-restore-test.json`).
- `cli.js`: `decrypt <back-up> -` (naar stdout) en `restore-test-result` (JSON op stdin).
- Beheer: pagina *Hersteltest* met uitslagen en *Nu testen* (server en Drive, 3 per uur, in het auditlog).

## 0.4.9 — 2026-11-20 — Kopie van de back-ups op Google Drive

- Beheer > Back-ups en herstel > Google Drive: elke back-up gaat (versleuteld) ook naar een map op Google Drive,

- `app/src/backup/drive.js`: OAuth 2.0 (scope `drive.file`, eenmalige state van 15 minuten gebonden aan de beheerder),
  refresh-token versleuteld in de instellingen (`driveRefreshToken`, in geen formulier), map zoeken/maken, hervatbare
  upload als stroom, bewaartermijn op Drive (alleen eigen back-upnamen), stand en gebeurtenissen in `drive-state.json`
  (nooit tokens), synchroniseren na elke back-up en elk uur (na een fout een kwartier wachten, na een ingetrokken token
  pas na opnieuw koppelen), downloaden voor de hersteltest.
- Beheer: sectie *Google Drive* (instellingen `driveEnabled`, `driveClientId`, `driveClientSecret`, `driveFolderName`,
  `driveKeepCount`), terugkeeradres, koppelen, ontkoppelen (token ingetrokken bij Google; lukt dat niet, dan meldt Beheer dat met de
  stappen om het zelf in te trekken), Nu synchroniseren (6 per
  tien minuten); koppelen en ontkoppelen in het auditlog. De terugkeer van Google werkt zonder sessie en
  controleert opnieuw of de beheerder nog actief is met het recht `systeem`.
- `docs/GOOGLE-DRIVE.md`: Google Cloud-project, toestemmingsscherm en OAuth-client instellen.

## 0.4.8 — 2026-11-20 — Versleutelde dagelijkse back-ups

- Beheer > Back-ups en herstel: de app maakt elke nacht een versleutelde back-up van de database, met een overzicht,

- `app/src/backup/backups.js`: `pg_dump -Fc` als stroom door AES-256-GCM (sleutel via HKDF van de hoofdsleutel,
  sleutel-id in de kop), controle na het maken, bewaartermijn (nieuwste drie blijven), statusbestand en planner (elk
  kwartier; dagelijks op het ingestelde uur in Europe/Amsterdam, na een fout een uur wachten). Het wachtwoord gaat via
  `PGPASSWORD`, nooit in de argumenten.
- `app/src/backup/cli.js`: `create [--update]`, `list`, `decrypt <back-up> <doel>`; maakt nooit een nieuwe hoofdsleutel.
- Beheer: sectie *Back-ups* (instellingen `backupEnabled`, `backupHour`, `backupKeepDays`), *Nu maken* (op de
  achtergrond, 6 per uur), downloaden (10 per uur),
  lijst; maken en downloaden in het auditlog.
- Image: `postgresql17-client`; `deploy/apps01/update.sh` maakt vóór elke update een back-up; CI installeert de
  PostgreSQL 17-client voor de tests en controleert `pg_dump` in het image.
- Eerste versie van `docs/DRAAIBOEK-VPS-VERHUIZING.md` (terugzetten van een back-up).

## 0.4.7 — 2026-11-20 — Onzichtbare captcha op het contact- en aanmeldformulier

- Het contact- en aanmeldformulier kunnen een onzichtbare captcha (Google reCAPTCHA v3) krijgen tegen spam, naast de

- `security/captcha.js`: controle van het token bij Google (vast adres), met minimale score, juiste actie per
  formulier en een keuze bij een onbereikbaar Google (doorlaten of blokkeren met 503). Alleen actief met schakelaar,
  geldige sitesleutel en geheim; anders niets van Google in de pagina en de CSP ongewijzigd.
- De CSP krijgt de reCAPTCHA-adressen alleen op `/contact/` en `/aanmelden/`, nooit in het CRM. `public/js/captcha.js`
  laadt Google pas als iemand het formulier invult en zet vlak voor het verzenden een vers token in het formulier.
- De controle komt na honeypot, tijdstempel en veldcontrole: een ongeldig formulier kost geen verzoek aan Google.
- Beheer: instellingen `captchaEnabled`, `captchaSiteKey`, `captchaSecret` (versleuteld), `captchaMinScore`,
  `captchaOnUnreachable`; status, controle van de geheime sleutel (10 per tien minuten) en de laatste 20 uitkomsten
  (zonder tokens of IP-adressen).

## 0.4.6 — 2026-11-20 — Sessieduur en bewaartermijnen instelbaar

- In Beheer > Toegang en beveiliging > Sessies en bewaartermijnen stel je in na hoeveel uur zonder activiteit iemand

- Instellingen `sessionIdleHours` (1–24, standaard 8), `sessionMaxDays` (1–30, standaard 7), `auditRetentionMonths`
  (6–120, standaard 24), `auditIpRetentionDays` (7–730, standaard 90) en `notFoundRetentionDays` (7–365, standaard 90).
- `crm/auth.js`: de sessieduur komt uit de instellingen; korter geldt meteen, ook voor bestaande sessies (een sessie
  ouder dan de maximale duur telt als verlopen), een langere maximale duur alleen voor nieuwe sessies; de cookie krijgt de ingestelde levensduur.
- Dagelijks onderhoud (`purgeExpired`): auditregels na de bewaartermijn weg, IP-voorvoegsels in het auditlog na hun
  termijn gewist (de regel blijft), sessies ouder dan de maximale duur weg; de 404-lijst volgt de eigen termijn.

## 0.4.5 — 2026-11-20 — Meldingen aan kantoor en mail-opmaak

- Kantoor krijgt een mail bij een nieuw bericht via het contactformulier en bij een nieuwe aanmelding (instelbaar in
- Alle mails van de app hebben nu de huisstijl: logo, een gekleurde titelbalk en een voettekst (Beheer > E-mail >

- `mail/layout.js`: e-mailveilige HTML (tabellen, inline stijlen, alle waarden ge-escaped) met platte-tekstversie en
  het logo als ingebedde bijlage (`cid:`); kleur van de titelbalk met contrastcontrole (minimaal 4,5 tegen wit).
- `mail/notifications.js`: melding na het opslaan van een contactbericht of aanmelding, zonder dat de bezoeker wacht;
  een mislukte melding verandert niets aan de inzending en staat in het overzicht van de mailserver. Een aanmelding gaat
  zonder bijzondere gegevens (geboortedatum, kerk, paspoort, noodnummer, bijzonderheden) de deur uit.
- Instellingen `notifyEmail`, `notifyContact`, `notifyBooking`, `mailHeaderColor`, `mailFooterText`; de testmail
  gebruikt de nieuwe opmaak. Voorbeeld op `/app/beheer/mail-opmaak/voorbeeld/` (recht `systeem`).
- Naar aanleiding van de review van B1: Teredo (`2001::/32`) en 6to4 (`2002::/16`) gelden niet als openbaar adres,
  de limietstatus (429) volgt uit een eigen veld in plaats van de meldingstekst, en de ongebruikte `mailer.verify` is weg.

## 0.4.4 — 2026-11-20 — E-mail versturen via een eigen mailserver

- In Beheer staat een nieuw onderdeel *E-mail > Mailserver*: stel een SMTP-server of een Exchange Online-connector in,

- `mail/mailer.js` (nodemailer): SMTP met inloggen of Exchange Online-connector (poort 25, zonder inlog). Verbinden
  alleen met een openbaar adres (`security/netguard.js`, tegen SSRF), STARTTLS verplicht zonder SSL/TLS, certificaat
  gecontroleerd op de servernaam, TLS 1.2 of hoger, geen kop-injectie via onderwerp of afzender. Leesbare meldingen bij
  fouten (inloggen, TLS, time-out, geweigerde verbinding of afzender) zonder adressen of wachtwoord.
- `mail/wan-ip.js`: WAN-IP (IPv4) van de server via vaste opzoekdiensten, een uur bewaard, voor de connector.
- Instellingen `mailMode`, `mailHost`, `mailPort`, `mailSecure`, `mailUser`, `mailPassword` (versleuteld),
  `mailFromName`, `mailFromAddress`, `mailReplyTo` in de nieuwe groep *E-mail* van Beheer.
- Testmail (5 per tien minuten per beheerder, in het auditlog als `mail.test` zonder adres) en een overzicht van de
  laatste 20 verzendingen in het geheugen, zonder adressen of inhoud.

## 0.4.3 — 2026-11-20 — Google Analytics met cookiekeuze

- In Beheer > Vindbaarheid kun je Google Analytics (GA4) aanzetten met je meet-ID. Bezoekers kiezen eerst zelf of ze

- Instellingen `analyticsEnabled` en `analyticsMeasurementId` (alleen een geldig `G-…`-ID), sectie *Google Analytics en
  cookies*; `site/analytics.js` (`activeMeasurementId`, `cspWith`).
- Zonder actief meet-ID: niets in de pagina en de Content-Security-Policy ongewijzigd. Met meet-ID (alleen de publieke
  site, nooit `/app/`): `data-analytics` op `<body>`, extern script `public/js/analytics.js`, knop *Cookie-instellingen*
  in de voettekst; `script-src` krijgt `https://www.googletagmanager.com`, `connect-src` ook `*.google-analytics.com` en
  `*.analytics.google.com`, `img-src` `*.google-analytics.com` en `*.googletagmanager.com` (beacon). Geen inline scripts.
- Consent Mode v2: standaard alles geweigerd; Accepteren zet alleen `analytics_storage` aan en laadt dan pas gtag
  (`allow_google_signals: false`); keuze met versie en datum in localStorage; weigeren of intrekken zet `ga-disable-<id>`
  en wist de `_ga`-cookies, ook bij een eerder bewaarde weigering.

## 0.4.2 — 2026-11-20 — Doorverwijzingen en 404-lijst in Beheer

- In Beheer > Vindbaarheid kun je oude adressen doorverwijzen naar de nieuwe pagina (301 of 302).
- *Niet gevonden (404)* toont welke adressen bezoekers en zoekmachines vragen die niet bestaan, met een knop om ze

- Migratie 6: tabellen `redirects` (uniek `from_path`, status 301/302, notitie, teller) en `not_found_log` (pad, aantal,
  eerste/laatste keer, host van de verwijzer; indexen op `last_seen_at` en `hits`).
- `site/redirects.js`: genormaliseerde paden, doorverwijzingen in het geheugen (middleware vóór statische bestanden en
  site; alleen GET/HEAD, querystring gaat mee, pad zonder slash telt ook met slash), 404's en gebruik geteld in het
  geheugen en per minuut weggeschreven, hoogstens 5000 regels (de vaakst gevraagde nieuwe eerst), opruimen na 90 dagen;
  is de lijst vol, dan wijken eenmalige regels na 7 dagen. Ruis van scanners (verborgen bestanden, `.php`/`.env` e.d.,
  `/wp-admin`) telt niet mee; paden die al in de lijst staan tellen door, ook als het geheugen vol is.
  Nooit querystring, volledige verwijzer of IP-adres (AVG); `/app/` en `/api/` (ook in hoofdletters) vallen erbuiten.
- `beheer/redirect-routes.js`: secties *Doorverwijzingen* (toevoegen met controle op dubbel, ketens, lussen, homepage en
  CRM; filteren; verwijderen) en *Niet gevonden (404)* (doorverwijzen, regel verwijderen, lijst leegmaken). Auditacties
  `doorverwijzing.aangemaakt`, `doorverwijzing.verwijderd`, `niet-gevonden.verwijderd` en `niet-gevonden.geleegd` (nooit
  een pad uit de 404-lijst in het auditlog).

## 0.4.1 — 2026-11-20 — Vindbaarheid instellen in Beheer

- In Beheer staat nu de groep **Vindbaarheid**: zoekmachines toelaten (met wachtwoord), het basisadres, de titels en
- Bij *Contact en organisatie* kun je ook het adres en de social-media-pagina's invullen voor zoekmachines.

- Nieuwe instellingen in `SETTING_FIELDS`: `seoIndexing` (startwaarde `SITE_INDEXABLE`, `confirmOn`: aanzetten vraagt het
  wachtwoord, 5 pogingen per kwartier, ook bij terugzetten naar een startwaarde die aan staat), `siteUrl` (startwaarde `SITE_URL`), `siteName`, `homeTitle`, `defaultDescription`,
  `socialImage`, `googleVerification`, `bingVerification`, `robotsExtra`, `sitemapExclude`, `llmsEnabled`, `llmsIntro`,
  `orgStreet`, `orgPostalCode`, `orgCity` en `social*`; eigen controle per instelling met `validate`.
- `site/site-settings.js`: `res.locals.site` per verzoek; site-, aanmeld- en foutpagina's, robots.txt, sitemap en JSON-LD
  lezen basisadres, naam, titels, omschrijving, afbeelding en contact daaruit (zonder herstart).
- `X-Robots-Tag: noindex` staat standaard op elk antwoord en verdwijnt alleen als indexeren aan staat (nooit onder `/app/`, ook niet in hoofdletters, en nooit op een 404 of 500).
- `/llms.txt` (alleen bij indexeren en `llmsEnabled`), verificatie-metatags, `PostalAddress` en `sameAs` in `TravelAgency`.
- Sitemap-cache per basisadres en uitsluitingen; uitsluiten op pad of met `*` op alles eronder.
- Beheer-formulier: een ontbrekend tekstveld laat de instelling ongewijzigd (een dubbel veld blijft ongeldig).
- Extra robots.txt-regels sluiten aan op de groep `User-agent: *`, zodat een losse `Disallow:` voor alle crawlers geldt.

## 0.4.0 — 2026-11-20 — Beheer met instellingen

- Nieuw onderdeel **Beheer** in het CRM (alleen voor de beheerder): een zijbalk met zoekveld, een systeemoverzicht en
- De contactgegevens in de voettekst van de site (telefoon en e-mail) zijn nu aan te passen in Beheer.

- Migratie 5: tabel `settings` (sleutel, waarde, gewijzigd op/door).
- `src/beheer/settings.js`: register `SETTING_FIELDS` (tekst, e-mail, URL, tekstvak, ja/nee, getal, keuze, geheim) met
  controle op de server; volgorde database → omgevingsvariabele → standaard; geheimen versleuteld met de hoofdsleutel en
  gebonden aan de naam van de instelling, in het scherm alleen "ingesteld" met de laatste 4 tekens; terugzetten naar de
  startwaarde; opslaan en auditlog in één transactie.
- `src/beheer/indeling.js` + `routes.js`: `/app/beheer/` met groepen, zoeken (ook zonder JavaScript), systeemoverzicht en
  generieke instellingenformulieren; nieuw recht `systeem` (rol beheerder), menu-item *Beheer*.
- Contactgegevens uit Beheer in de voettekst en de JSON-LD van de homepage (`res.locals.contact`).
- Auditacties `instelling.gewijzigd` en `instelling.teruggezet` (alleen de naam van de instelling, nooit de waarde).

## 0.3.0 — 2026-11-20 — CRM - inloggen, rollen en auditlog

- Het CRM heeft een eigen beveiligde omgeving op `/app/`: inloggen, gebruikers met een rol (beheerder, kantoor,

- Migratie 4: tabellen `users` (uniek e-mailadres, rol, scrypt-hash), `sessions`
  (alleen SHA-256 van het token, inactiviteit 8 uur, maximaal 7 dagen) en `audit_log` (zonder persoonsgegevens,
  ingekort IP-adres).
- `app/src/crm/`: rechten als sleutels en rollen als bundels (`rights.js`), `requireRight` en CSRF-controle per route
  (`auth.js`), scrypt-wachtwoorden met rehash (`passwords.js`), inloggen/uitloggen/installatie/eigen wachtwoord
  (`routes.js`), gebruikersbeheer en auditlog (`users.js`).
- `/app/` krijgt `Cache-Control: no-store` en `noindex`; algemene limiet per IP, plus limieten op inloggen, installatie
  en wachtwoord wijzigen. Hoogstens 5 mislukte pogingen per kwartier per account en IP-reeks, pogingen vanuit 30 verschillende IP-reeksen
  binnen een uur zetten het account tot het einde van dat uur dicht (één reeks telt hoogstens eens per uur). Auditlog: bewaartermijn 2 jaar, dagelijks opgeruimd.
- `form-guard.js`: herkomstcontrole los beschikbaar als `isCrossSite`.

## 0.2.2 — 2026-11-20 — Contactformulier op /contact/ en SEO-restpunten

- Bezoekers kunnen via de contactpagina een bericht sturen; het bericht wordt bewaard voor het CRM.
- Vanaf een reis (`/contact/?reis=<slug>`) staat het onderwerp al ingevuld en wordt de reis bij het bericht bewaard.

- Migratie 3: tabel `contact_messages` (naam, e-mail, telefoon, onderwerp, bericht, `trip_slug`, status `nieuw`,
  `consent_at`) met index op `(status, created_at)`.
- Nieuw `app/src/contact/` (`fields.js` met validatie, `routes.js` met formulier en verwerking); `site/routes.js` toont
  het formulier onder de geïmporteerde inhoud van `/contact/`. Fouten geven 422 met Nederlandse meldingen, succes een
  303 naar `/contact/?verzonden=1`. Geen mailverzending.
- Nieuw `app/src/security/form-guard.js`: herkomstcontrole (403), limiet per bezoeker (429), honeypot en ondertekend
  tijdstempel per formulier, voor `/contact/` en `/aanmelden/`. Alleen een ingevulde honeypot wordt nog stil
  genegeerd; een ongeldig, verlopen of te snel token geeft 422 met de ingevulde waarden, een melding en een nieuw
  token, zodat een bezoeker het formulier opnieuw kan versturen.
- Contact- en aanmeldformulier verwijderen stuurtekens (zoals NUL) uit de invoer; die gaven eerder een 500 bij het opslaan.
- Het akkoord-vakje telt alleen bij precies de waarde `ja`; een andere waarde geeft de foutmelding (contact en aanmelden).
- `robots.txt` noemt bij indexeren de absolute sitemap-URL (`${SITE_URL}/sitemap.xml`).
- Canonical op de aanmeldpagina (`/aanmelden/?id=…`) en de 404-pagina; beide blijven noindex.
- CSS: `.container.section` houdt de zijmarge (16 px op mobiel); selectievakjes en keuzerondjes in `.form` niet meer
  op volle breedte.
- `SITE_URL` in `.env.example` en `docker-compose.yml`.

## 0.2.1 — 2026-11-20 — SEO-klaar voor de go-live (canonical, Open Graph, JSON-LD en sitemap)

- Elke pagina vertelt zoekmachines en social media nu het juiste adres, de titel, beschrijving en afbeelding.
- Nieuwe sitemap op `/sitemap.xml` met alle reizen (ook vertrokken), categorieën, reisleiders, blog en pagina's.

- Nieuw `app/src/site/seo.js`: canonical-URL, Open Graph- en Twitter-tags, JSON-LD (`TravelAgency` op de homepage,
  `Trip` met `offers` op reispagina's, `BlogPosting` op blogberichten, `BreadcrumbList` op reis-, categorie- en
  blogpagina's) en de opbouw van de sitemap. JSON-LD gaat via `JSON.stringify` met `<`, `>` en `&` als unicode-escape.
- Basisadres uit de omgevingsvariabele `SITE_URL` (standaard `https://www.avantareizen.nl`); de canonical gebruikt
  het echte pad van de pagina, niet het menupad.
- Route `/sitemap.xml` (10 minuten in het geheugen, `lastmod` voor blogberichten); query `sitemapEntries` in
  `content.js`. `robots.txt` verwijst er alleen naar bij `SITE_INDEXABLE=true`, met een absolute URL op `SITE_URL`.
- Tests in `app/test/seo.test.js` (eigen databaseschema, zodat ze naast `server.test.js` draaien).

## 0.2.0 — 2026-11-20 — Nieuwe website: reizen, reisleiders, blog, FAQ en aanmelden

- De website van Avanta Reizen is nagebouwd: reisaanbod met zoeker, reispagina's, reisleiders, weblog, veelgestelde vragen en alle informatiepagina's.
- Aanmelden voor een reis gaat via een eigen formulier; bijzondere gegevens worden versleuteld bewaard.

- App-skelet: Node 22 + Express, server-gerenderde HTML, PostgreSQL 17 met migraties, Dockerfile en docker-compose.
- Huisstijl (Playfair Display, Open Sans, lokaal), menu, paginakop, kaarten; responsive op 1440 en 375 px.
- Routes gelijk aan de huidige site, met 301 voor oude adressen; noindex tot go-live; CSP en beveiligingskoppen.
- Importscript `tools/import-wordpress.js`: reizen, reisleiders, categorieën, blog, pagina's, FAQ en afbeeldingen uit de huidige site; HTML opgeschoond met een allowlist.
- Aanmeldformulier `/aanmelden/` → tabel `bookings` met versleutelde gevoelige velden (AES-256-GCM), limiet, herkomstcontrole, honeypot en ondertekend tijdstempel.
- CI: app-tests tegen PostgreSQL, npm audit en een smoketest van het image.

## 0.1.0

Startpunt van de repository: werkwijze, reviews en releaseautomatisering.
