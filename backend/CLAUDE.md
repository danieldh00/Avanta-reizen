# backend/ — werkgeheugen (Laravel-API)

Pure JSON-API van de nieuwe stack (`docs/adr/0001`). Bij tegenspraak geldt de root-`CLAUDE.md`; dit bestand vult hem
aan voor `backend/`. Code, identifiers en codecommentaar in het **Engels**; docs, meldingen aan gebruikers
(`lang/nl/`) en PR-teksten in het **Nederlands**.

## Kaart
| Pad | Inhoud |
|---|---|
| `app/Domains/<Onderwerp>/` | alles van één domein: model, controller, service provider, commando's, `<onderwerp>-routes.php` |
| `app/Domains/Identity/` | gebruikers, inloggen (Fortify headless, Sanctum SPA), "ingelogd blijven" per rol, `user:create`, `user:admin-access` (servertaak `nieuw-crm-beheerder`: beheerder met tijdelijk wachtwoord), `LegacyScrypt`/`LegacyScryptHasher` (scrypt-hash van het oude CRM controleren en bij het inloggen vervangen), `UserSessions` (alle sessies en het remember-token van een gebruiker beëindigen), `PendingLogin` (wachtende tweestapslogin vervalt), `LockoutResponse` (429 met auditregel), `ProtectTwoFactorSetup`, `RejectAuthenticated` (`guest` geeft 409 in JSON); rollen (`Role`) en rechten (`Permission`, één Gate per recht); tweestapsverificatie (Fortify TOTP, `SecuritySettings`, `TwoFactorRequirement`, middleware `RequireTwoFactor`); `RejectBlockedUser` (middleware op elke API-route: een geblokkeerde gebruiker komt er niet in, ook niet met een login die op de tweede stap wachtte) |
| `app/Domains/Import/` | import van de oude WordPress-site (`avanta:import-wordpress`, herhaalbaar): `ImportLedger` beslist per rij (tabel `import_records`): niet aangeraakt = volgt de oude site, in het CRM gewijzigd (auditregel) = blijft staan met melding, in het CRM verwijderd = komt niet terug |
| `app/Domains/NodeTransfer/` | eenmalige overzetting van gebruikers en instellingen uit het oude CRM (`avanta:import-node-accounts`, droogloop met `--dry-run`, leest het document van `app/src/crm/export-accounts.js` via een pipe; `docs/adr/0011`); oude wachtwoorden werken via `Identity/LegacyScrypt` en `LegacyScryptHasher` en worden bij het eerste inloggen bcrypt |
| `app/Domains/Settings/` | instellingen: velddefinities per groep in `SettingsRegistry` (registreren in de provider van het domein), waarden via `SettingsService::get`, API `/api/instellingen` (recht `systeem`); `confirmOn: true` op een ja/nee-veld vraagt bij aanzetten het eigen wachtwoord (`password`); interne instelling zonder scherm: `SettingsRegistry::addInternal` + `SettingsService::updateInternal` (eigen auditactie) |
| `app/Domains/Seo/` | instellingengroep Vindbaarheid (zoekmachines en basisadres, titels en omschrijving, robots/sitemap/llms.txt, statistieken GA4 en Clarity); doorverwijzingen en 404-lijst: `app/Domains/Redirects/` (`SitePath`: schrijfwijze van adressen; `recordMove` krijgt mee of de inhoud zichtbaar was en is) |
| `app/Domains/Captcha/` | captcha (reCAPTCHA v3) op openbare formulieren: sectie in Toegang en beveiliging (`CaptchaSettings`), `CaptchaVerifier::verify($token, '<formulier>', $ip)` als laatste controle in elk openbaar formulier-endpoint (422 met `message`, of 503 als `unavailable`), status en sleutelcontrole `/api/beheer/captcha` (recht `systeem`) |
| `app/Domains/GoLive/` | Beheer > Livegang-controle `/api/beheer/livegang` (recht `systeem`, alleen lezen): `GoLiveChecklist`, elk domein voegt eigen regels toe met `callAfterResolving(GoLiveChecklist::class, fn ($c) => $c->add('<groep>', <volgorde>, fn (): array => [GoLiveCheck::when(...)]))`; stand klaar/open/handmatig/later, nooit persoonsgegevens of geheimen |
| `app/Domains/HostTasks/` | Beheer > Servertaken `/api/beheer/servertaken` (recht `systeem`): lijst in `config/host-tasks.php` (gelijk aan `deploy/apps01/servertaken.sh`, test bewaakt het), stand van de host uit `host-tasks.json` in `HOST_STATUS_DIR` (alleen lezen), met de hand afvinken via de interne instelling `host_tasks_done` (audit `host_task.*`, limiet 60 per uur); regel in de livegang-controle |
| `config/filesystems.php` | disks `media` (fotobibliotheek, alleen schijf + back-up, URL `MEDIA_URL`) en `media-incoming` (uploads voor de verwerkingsjob, niet publiek) |
| `app/Domains/Account/` | eigen account: wachtwoord vergeten/herstellen `/api/auth/wachtwoord-vergeten` en `/api/auth/wachtwoord-herstellen` (broker `users`, 60 minuten, zelfde antwoord voor elk adres), Mijn account `/api/account` (naam, wachtwoord met het huidige, overal uitloggen); elk nieuw wachtwoord stuurt `PasswordChangedNotification`; links in mails hebben het token na de `#` (komt niet in serverlogs) |
| `app/Domains/Users/` | gebruikersbeheer `/api/gebruikers` (recht `gebruikers`, `UserManager`: uitnodigen, rol, blokkeren, met audit; niemand wijzigt de eigen rol of blokkeert zichzelf, de laatste actieve beheerder blijft), e-mailadres wijzigen (`UserEmailChanger`: sessies en links weg, melding naar het oude adres), uitnodiging accepteren `/api/auth/uitnodiging` (broker `invites`, eigen tabel `invite_tokens`, 72 uur), wachtwoordregels `Password::defaults()` (12 tekens, lekcontrole die open faalt) |
| `app/Domains/Media/` | fotobibliotheek (recht `media`): tabel `media`, upload naar disk `media-incoming`, `ProcessUploadJob` maakt WebP-varianten op disk `media`; `MediaCatalog` (foto's vergrendelen en controleren, tegels) is de ingang voor andere domeinen |
| `app/Domains/Guides/` | reisleiders (recht `reizen`): tabellen `guides` en `guide_media` (galerij), portret en tweede foto uit de fotobibliotheek; `GuideDirectory` voor andere domeinen |
| `app/Domains/Trips/` | reistypes en landen (`trip_categories`, `media_countries`) en reizen (`trips` = één vertrek, `trip_category_links`, `trip_gallery`; recht `reizen`); `TripWriter` (velden + categorieën), `TripDirectory` voor andere domeinen, `CurrentPrice` (prijs van vandaag, ook na een aanbieding), instellingengroep Reizen |
| `app/Support/Vault/` | kluis voor gevoelige velden (`docs/beveiliging/SLEUTELBELEID.md`): `Vault` (seal/open met verplichte context, sleutel-id, afgeleide sleutels), cast `SealedJson` (context `<tabel>:<kolom>:<uuid>`), `SealedColumns` + `VaultRotator` (rotatie); sleutels via `config/vault.php` |
| `app/Domains/Persons/` | deelnemers `/api/deelnemers` (recht `deelnemers` voor álle personen, `EnsureGlobalPermission`; wijzigen `deelnemers.wijzigen`): `Person` met blokken (`PersonBlock`, cast `SealedJson`, recht per blok), `Consent` (`ConsentKind`), inzien per blok als POST met audit, `PersonMatchKey` (HMAC e-mail + geboortedatum), `PersonRegistry` (ontdubbelen voor openbare formulieren: nooit overschrijven, `duplicate_of`), `PersonMerger` (samenvoegen, event `PersonsMerged`), inzage-export `.xlsx` (recht `avg`, extra bladen via `InspectionSheets`), wissen `PersonErasure` (recht `avg`, event `PersonErased`, lopende aanmeldingen via `OngoingBookings`); registreert `vault:rotate` |
| `app/Support/Spreadsheet/Workbook.php` | elke Excel-export: `Workbook::write(prefix, fn (Workbook $w) => $w->sheet(naam, koppen, rijen, formats))`: vetgedrukte vastgezette kop, filter, kolombreedte, nooit formules uit ingevoerde tekst, half bestand weg bij een fout |
| `app/Support/Html/HtmlSanitizer.php` | opgemaakte tekst (HTML uit de teksteditor) schoonmaken met symfony/html-sanitizer; gebruiken bij elke opslag van HTML; een nieuw toegestaan element ook in de teksteditor (`frontend/src/components/rich-text-nodes.ts`) |
| `app/Domains/ParticipantLists/` | deelnemerslijsten `/api/deelnemerslijsten` (recht `export.deelnemers`) en `GET /{trip}.xlsx?identiteit=1&gezondheid=1&religie=1`: per vertrek een Excel-lijst (`ParticipantWorkbook`, OpenSpout); `ParticipantListAccess` (kantoor/beheerder alle vertrekken, reisleider alleen die van het eigen reisleidersprofiel met de beperkte lijst, bijzondere gegevens alleen binnen het venster `GuideWindow`, instellingengroep Reisleider `ParticipantListSettings`); categorie (`ParticipantCategory`) vraagt eigen recht, art. 9-blok alleen met toestemming (`PersonExportReader`, in Persons), auditregel per categorie, 30 exports per 10 minuten, maximaal 1000 regels |
| `app/Domains/Infobrief/` | infobrief `/api/infobrieven` (recht `infobrief`): concept (onderwerp, opgeschoonde tekst, ook ouder/voogd, ook nieuwe aanmeldingen), `RecipientResolver` (deelnemer + ouder of voogd per aanmelding, één mail per adres, overslaan met reden, adres pas bij het versturen opgezocht via `PersonMailAddresses`), `InfobriefSender` (verzenden onder rijslot, één queue-job `SendInfobriefMail` per ontvanger in het tempo van `infobrief_per_minute`, claim wachtrij→bezig met één UPDATE, nooit dubbel; `onzeker` na 15 min bezig, `infobrief:sweep` elke 5 min; opnieuw alleen mislukt of wachtrij), testmail alleen naar jezelf, verzendoverzicht .xlsx (namen, geen adressen); tabellen `infobrieven` en `infobrief_recipients` (migratie 0110) |
| `app/Domains/Dashboard/` | overzicht `/api/overzicht` (elke ingelogde gebruiker, elk onderdeel per recht): tegels van *Te doen* uit het register `DashboardTiles` (elk domein voegt de zijne toe in zijn provider met `callAfterResolving(DashboardTiles::class, …->add(sleutel, Permission, label, href, fn () => ['count' => n]))`; recht voor alle records; een tegel die faalt geeft `count: null` en staat in `failed`, alleen de foutsoort in het log), komende vertrekken (recht `reizen` of globaal `aanmeldingen`), recente activiteit, en voor de reisleider zijn eigen vertrekken met het venster uit `ParticipantListAccess`; ingebouwde tegels: nieuwe aanmeldingen, mogelijk dubbele deelnemers, reizen in concept (late betalingen en berichten komen van hun eigen domein) |
| `app/Domains/Traveller/` | reizigersaccount `/api/reiziger` met eigen guard `customer` (cookie `avanta_reiziger`, token-sessies met alleen de hash, `RequireTraveller`/`RequireStepUp`): registreren (hetzelfde antwoord voor elk adres), bevestigen met wachtwoord, inloggen, wachtwoord vergeten/herstellen (beëindigt alle sessies), stap omhoog met code per e-mail, Mijn reizen (`TravellerTrips` via `PersonDirectory`/`BookingDirectory`), gegevens .xlsx, `traveller:purge`; links in mails met het token na de `#` |
| `app/Domains/Search/` | zoeken `/api/zoeken?q=` (elke ingelogde gebruiker): bronnen uit het register `SearchSources` (`add(sleutel, titel, Permission, global, fn (woorden, limiet) => [SearchHit])`; elk woord moet voorkomen, `SearchLike::everyWord`, wildcards als letterlijke tekst), per bron hoogstens 5 treffers plus `more`; ingebouwd: aanmeldingen, deelnemers (geen gevoelige blokken), reizen, reisleiders, pagina's, blog, FAQ, gebruikers; een domein met eigen regels (berichten, betalingen) registreert zijn bron zelf |
| `app/Domains/Bookings/` | aanmeldingen `/api/aanmeldingen` (recht `aanmeldingen`; reisleider alleen eigen vertrekken via `BookingScope` en `users.guide_id`; wijzigen alleen globaal): `Booking` (`BookingStatus` met overgangen, `BookingSource`), historie `BookingEvent`, kosten `BookingCharge` (`ChargeKind`), handmatig invoeren `BookingWriter` (advisory lock per reis, capaciteit, `PersonRegistry`, `ConsentLedger`), te kiezen vertrekken `/api/aanmeldingen/reizen`, filter op reis `/api/aanmeldingen/vertrekken` (`BookingTripOptions`), eerste betaling `BookingCharge::depositRequired` (één regel voor mail, scherm en betalingen), event `BookingConfirmed`, testdata `bookings:demo` (draait `trips:demo`); openbaar formulier `POST /api/public/aanmelden` (`PublicBookingController`, veldregels gedeeld in `BookingFormRequest`, mails via de wachtrij in `BookingMails`, opmaak met `App\Domains\Mail\MailText`); luistert naar `PersonsMerged`/`PersonErased`, bindt `OngoingBookings` (`BookingsUntilTripEnd`), blad in `InspectionSheets`. Deelnemers lezen via `PersonDirectory` |
| `app/Domains/Contact/` | berichten via het contactformulier: tabel `contact_messages`, openbaar `POST /api/public/contact` (limiet, honeypot, captcha, melding via de wachtrij), CRM `/api/berichten` (recht `berichten`: lijst, afhandelen, heropenen, verwijderen, audit `contact_message.*`), testdata `contact:demo` |
| `app/Domains/Payments/` | betalingen: tabel `payments` (nooit wijzigen of weghalen, correctieregel), `/api/betalingen` (recht `betalingen`: overzicht met weergaven, `.xlsx`, pagina per aanmelding, betaling registreren, bedragen toevoegen of weghalen), saldo en status altijd berekend (`PaymentSummary`), wijzigingen met `version` + vergrendeling (`PaymentLedger`), instellingen Betalingen; online betalen via Mollie (`MollieClient`, `OnlinePayments`: regel reserveren vóór de aanroep, webhook vraagt de betaling zelf op, betaling één keer in `payments` via unieke `provider_ref`; `PayLink` = HMAC-betaallink; openbare routes `/api/public/betalen/*`); betaalherinneringen (`PaymentReminders`, `payments:remind` dagelijks, tabel `payment_reminders`, instellingen `payment_reminder_*`); betaald na annuleren: `PaidAfterCancellingNotification` en weergave `geannuleerd` |
| `app/Support/Http/LimitKey.php` | sleutel voor elke limiet: `address($request)` (IPv6 per /64) en `email($request)` (veilig bij een lijst); nooit `$request->ip()` rechtstreeks |
| `app/Support/Auth/TimingEqualiser.php` | gelijke rekentijd bij inloggen met een onbekend adres (hash in de cache) |
| `app/Domains/Payments/PaymentPositions.php` | berekende betaalstand per aanmelding voor andere domeinen |
| `app/Support/PublicForms/` | openbare formulieren: `IgnoreHoneypot` (middleware, veld `website`, zelfde antwoord als gelukt), `VisitorAddress` (adres van de bezoeker; uit `X-Avanta-Visitor-Ip` alleen met het gedeelde sitetoken `services.public_site`) |
| `app/Support/DomainProviders.php` | laadt elke `app/Domains/*/*ServiceProvider.php` vanzelf (`bootstrap/providers.php`) |
| `app/Domains/Audit/` | append-only `audit_log` (`AuditLog::record`), bewaartermijn 24 maanden (`audit:purge`); scherm-API `/api/auditlog`, `/keuzes` en `/api/auditlog.xlsx` (recht `gebruikers`); `AuditLabels`: omschrijving per actie en soort record, elk domein registreert de zijne met `callAfterResolving(AuditLabels::class, …)` in zijn provider; Excel via `AuditWorkbook` |
| `app/Domains/Identity/UserDirectory.php` | id en naam van gebruikers voor andere domeinen (nooit het `User`-model buiten Identity gebruiken) |
| `app/Domains/System/` | `/api/status`; `POST /api/client-errors` (ingelogd, limiet `client-errors`): fout uit de SPA als waarschuwing "Fout in het scherm van een gebruiker" in het log, met gemaskeerde e-mailadressen en getallen |
| `app/Support/DomainRoutes.php` | laadt elk `*-routes.php` onder `app/Domains/` (geen `routes/web.php`) |
| `app/Providers/AppServiceProvider.php` | strikte modellen buiten productie, limieten per routegroep |
| `bootstrap/app.php` | routes, `statefulApi`, limiet op `/sanctum/csrf-cookie`, JSON-fouten |
| `config/` | enige plek voor `env()` (`tools/stack-guards.js`); CORS staat uit (`config/cors.php`) |
| `database/migrations/` | `NNNN_naam.php`, laatste in `database/laatste-migratie.txt` |
| `lang/nl/` | meldingen van Fortify en de invoercontrole |
| `tests/Feature/<Onderwerp>/`, `tests/Unit/` | PHPUnit op PostgreSQL (`app_test`), nooit SQLite |
| `tests/Support/ApiContract.php` | `assertMatches($response, '<naam>')`: vorm van het antwoord gelijk aan `contracts/<naam>.json` (gedeeld met de Zod-test van de SPA) |

## Commando's
```sh
composer install
php artisan test                      # cloud-sandbox: DB_HOST/DB_PORT/DB_USERNAME komen uit de SessionStart-hook
vendor/bin/pint --test                # opmaak (composer lint)
php -d memory_limit=1G vendor/phpstan/phpstan/phpstan analyse --no-progress   # Larastan level max (composer analyse)
php artisan test --coverage --min=80  # zoals CI (pcov nodig)
```
Weigert de sandbox de downloads van `composer install`, haal dan de pakketten uit `composer.lock` op met
`git fetch --depth 1` per pakket en draai daarna `composer dump-autoload` (werkwijze in de projectgeheugen-notities).

## Regels
- **Datamodel** (`docs/adr/0005`, `tests/Unit/MigrationConventionsTest.php`): primaire sleutel `uuid` (`HasUuids`),
  verwijzingen `foreignUuid`, tijden `timestampTz`/`timestampsTz`, bedragen in centen als `bigInteger`, geen
  `float`/`decimal`, geen `morphs`, geen `softDeletes`. CHECK-constraints in de migratie zelf.
- **Migraties**: één bestand per migratie met het eerstvolgende nummer **binnen het blok van je domein**
  (`docs/omzetting/migratienummers.md`; gaten mogen, nooit "volgende vrije" nemen), bestandsnaam ook in
  `database/laatste-migratie.txt` (altijd het hoogste nummer). Een migratie op `main` verandert nooit meer;
  eerst toevoegen, weghalen of verplicht maken pas in een latere release. Skill `/nieuwe-migratie`.
- **Parallel werken** (Daniël 12-12): ADR-blokken per thread geeft de coördinator bij de start. Conflict in
  `laatste-migratie.txt` of de ADR-index: hoogste waarde houden, eigen nummer nooit verschuiven. Gedeelde lijsten (menu,
  routes, `spa-paths.conf`, inventaris): beide regels houden. Rebase op `main` vlak voor de merge. Een migratie met
  data of op gedeelde tabellen: die thread draait alleen. Eén domein per map (`app/Domains/<X>`,
  `frontend/src/views/<x>`); twee threads nooit in hetzelfde bestand.
- **Routes**: alleen in `app/Domains/<Onderwerp>/<onderwerp>-routes.php`. Elke routegroep een eigen limiet
  (`RateLimiter::for` in de service provider van het domein of `AppServiceProvider`) en `auth:sanctum` tenzij hij
  bewust openbaar is. Antwoorden als JSON; invoer via een Form Request of `Validator`. Skill `/nieuwe-route`.
- **Rechten op de server**: een id uit de URL altijd samen met eigenaar of recht opzoeken. Tests per route: zonder
  sessie 401, ontbrekend recht 403, record van een ander 404. Recht op een route met middleware `can:<recht>`
  (Gate-namen = waarden van `Permission`, dezelfde sleutels als het oude CRM). Rol `reisleider` heeft rechten alleen
  voor de eigen reizen (`Role::isTripScoped`): een lijst zonder filter op reis vraagt `hasGlobalPermission`, de query
  filtert op de reizen van de reisleider. `role` is bewust niet fillable: alleen expliciet zetten in code die het
  recht `gebruikers` controleerde. Een nieuwe rol vraagt een migratie die de CHECK `users_role_known` vervangt.
  In tests: `User::factory()->role(Role::Office)`.
- **Auditlog**: elke beheeractie en elke inzage van bijzondere gegevens via `AuditLog::record`; nooit wachtwoorden,
  tokens of de inhoud van persoonsgegevens in metadata. Een nieuwe actie krijgt een Nederlandse omschrijving in
  `AuditLabels` (in de provider van het domein).
- **Excel-export**: altijd .xlsx via `App\Support\Spreadsheet\Workbook`, nooit CSV en nooit OpenSpout rechtstreeks; pad eindigt op `.xlsx` (de SPA-`ExportButton` linkt alleen
  daarheen), maximum aantal regels met 422 erboven, export zelf in het auditlog, eigen limiet per gebruiker.
- **Gevoelige velden** (`docs/adr/0006`, `docs/beveiliging/SLEUTELBELEID.md`): eigen cast in het kluisformaat van de
  oude app (AES-256-GCM, sleutel-id, AAD per blok); losse geheimen mogen Laravel `encrypted`.
- **Geen `trustProxies`**: nginx geeft het echte IP als `REMOTE_ADDR` door (`docs/STAND.md`).
- **Releasenotes**: elke wijziging in `backend/` krijgt een fragment `changes/<naam>.md`.
