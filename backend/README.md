# Backend (Laravel)

JSON-API van Avanta Reizen: alles onder `/api`, plus `/up`. Geen Blade en geen webroutes (`docs/adr/0001`).
Elk domein heeft een eigen map `app/Domains/<Onderwerp>/` met zijn routes in `<onderwerp>-routes.php`;
`routes/api.php` laadt die automatisch (`app/Support/DomainRoutes.php`).

```sh
cd backend
composer install
cp .env.example .env && php artisan key:generate
php artisan serve                                     # http://127.0.0.1:8000/api/status
DB_USERNAME=… DB_PASSWORD=… php artisan test          # PostgreSQL-database app_test, nooit SQLite
```

## Inloggen (Fortify + Sanctum, `docs/adr/0007`)
- `POST /api/auth/login` (`email`, `password`, `remember`) en `POST /api/auth/logout`: Fortify headless, alleen
  JSON. Eerst `GET /sanctum/csrf-cookie`; de SPA stuurt `XSRF-TOKEN` terug als `X-XSRF-TOKEN`. Vijf pogingen per
  minuut per e-mailadres en IP.
- `GET /api/user`: de ingelogde gebruiker (`id`, `name`, `email`, `may_stay_logged_in`), anders 401.
- "Ingelogd blijven" werkt alleen voor gebruikers zonder `gegevens.*`-rechten (`User::mayStayLoggedIn`), cookie
  `AUTH_REMEMBER_DAYS` dagen.
- Is er in deze browser al iemand ingelogd, dan antwoorden inloggen en de tweestapscode met 409; de SPA toont dan wie
  er is ingelogd. Een herstellink aanvragen, een wachtwoord herstellen en een uitnodiging accepteren werken dan wel.
- Geen registratie: een gebruiker aanmaken met `php artisan user:create naam@example.com --name="Naam"` (wachtwoord
  minimaal 12 tekens en niet bekend uit datalekken; `--password-stdin` voor scripts).
- Inloggen, mislukte pogingen, blokkades en uitloggen staan in het auditlog (`audit_log`, append-only via een
  databasetrigger, IP ingekort, nooit het getypte e-mailadres).
- Tweestapsverificatie (TOTP, Fortify): aanzetten met `POST /api/auth/user/two-factor-authentication` na
  `POST /api/auth/user/confirm-password`, bevestigen met `POST /api/auth/user/confirmed-two-factor-authentication`,
  herstelcodes via `/api/auth/user/two-factor-recovery-codes`. Na een geslaagde login met 2FA antwoordt
  `/api/auth/login` met `two_factor: true`; daarna `POST /api/auth/two-factor-challenge` (`code` of
  `recovery_code`; per gebruiker 5 per minuut, 20 per uur, 50 per dag). Geheim en herstelcodes staan versleuteld met `APP_KEY` in `users`.
  Een login die op de code wacht vervalt na tien minuten. Staat 2FA al bevestigd aan, dan geven het geheim en de QR-code 409.
- Verplicht maken via de instelling `two_factor_required_for` (`niemand`, `gegevens`, `iedereen`):
  `RequireTwoFactor` laat dan alleen `/api/user`, `/api/auth/*` en `/api/account*` door (403 `two_factor_required`).
  Een beheerder zet het voor een ander uit met `POST /api/gebruikers/{id}/tweestapsverificatie-uitzetten`.
- `PUT /api/gebruikers/{id}/e-mailadres` (`email`, recht `gebruikers`) wijzigt het inlogadres van een gebruiker: de
  sessies (bij je eigen adres niet de huidige) en de links vervallen. Het oude adres krijgt een melding; bij een open
  uitnodiging gaat in plaats daarvan een nieuwe uitnodiging naar het nieuwe adres (niet als de gebruiker geblokkeerd is).

## Auditlog (`app/Domains/Audit`)
- `GET /api/auditlog` (50 per pagina, nieuwste eerst) met de filters `gebruiker` (id of `systeem`), `actie`, `soort`,
  `record`, `van` en `tot` (kalenderdagen in Europe/Amsterdam, beide inclusief), `zoek` en `pagina`;
  `GET /api/auditlog/keuzes` geeft de keuzes voor de filters. Alleen met het recht `gebruikers`.
- `GET /api/auditlog.xlsx` met dezelfde filters: Excel via OpenSpout, maximaal 50.000 regels (anders 422 met een
  melding), 10 exports per 10 minuten per gebruiker; de export komt eerst zelf in het auditlog (`audit.exported`).
- Een nieuwe actie krijgt een Nederlandse omschrijving in de provider van haar domein:
  `$this->callAfterResolving(AuditLabels::class, fn (AuditLabels $labels) => $labels->actions([...]))`.

## Instellingen (`app/Domains/Settings`)
- Beheer > Instellingen via `GET /api/instellingen` (groepen en secties), `GET /api/instellingen/{groep}/{sectie}`
  (velden met huidige waarden) en `PATCH /api/instellingen/{groep}/{sectie}` met `{"values": {"<sleutel>": …}}`.
  Alleen met het recht `systeem`; 60 verzoeken per minuut per gebruiker.
- Een instelling is een `SettingField` (type, label, hulptekst, standaardwaarde, grenzen) in een `SettingSection` van
  een `SettingGroup`. Een domein registreert zijn eigen groep in de `boot()` van zijn service provider met
  `app(SettingsRegistry::class)->add(...)`; een sleutel (snake_case) mag maar één keer voorkomen. Geen eigen tabel of
  losse env-variabele voor een instelling.
- Andere domeinen lezen een waarde met `app(SettingsService::class)->get('<sleutel>')`: opgeslagen waarde, anders de
  standaardwaarde. Alleen afwijkende waarden staan in de tabel `settings`.
- Opslaan gebeurt per sectie in één transactie met één auditregel (`settings.updated`, alleen de gewijzigde sleutels).
  Geheimen (`SettingType::Secret`) staan versleuteld met `APP_KEY` in de database, gaan nooit naar de SPA (alleen
  `is_set`) en blijven ongewijzigd bij een leeg veld; wissen kan alleen expliciet met `{"clear": ["<sleutel>"]}`.
- Webadressen in instellingen moeten met `https://` beginnen.

## E-mail en wachtrij (`app/Domains/Mail`, `app/Domains/Queue`)
- Instellingen > E-mail (groep `e-mail`, dezelfde velden als de huidige app): mailserver (SMTP met inlog of Exchange
  Online-connector op het WAN-IP, poort, SSL/TLS of STARTTLS, afzender, antwoordadres), meldingen aan kantoor,
  bevestiging aan de reiziger, tempo van de infobrief en mail-opmaak (kleur titelbalk, voettekst).
- Standaardmailer `avanta` (`SettingsTransport`): leest de mailserver bij elk bericht uit de instellingen, zet afzender
  en antwoordadres, voegt het logo in (`cid:avanta-logo.png`) en verbindt altijd versleuteld (TLS 1.2+, geldig
  certificaat; STARTTLS moet lukken). Alleen naar een mailserver op een openbaar adres (`MailHostGuard`;
  `MAIL_ALLOW_PRIVATE_HOSTS=true` alleen voor een lokale mailvanger); de naam wordt één keer opgezocht en de
  verbinding gaat naar dat gecontroleerde adres, het certificaat wordt tegen de servernaam gecontroleerd. Zonder server of afzender gaat er niets weg
  (waarschuwing in het log, zonder adressen). Lokaal zonder mailserver: `MAIL_MAILER=log`.
- Alle mail gaat via de wachtrij (`QUEUE_CONNECTION=database`, migratie 0013; elke notificatie `ShouldQueue`, bewaakt
  door `tests/Unit/QueuedMailTest.php`). Enige uitzondering: de testmail `POST /api/e-mail/testmail` (alleen naar het
  eigen adres, zodat de mailserver niet naar derden kan mailen) gaat meteen weg, zodat het scherm kan zeggen of de server werkt; een fout geeft een
  Nederlands advies op basis van de SMTP-code, nooit de tekst van de server. Recht `systeem`, 5 per minuut en 30 per
  dag per gebruiker, met audit (`mail.test_sent`, `mail.test_failed`).
- Opmaak van alle mails: `resources/views/mail/{html,text}/message.blade.php` (logo, titelbalk in de ingestelde kleur
  met terugval op `#a95c4c` als witte tekst onleesbaar wordt, voettekst van hoogstens 6 regels).
- Beheer > Wachtrij: `GET /api/wachtrij` (aantal wachtende en mislukte taken, de laatste 200 mislukte met naam,
  tijdstip en eerste regel van de fout zonder e-mailadressen; nooit de payload), `POST /api/wachtrij/mislukt/{id}/opnieuw`
  en `DELETE /api/wachtrij/mislukt/{id}`, met audit (`queue.retried`, `queue.forgotten`). Recht `systeem`.

## Bewaartermijnen (`app/Domains/Retention`)
- Een bewaarregel (`RetentionRule`: `key`, `label`, `count`, `purge`) telt en ruimt op wat over zijn termijn is; een
  domein registreert de zijne met `callAfterResolving(RetentionRules::class, …)`. Nu: verlopen sessies, verlopen
  links (elk soort na de eigen geldigheid: een herstellink na een uur, een uitnodiging na 72 uur), auditlog na 24
  maanden, mislukte taken na 30 dagen (`Domains/Queue/FailedJobsRule`), contactberichten, bijzondere gegevens van
  deelnemers, inactieve deelnemers (anonimiseren), geannuleerde aanmeldingen zonder betaling, geanonimiseerde
  aanmeldingen na de fiscale termijn en ongebruikte reizigersaccounts.
- Een regel die persoonsgegevens wist gebruikt `RecordPurger`: elk record in een eigen transactie, met de termijn opnieuw
  gecontroleerd onder het slot, hoogstens 5000 per ronde. Met de hand opschonen stopt na 25 seconden (`RoundBudget`), de nacht doet de rest. Lukt een record niet, dan gaat de rest door en is de ronde
  mislukt (`RetentionPartlyFailed`); het log noemt regel en id.
- `retention:run` draait elke nacht om 03:15 (Europe/Amsterdam) met `--if-enabled`: staat `retention_enabled`
  (Instellingen > Bewaartermijnen) uit, dan lopen alleen de regels met `alwaysRuns()` (vaste technische termijnen:
  sessies, links, auditlog, mislukte taken); regels met een termijn uit de instellingen wachten. Eén ronde tegelijk (cache-lock), een mislukte regel stopt de andere niet. Elke ronde staat
  met alleen aantallen in `retention_runs` (migratie 0016, de laatste 100).
- `GET /api/bewaartermijnen` (voorbeeld per regel, laatste 30 rondes) en `POST /api/bewaartermijnen/opschonen`
  (409 als er al een ronde loopt; audit `retention.run` met totaal), recht `systeem`, 10 rondes per uur per gebruiker.
- De AVG-termijnen (bijzondere gegevens, personen, geannuleerde aanmeldingen, boekhouding, contactberichten) staan al
  als instelling klaar voor de regels van die domeinen.

## Logboek en bewaking (`app/Domains/Monitoring`, `app/Support/Net`)
- Waarschuwingen en fouten gaan naast het bestandslog naar de tabel `app_logs` (kanaal `app_log` in de `stack`,
  `LOG_STACK=single,app_log`). `DatabaseLogHandler` maskeert e-mailadressen, telefoonnummers, datums, lange getallen en tokens in de melding
  (een databasefout alleen als SQLSTATE-code, want de melding bevat de gebonden waarden), bewaart van een
  uitzondering alleen de soort en de plaats en schrijft binnen een savepoint, zodat een mislukte transactie de regel
  niet meeneemt. Beheer > Logboek (`GET /api/logboek`, filter op niveau, zoeken, 50 per pagina).
- `monitor:run` draait elke 5 minuten; de planner zet elke minuut een hartslag. Acht controles (`MonitorCheck`,
  registreren via `MonitorChecks`): wachtrij, planner, mail, schijfruimte, fouten per uur, opschonen, back-up en
  hersteltest (leest `BACKUP_STATUS_DIR`; interval `RESTORE_TEST_EVERY_DAYS`) en de sleutel van de kluis. Een probleem
  opent een incident (`monitor_incidents`, hoogstens één open per controle), stuurt één mail per ronde naar
  `monitor_email` (anders `notify_email`) en een POST naar de webhook; opgelost geeft ook een melding; een open
  probleem wordt herinnerd na `monitor_repeat_hours`. De heartbeat-URL krijgt alleen een GET als er geen fout open
  staat. Meldingen gaan direct weg, buiten de wachtrij om; komt een kanaal niet aan, dan wachten de regels (hoogstens 20)
  en volgt het eerste uur elke ronde en daarna elk uur een nieuwe poging. Instellingen > Systeem; zonder `monitor_enabled` draait de ronde wel maar meldt niets.
- Webhook en heartbeat gaan via `Support/Net/PublicHttp`: alleen https zonder gebruikersnaam in de URL, het adres moet
  publiek zijn en wordt vastgezet voor de aanvraag (geen DNS-rebinding), geen redirects, 5 seconden. Lokaal kan
  `PUBLIC_HTTP_ALLOW_PRIVATE=true`.
- Beheer > Systeem (`GET /api/systeem`, `POST /api/systeem/bewaking`, audit `monitor.checked`, en
  `POST /api/systeem/testmelding`, audit `monitor.test_alert`, 5 per minuut): laatste ronde,
  incidenten, versies. Logregels worden na `log_retention_days` (standaard 30) en gesloten incidenten na 12 maanden
  opgeruimd door de bewaarregel `app_logs`. Migratie 0017.

## Fotobibliotheek (`app/Domains/Media`)
- `GET /api/media?zoek=&pagina=`, `POST /api/media` (multipart `file`, optioneel `title`, `alt_text`; antwoord 202 met
  status `processing`), `GET`, `PATCH` (`title`, `alt_text`, `caption`, `photographer`, `country_ids`: de landen op de
  foto, alleen soort `bestemming`, vervangt de huidige lijst) en `DELETE /api/media/{id}`.
  Alleen met het recht `media`; uploads 20 per minuut en 200 per uur per gebruiker.
- Foto's staan alleen op schijf: disk `media` (`MEDIA_ROOT`, publiek onder `MEDIA_URL`), pad
  `<eerste 2 tekens van de id>/<id>-<breedte>.webp`. Een upload wacht op de privé-disk `media-incoming` tot
  `ProcessUploadJob` hem verwerkt; daarna is het origineel weg.
- `ImageProcessor` (GD): alleen JPEG, PNG en WebP op inhoud, maximaal 40 megapixel, kortste zijde minstens 200 px,
  rechtzetten volgens EXIF, WebP 400/800/1600/2400 (nooit vergroot). Opnieuw coderen verwijdert EXIF en GPS. Het
  image heeft daarvoor de PHP-extensies `gd` (jpeg, png, webp) en `exif` nodig.

## Reistypes en landen (`app/Domains/Trips`)
- Tabel `trip_categories` (migratie 0008): soort `type`, `bestemming` of `overig`, naam, slug, icoon uit
  `CategoryIcon::CHOICES`, inleiding, foto uit de fotobibliotheek (`image_media_id`, leeg als de foto verdwijnt),
  volgorde en "tonen op de homepage". Alle 250 landen van de wereld staan er bij de migratie al in met hun ISO-code
  (`database/reference/countries-0008.php`). Koppeltabel `media_countries`: welke landen op een foto staan.
- `GET /api/reistypes-en-landen?soort=&zoek=`, `POST`, `GET`/`PATCH`/`DELETE /api/reistypes-en-landen/{id}`,
  `PUT .../{id}/foto` (`media_id` of `null`) en `POST .../{id}/samenvoegen` (`target_id`, zelfde soort; de foto's gaan
  mee). Alleen met het recht `reizen`, 120 verzoeken per minuut.
- Een lege slug wordt uit de naam gemaakt. Een land met foto's houdt zijn soort, en een categorie met foto's
  verwijder je niet (eerst samenvoegen). Reizen en de 301 bij een andere slug volgen met de pakketten reizen en
  doorverwijzingen; de tekst (`body_html`) volgt zodra de HTML-schoonmaker er is (CMS).
