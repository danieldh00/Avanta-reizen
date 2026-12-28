# 0011 Gebruikers, wachtwoorden en instellingen één op één over uit het huidige CRM

- Status: aangenomen (12-12-2026); vervangt [0010](0010-geen-datamigratie-uit-het-huidige-crm.md) voor gebruikers en instellingen

## Context
Besluit 0010 ging uit van een CRM zonder echte gegevens en van uitnodigen in plaats van overzetten. Daniël wil de
testomgeving in één keer volledig op de nieuwe stack zetten, met alle gebruikers, hun wachtwoorden en alle instellingen
één op één over uit het huidige (Node-)CRM: niemand hoeft opnieuw in te stellen of een wachtwoord te kiezen. Deelnemers
en andere gegevens blijven buiten dit besluit (de import van de oude site heeft zijn eigen commando).

## Besluit
- Een exporthulpmiddel in het oude CRM (`app/src/crm/export-accounts.js`) schrijft gebruikers en opgeslagen instellingen
  als één JSON-document naar de standaarduitvoer. De servertaak stuurt dat via een pipe rechtstreeks naar het nieuwe
  commando `php artisan avanta:import-node-accounts`. Het document bevat geheimen en komt dus nooit in een bestand,
  log of terminal; beide databases krijgen geen toegang tot elkaar en de nieuwe stack hoeft de hoofdsleutel van het oude
  CRM niet te kennen (het oude CRM ontsleutelt zelf, de nieuwe versleutelt opnieuw met zijn eigen sleutels).
- Het commando heeft een droogloop (`--dry-run`: dezelfde beslissingen en aantallen, niets opgeslagen), is idempotent
  (bestaande gebruikers blijven ongemoeid tenzij `--overwrite`, gelijke instellingen worden niet geschreven) en schrijft
  alleen aantallen en instellingssleutels naar de uitvoer en het auditlog, nooit een waarde.
- **Herhalen** (aangescherpt 28-12-2026): een instelling die in het nieuwe CRM al is ingesteld blijft staan en wordt met
  naam gemeld, tenzij `--overwrite`. Een bestaande reisleider zonder profiel krijgt dat bij een gewone herhaling alsnog.
  `--overwrite` zet naam, rol en wachtwoord van het oude CRM terug, maar heft nooit een blokkade op en wist nooit
  tweestapsverificatie die in het nieuwe CRM is ingesteld.
- **Wachtwoorden**: de scrypt-hash van het oude CRM wordt ongewijzigd bewaard. PHP heeft geen scrypt, dus
  `LegacyScrypt` (zelfde algoritme in PHP, geverifieerd tegen hashes van Node) controleert zo'n hash, met dezelfde
  Unicode-normalisatie (NFKC) en lengtegrens als het oude CRM. De hasher van de toepassing (`LegacyScryptHasher`, een
  bcrypt-hasher die ook deze hashes leest) meldt zo'n hash altijd als "opnieuw hashen"; het eerste geslaagde inloggen
  slaat dus een bcrypt-hash op en daarna gebeurt de trage controle (ongeveer 3 seconden) niet meer.
- **Tweestapsverificatie**: het geheim gaat mee (zelfde TOTP-instellingen: SHA-1, 6 cijfers, 30 seconden) en wordt in
  het formaat van Fortify opgeslagen; de authenticator-app van de gebruiker blijft werken.
- **Instellingen**: de opgeslagen waarden gaan mee onder de sleutel van het nieuwe CRM (camelCase naar snake_case,
  `mfaRequiredFor` naar `two_factor_required_for`), gecontroleerd met de regels van de instelling zelf; geheimen worden
  opnieuw versleuteld. De servertakenstand (`hostTasksDone`) gaat niet mee: die hoort bij de oude server.

## Gevolgen
- Niet één op één, en dat meldt het commando: de herstelcodes van tweestapsverificatie (het oude CRM bewaarde alleen een
  hash per code; gebruikers maken nieuwe onder Mijn account), alle sessies (iedereen logt één keer opnieuw in),
  instellingen zonder tegenhanger in het nieuwe CRM (zoals die van de back-ups, de onderhoudsmodus en Google Drive, die
  er nog niet zijn) en instellingen waarvan de waarde niet door de regels van het nieuwe CRM komt.
- De trage controle maakt het inloggen van een nog niet vernieuwde hash merkbaar langzamer. Dat verraadt van een
  bestaand adres dat het account nog een oud wachtwoord heeft (tot het eerste inloggen) en geldt voor een handvol
  medewerkers; het rekent niet door voor onbekende adressen, dus dat verschil blijft zichtbaar. De schade is begrensd:
  elke overgezette gebruiker heeft per bezoekersadres een plafond van 4 trage controles per minuut
  (`SLOW_CHECKS_PER_USER_PER_MINUTE`, per hash en IP), zodat een aanvaller de gebruiker zelf niet kan buitensluiten, en er is een
  ruim plafond van 60 per minuut voor de hele server (`SLOW_CHECKS_PER_MINUTE`) tegen een aanvaller die veel adressen
  kent. Restrisico, bewust geaccepteerd: een aanvaller met de adressen van een paar overgezette gebruikers kan die 60 per minuut vullen en zo tijdelijk (een minuut per keer) het inloggen van gebruikers met een nog oud wachtwoord blokkeren; het geeft geen toegang, geldt alleen tot hun eerste login en de testomgeving wordt nog niet echt gebruikt. Daarboven mislukt een controle als een fout wachtwoord en lukt het een
  minuut later weer. Een dummy-controle van 3 seconden voor onbekende adressen is bewust niet gekozen: dat zou elke
  inlogpoging met een onbekend adres een belasting van 3 seconden geven.
- Een reisleider koppelt aan zijn profiel via de slug, dus de WordPress-import moet vóór deze overzetting draaien (het
  commando meldt het als een profiel ontbreekt; opnieuw draaien, zonder optie, koppelt het profiel alsnog).
