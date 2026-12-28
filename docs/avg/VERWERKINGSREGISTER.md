# Verwerkingsregister (art. 30 AVG)

Opzet, stand 23-11-2026. Avanta Reizen stelt het register vast en houdt het bij.

## Verwerkingsverantwoordelijke

| | |
|---|---|
| Naam | Avanta Reizen |
| Adres en KvK-nummer | **Open**: invullen (staat ook in Beheer > Organisatie > Contact) |
| Contact voor privacyvragen | info@avantareizen.nl, 0118 638427 |
| Functionaris gegevensbescherming | **Open**: niet verplicht voor een organisatie van deze omvang, tenzij de DPIA anders uitwijst; vastleggen wie privacyvragen behandelt |

## Verwerkingen

### 1. Aanmeldingen voor een reis

| Onderdeel | Inhoud |
|---|---|
| Doel | Aanmelding verwerken, de reis organiseren (vervoer, verblijf, verzekering, reisdocumenten), contact vóór en tijdens de reis, betalingen |
| Grondslag | Uitvoering van de overeenkomst (art. 6.1b); voor de boekhouding een wettelijke plicht (art. 6.1c, fiscale bewaarplicht) |
| Betrokkenen | Deelnemers; bij een deelnemer onder de 16 ook een ouder of voogd |
| Herkomst | Het aanmeldformulier op de site, of kantoor voert de aanmelding in het CRM in na een telefoontje, mail of papieren formulier (CRM > Aanmeldingen > Aanmelding invoeren). Dezelfde velden en controles; kantoor vinkt een toestemming alleen aan als de deelnemer of ouder die zelf gaf, en legt vast hoe de aanmelding binnenkwam. Een toestemming voor gezondheid of kerkgenootschap die pas later wordt gegeven, legt kantoor vast bij de deelnemer: door wie, wanneer en hoe (telefoon, e-mail, schriftelijk, gesprek), met een auditregel |
| Gegevens | Naam (volgens paspoort), roepnaam, geslacht, adres, e-mail, telefoon, beroep, geboortedatum, nationaliteit, soort en nummer en geldigheid van paspoort of ID-kaart, noodnummer, reisvoorkeuren (samen reizen, eerder mee, creditcard, chauffeur), betaalkeuze en betalingen |
| Bijzondere gegevens (art. 9) | Kerkgenootschap (religie) en bijzonderheden over gezondheid: vrijwillig, alleen met een eigen, uitdrukkelijke toestemming per soort (art. 9.2a), vastgelegd met de versie van de tekst |
| Minderjarigen | Onder de 16 (op de dag van aanmelden) geeft een ouder of voogd de toestemming (art. 8 AVG, art. 5 UAVG); naam, relatie, e-mail en telefoon van de ouder worden versleuteld vastgelegd en de ouder krijgt een eigen bevestiging. Vanaf 16 worden geen oudergegevens bewaard: ze worden gewist zodra de deelnemer op of na zijn zestiende opnieuw boekt, en de ouder staat alleen op de deelnemerslijst en in de infobrief van een deelnemer die op de vertrekdatum jonger is dan 16 |
| Ontvangers | Kantoor van Avanta; de reisleider van dat vertrek (alleen wat nodig is, zie §4 van `docs/OPZET-CRM.md`); verwerkers uit `VERWERKERS.md` (hosting, mail, back-up, betalingen) |
| Doorgifte buiten de EER | Alleen via verwerkers met passende waarborgen, zie `VERWERKERS.md`. **Open**: voor reizen buiten Europa gaan gegevens (naam, paspoort) naar vervoerders en accommodaties in het land van bestemming; Avanta beschrijft dat per soort reis (art. 49.1b: nodig voor de overeenkomst) |
| Bewaartermijn (standaard, instelbaar) | Bijzondere en paspoortgegevens, noodnummer en oudergegevens: 1 maand na de laatste reis gewist (geboortedatum blijft voor het herkennen van een terugkerende deelnemer). Persoon: 24 maanden na de laatste reis of activiteit geanonimiseerd. Aanmeldingen (geanonimiseerd: reis, bedragen, status): 7 jaar. De 7 jaar telt vanaf het einde van het kalenderjaar van de laatste reisdag, annulering of betaling. Geannuleerd zonder betaling: 6 maanden na annulering verwijderd. In de nieuwe stack doet de nachtelijke ronde dit per record met de termijn opnieuw gecontroleerd onder een slot, zodat een aanmelding die net binnenkomt nooit gegevens verliest; het overzicht bewaart alleen aantallen. Bij wissen op verzoek worden lopende aanmeldingen geannuleerd en de toelichtingen bij betalingen leeggemaakt |
| Infobrief | Vóór vertrek stuurt kantoor vanuit het CRM (Boekingen > Infobrieven, recht `infobrief`) de infobrief naar de deelnemers van dat vertrek en, bij deelnemers onder de 16, naar de ouder of voogd: contact vóór de reis, dus dezelfde grondslag (art. 6.1b). Alleen het e-mailadres wordt gebruikt, pas op het moment van versturen opgezocht en niet apart opgeslagen. Het verzendoverzicht bewaart per aanmelding de rol, de status en het tijdstip (geen adressen, geen inhoud in het auditlog) en toont na het anonimiseren van de aanmelding geen naam meer. De inhoud van de brief zelf is geen persoonsgegeven en bevat nooit bijzondere gegevens. Nieuwe stack (`backend/`, 2.B8): de tabellen `infobrieven` (onderwerp, tekst, status, per vertrek) en `infobrief_recipients` (aanmelding, rol deelnemer of ouder/voogd, status, tijdstip, korte melding zonder adres) bewaren nooit een e-mailadres; het adres wordt per mail opgezocht en staat niet in audit of logs. Een infobrief verdwijnt met zijn reis; de ontvangerregel verliest de koppeling met de aanmelding (`nullOnDelete`) wanneer die wordt gewist. De mail zelf loopt tijdelijk via de wachtrij (tabel `jobs`, zie wachtrij hierboven) |
| Beveiliging | Bijzondere en identiteitsgegevens per categorie versleuteld (AES-256-GCM, sleutel buiten de database); rechten per categorie; inzien via *Toon* met auditregel; tweestapsverificatie (verplicht voor rollen met bijzondere gegevens bij de livegang); meldingen aan kantoor zonder bijzondere gegevens |

### 2. Reizigersaccount

| Onderdeel | Inhoud |
|---|---|
| Doel | Reiziger ziet eigen aanmeldingen en gegevens, boekt opnieuw met vooraf ingevulde gegevens |
| Grondslag | Uitvoering van de overeenkomst (art. 6.1b), op verzoek van de reiziger |
| Gegevens | E-mailadres, wachtwoord (alleen als scrypt-hash), sessies en eenmalige links; toont alleen gewone gegevens, nooit bijzondere |
| Bewaartermijn | Onbevestigde accounts en verlopen links: dagelijks opgeruimd. Ongebruikt account: 24 maanden, tenzij de deelnemer met dat adres nog binnen de termijn valt. Wissen van een persoon in het CRM verwijdert ook het account met hetzelfde adres, behalve als een andere deelnemer dat adres deelt. Nieuwe stack (`backend/`, 2.B10): tabellen `customer_accounts` (e-mail in kleine letters, wachtwoord-hash, tijdstip van bevestigen, laatste login), `customer_sessions` (alleen de hash van het token, rustig verlopen na 8 uur, hard na 7 dagen) en `customer_tokens` (gehashte links en codes, 10 tot 60 minuten geldig); `traveller:purge` ruimt dagelijks verlopen sessies en tokens en onbevestigde accounts op. Mijn reizen toont alleen kenmerk, reis, status en betaling; de export van het account vraagt een code per e-mail en komt in het auditlog |

### 3. Contactformulier

| Onderdeel | Inhoud |
|---|---|
| Doel | Vragen beantwoorden |
| Grondslag | Gerechtvaardigd belang (art. 6.1f): een vraag beantwoorden die de bezoeker zelf stelt |
| Gegevens | Naam, e-mail, telefoon (vrijwillig), onderwerp, bericht, eventueel de reis waar de vraag over gaat; bij het afhandelen in het CRM wie het afhandelde, wanneer en een korte notitie van kantoor |
| Toegang | CRM > Berichten, recht `berichten` (beheerder, kantoor); afhandelen en verwijderen staan in het auditlog zonder de inhoud |
| Bewaartermijn | 12 maanden (ook de notitie: het bericht wordt in zijn geheel gewist) |

### 4. Betalingen

| Onderdeel | Inhoud |
|---|---|
| Doel | Verwachte bedragen, ontvangen betalingen en herinneringen bijhouden; online betalen (optioneel, via Mollie) |
| Grondslag | Uitvoering van de overeenkomst (art. 6.1b); bewaren voor de boekhouding (art. 6.1c) |
| Gegevens | Bedragen, data, betaalmethode, kenmerk van de online betaling; geen rekening- of kaartnummers in de app (die staan bij Mollie of de bank) |
| Bewaartermijn | Met de aanmelding, 7 jaar |

### 5. Websitebezoek

| Onderdeel | Inhoud |
|---|---|
| Doel | Website tonen en beveiligen; met toestemming bezoekstatistieken; video's tonen |
| Grondslag | Gerechtvaardigd belang (art. 6.1f) voor beveiliging (limieten, onzichtbare captcha); toestemming (art. 6.1a, Telecommunicatiewet art. 11.7a) voor Google Analytics, Microsoft Clarity en YouTube-video's in pagina's en blogberichten; de video op de homepage laadt zonder toestemming (keuze Avanta 28-12-2026, gerechtvaardigd belang; laten toetsen door een AVG-jurist of FG) |
| Gegevens | IP-adres (volledig alleen kort in het geheugen voor limieten; ingekort tot het netwerk, /24 of /48, in het logboek van de webserver met tijd en bezochte pagina; bij een storing kan het foutlogboek van de webserver het volledige adres bevatten), technische gegevens; met toestemming een Analytics-cookie en bij Microsoft Clarity klik- en scrolgedrag en sessie-opnames (formulieren gemaskeerd, niet op Mijn Avanta, aanmelden en betalen); bij de video op de homepage (meteen) en bij andere video's (na een klik) de gegevens die YouTube verzamelt, zoals het IP-adres |
| Bewaartermijn | Limieten: minuten, alleen in het geheugen. Logboek van de webserver: geen vaste termijn maar een maximum van 50 MB, daarna vallen de oudste regels weg. Logboek van de app (zonder persoonsgegevens): 30 dagen. 404-lijst (alleen adressen): 90 dagen |
| Standaard | Google Analytics, Microsoft Clarity en de captcha staan uit tot Avanta ze aanzet in Beheer; zonder toestemming laadt de site niets van Google of Microsoft, behalve de YouTube-video op de homepage |

### 6. Gebruikers van het CRM

| Onderdeel | Inhoud |
|---|---|
| Doel | Toegang tot het CRM en verantwoording (wie zag of wijzigde wat) |
| Grondslag | Gerechtvaardigd belang (art. 6.1f) en beveiligingsplicht (art. 32) |
| Betrokkenen | Medewerkers, reisleiders en andere gebruikers van het CRM |
| Gegevens | Naam, e-mail, rol, wachtwoord-hash, tweestapsgeheim (versleuteld), sessies, auditlog met ingekort IP-adres |
| Bewaartermijn | Auditlog 24 maanden, IP-adres daarin 90 dagen |
| Nieuwe stack (in opbouw) | `backend/` bewaart dezelfde gebruikersgegevens (naam, e-mail in kleine letters, wachtwoord-hash, sessies). Het auditlog daar is append-only (de database weigert wijzigen en verwijderen) en bewaart het IP-adres direct ingekort (IPv4 /24, IPv6 /48). Bij een mislukte inlogpoging wordt het getypte e-mailadres niet bewaard, alleen het id van de gebruiker als het adres bestaat. Na 24 maanden ruimt de dagelijkse taak `audit:purge` de regels op; de database staat verwijderen alleen toe voor regels die ouder zijn. Het auditlog verwijst naar de gebruiker met een id zonder koppeling in de database, zodat een gebruiker gewist kan worden (art. 17) terwijl de auditregels blijven; dat id leidt daarna niet meer naar een persoon. Sinds 1.2 ook: rol, tijdstip van de laatste login (getoond in Gebruikers), of de gebruiker geblokkeerd is, en een tijdelijke uitnodigingstoken (gehasht, 72 uur geldig, tabel `invite_tokens`; een herstellink staat in `password_reset_tokens` en geldt een uur). Wijzigt een beheerder het e-mailadres van een gebruiker, dan krijgt het oude adres een melding zonder het nieuwe adres en staat in het auditlog alleen dat het adres is gewijzigd. Sinds 1.4 is het auditlog in te zien en naar Excel te exporteren met recht `gebruikers` (beheerder); de export bevat namen van gebruikers, record-id's en ingekorte IP-reeksen, geen inhoud van persoonsgegevens, en komt zelf in het auditlog. Sinds 3.6 ook het tweestapsgeheim en de herstelcodes (versleuteld met de app-sleutel, gewist bij uitzetten) en het tijdstip waarop tweestapsverificatie is aangezet. Een fout in het CRM die geen scherm opvangt, komt als waarschuwing in het applicatielog met het id van de gebruiker, de routenaam en de foutmelding; e-mailadressen, telefoonnummers, datums en lange getallen worden daarin gemaskeerd, formulierwaarden gaan nooit mee. Het log volgt de bewaartermijn van de server-logs. Sinds 3.1 gaat alle mail via een wachtrij in de database (tabel `jobs`, met adres en inhoud alleen tot de mail weg is); een mail die blijft mislukken staat met adres en inhoud in `failed_jobs` en wordt na 30 dagen automatisch gewist (eerder via Beheer > Wachtrij). Het scherm Wachtrij toont geen inhoud en geen e-mailadressen. Sinds 3.2 ruimt een nachtelijke ronde (Instellingen > Bewaartermijnen) verlopen sessies (met IP-adres en browser), verlopen wachtwoord- en uitnodigingslinks, het auditlog na 24 maanden en mislukte taken na 30 dagen op; per ronde worden alleen aantallen bewaard. Sinds 3.3 komen waarschuwingen en fouten van de app in een logboek in de database (Beheer > Logboek, recht `systeem`); e-mailadressen, telefoonnummers, datums, lange getallen en tokens worden er vóór het opslaan uit gehaald, een databasefout komt er alleen als code in (zonder de waarden) en van een fout worden alleen de soort en de plaats in de code bewaard, standaard 30 dagen (instelbaar). Bij een melding kan het interne nummer van het betrokken record staan (bijvoorbeeld van een aanmelding of deelnemer), nooit een naam of andere vrije tekst. Meldingen van de bewaking (mail, webhook) bevatten geen persoonsgegevens. Bij de overstap van de testomgeving (ADR 0011) worden gebruikers (naam, e-mail, rol, laatste login), wachtwoord-hashes en tweestapsgeheimen eenmalig van het oude naar het nieuwe CRM overgezet, met een pipe tussen de twee containers op dezelfde server: geen bestand, geen log, geen andere verwerker, dezelfde doeleinden. Een wachtwoord-hash van het oude CRM (scrypt) wordt bij het eerste inloggen vervangen door een bcrypt-hash; de herstelcodes van tweestapsverificatie gaan niet mee (het oude CRM bewaarde er alleen een hash van) |
| Nieuwe stack: deelnemers (in opbouw, 2.B1) | Tabel `persons` en `consents` in `backend/` met dezelfde velden, grondslagen en toestemmingen als het huidige CRM. Bijzondere en identiteitsgegevens, noodnummer en ouder of voogd staan per blok versleuteld met een eigen hoofdsleutel van de nieuwe stack (`docs/beveiliging/SLEUTELBELEID.md`; context per record en kolom); de geboortedatum is alleen versleuteld en als HMAC in `match_key` aanwezig. Inzien per blok vraagt het recht van dat blok, gaat via een POST en komt in het auditlog (alleen welk blok, nooit de inhoud). Een art. 9-blok kan kantoor alleen vullen zolang de toestemming geldt; intrekken wist het blok. Samenvoegen van een dubbel (recht `deelnemers.wijzigen`; per blok kiezen alleen met het recht van dat blok), inzage-export als Excel en wissen (anonimiseren, typ WISSEN) vragen het recht `avg` en komen in het auditlog (zonder waarden). De reisleider ziet nog geen deelnemers (pas met de eigen vertrekken). Nog geen echte gegevens: er gaat niets over uit het huidige CRM (`docs/adr/0010`) |
| Nieuwe stack: aanmeldingen (in opbouw, 2.B3) | Tabel `bookings` met de reis, de deelnemer (verwijzing, geen kopie van naam of adres), status, bron, reisgenoten, eerdere reis, chauffeursgegevens, betaalkeuze, prijs en historie (`booking_events`, met wie en wanneer, notities) en kosten (`booking_charges`). Bijzondere gegevens uit een handmatige aanmelding gaan in de versleutelde blokken van de deelnemer, alleen met eigen toestemming (`consents.booking_id`). Kantoor ziet alle aanmeldingen; een reisleider alleen die van de eigen vertrekken en wijzigt niets. Statuswijziging, notitie en handmatig invoeren komen in het auditlog (zonder persoonsgegevens). Wissen van een deelnemer anonimiseert de aanmeldingen (vrije tekst leeg) en wordt geweigerd zolang een reis nog loopt; de inzage-export bevat de aanmeldingen. Nog geen echte gegevens |

### 7. Back-ups

| Onderdeel | Inhoud |
|---|---|
| Doel | Herstel na een storing of fout (art. 32.1c) |
| Grondslag | Wettelijke plicht tot beveiliging (art. 6.1c met art. 32) |
| Gegevens | De hele database, versleuteld (AES-256-GCM) vóór opslag; de sleutel staat niet bij de back-up |
| Bewaartermijn | Op de server en op Google Drive (als gekoppeld): de nieuwste 30. Gewiste gegevens verdwijnen zo binnen die termijn ook uit de back-ups |
| Nieuwe stack (in opbouw) | De database van de nieuwe stack en zijn fotovarianten: dagelijks, versleuteld met GnuPG (AES-256) vóór opslag op dezelfde server, sleutel niet bij de back-up; bewaard 14 dagen (`ops/README.md`, *Media en back-up*). Wekelijkse hersteltest: de nieuwste back-up gaat in de wegwerpdatabase `avanta_api_restoretest` op dezelfde databaseserver (zelfde rol, geen toegang voor andere rollen) en wordt direct na het tellen leeggemaakt (en vóór elke run nog eens, voor resten van een afgebroken run); mislukt het leegmaken, dan meldt de test dat als fout. De uitslag bevat alleen tabelnamen en aantallen. Nog geen kopie buiten de server |
| Hersteltest | Elke week zet de server de nieuwste back-up terug in een wegwerpdatabase op dezelfde server, zonder netwerk naar buiten, om te controleren dat herstel werkt. Die tijdelijke, onversleutelde kopie staat in een eigen Docker-volume en wordt direct na de test verwijderd; blijft er na een stroomuitval of afgebroken run iets achter, dan ruimt de volgende run het eerst op. Er gaan geen gegevens uit de kopie naar het logboek of de melding, alleen foutregels zonder inhoud |

## Rechten van betrokkenen

| Recht | Hoe in de software |
|---|---|
| Inzage (art. 15) | CRM > deelnemer > *Gegevens exporteren* (Excel, recht `avg`); reiziger met account: eigen export na een code per e-mail |
| Rectificatie (art. 16) | CRM > deelnemer > wijzigen (recht `deelnemers.wijzigen`) |
| Wissen (art. 17) | CRM > deelnemer > *Persoon wissen* (anonimiseren; aanmeldingen blijven geanonimiseerd voor de boekhouding) |
| Intrekken toestemming (art. 7.3) | CRM > deelnemer > toestemming *Intrekken en gegevens wissen* (art. 9) |
| Bezwaar, beperking, overdraagbaarheid | Via kantoor; de Excel-export dient ook voor overdraagbaarheid |

**Open**: termijn en werkwijze voor verzoeken vastleggen (binnen een maand, art. 12.3), en wie ze afhandelt.
