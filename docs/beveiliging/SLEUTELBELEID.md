# Sleutelbeleid gevoelige velden (nieuwe stack)

Uitwerking van `docs/adr/0006`. Geldt voor `backend/` (Laravel). De oude app (`app/`) houdt zijn eigen kluis
(`app/src/security/vault.js`) tot de cutover.

## Wat versleuteld wordt

| Soort | Voorbeelden | Hoe |
|---|---|---|
| Bijzondere persoonsgegevens (art. 9 AVG) | kerkgenootschap, medische bijzonderheden | kluis, cast `SealedJson`, per blok |
| Identiteitsgegevens | geboortedatum, nationaliteit, paspoort/ID-nummer en geldigheid | kluis, cast `SealedJson`, per blok |
| Gegevens voor noodgevallen | noodnummer, ouder of voogd van een minderjarige | kluis, cast `SealedJson`, per blok |
| Losse geheimen in de instellingen | API-sleutels, wachtwoorden van koppelingen | Laravel-cast `encrypted` (APP_KEY) mag |
| Later: 2FA-geheimen (fase 3.6) | TOTP-geheim, herstelcodes | kluis, context `users:totp:<id>` |

Leesbaar blijven alleen NAW en contactgegevens die kantoor dagelijks nodig heeft om te zoeken en te bellen.

## Formaat

`v2.<sleutel-id>.<iv>.<tag>.<data>`, gelijk aan de oude app:

- AES-256-GCM, IV van 12 bytes (willekeurig per waarde), tag van 16 bytes; iv, tag en data in base64url zonder `=`.
- De waarde is JSON (een blok velden als object).
- **Context (AAD) is verplicht**: `<tabel>:<kolom>:<uuid>`, bijvoorbeeld `persons:health_data:<uuid>`. Een blok dat naar
  een ander record of een andere kolom wordt gekopieerd, gaat niet meer open.
- Het **sleutel-id** is de eerste 16 hex-tekens van HMAC-SHA256(sleutel, `avanta-kluis-sleutel-id`). Het zegt niets over
  de sleutel, maar laat het openen de juiste sleutel kiezen.
- **Afgeleide sleutels** (HKDF-SHA256, info `avanta:<doel>`, 32 bytes) voor alles wat geen versleuteling is, bijvoorbeeld
  de HMAC van `persons.match_key` (doel `persons:match`). De hoofdsleutel zelf wordt nooit voor twee dingen gebruikt.
- Het oude formaat `v1` (zonder sleutel-id) leest de nieuwe stack niet: er gaat geen CRM-data over (`docs/adr/0010`).

Code: `backend/app/Support/Vault/` (`Vault`, `VaultKeyring`, `SealedJson`, `SealedColumns`, `VaultRotator`). De test
`tests/Unit/VaultTest.php` controleert dat waarden en afgeleide sleutels van de oude app gelijk uitkomen.

## Sleutels

- **Hoofdsleutel**: 64 hex-tekens (32 bytes) uit `AVANTA_MASTER_KEY`, of anders uit het secret-bestand
  `AVANTA_MASTER_KEY_FILE`. Nooit in de repository, de database, logs of de chat.
- **Eigen sleutel voor de nieuwe stack**: de nieuwe stack krijgt een nieuwe hoofdsleutel, los van die van de oude app.
  Er gaat geen versleutelde data over, dus delen levert niets op en vergroot alleen de schade bij een lek.
- **Zonder sleutel geen toegang**: ontbreekt de sleutel, dan weigert elke actie op versleutelde gegevens (fail closed);
  er wordt nooit vanzelf een sleutel aangemaakt, want een sleutel die alleen in een container staat is bij de volgende
  update kwijt en daarmee alle gegevens.
- **Bewaren**: de hoofdsleutel staat in de wachtwoordkluis van Avanta en apart van de database-back-up. Een back-up
  zonder sleutel is voor de versleutelde velden waardeloos; een sleutel naast de back-up maakt de versleuteling zinloos.
- Op de server maakt `deploy/apps01/install.sh` hem eenmalig aan als bestand `secrets/vault_master_key` (lokaal:
  `ops/init-secrets.sh`) en meldt dan dat hij in de wachtwoordkluis hoort; nooit met losse commando's in de chat.

## Rotatie

Roteren bij een vermoeden van een lek, bij vertrek van iemand met toegang tot de sleutel, en anders eens per jaar.

1. Nieuwe sleutel als `AVANTA_MASTER_KEY`; de oude vooraan in `AVANTA_MASTER_KEY_PREVIOUS` (kommagescheiden) of in het
   bestand `AVANTA_MASTER_KEY_PREVIOUS_FILE` (één per regel, `#` is commentaar).
2. De app leest daarna oude en nieuwe waarden; nieuwe waarden krijgen de nieuwe sleutel.
3. `VaultRotator` (artisan-commando `vault:rotate`, komt met de eerste tabel met versleutelde kolommen) versleutelt alle
   geregistreerde kolommen opnieuw en berekent afgeleide waarden (zoals `match_key`) opnieuw. Hij slaat waarden met de
   huidige sleutel over, dus nogmaals draaien is veilig. `--dry-run` telt alleen. Een waarde die niet te openen is, slaat
   hij over en meldt hij met tabel, kolom en id (nooit de inhoud); de rest maakt hij af en hij eindigt met een foutcode.
   Haal de oude sleutel pas weg als er niets meer is overgeslagen.
4. De oude sleutel blijft in `AVANTA_MASTER_KEY_PREVIOUS` zolang er back-ups van vóór de rotatie bestaan.

Een domein met versleutelde kolommen registreert ze in zijn service provider bij `SealedColumns` (en een
herberekening voor afgeleide waarden), anders slaat de rotatie ze over.

## Regels voor code

- Gevoelige velden alleen via `SealedJson`; nooit zelf `openssl_*` of `Crypt::` voor persoonsgegevens.
- Een geopend blok komt nooit in logs, auditlog, foutmeldingen of queue-payloads. De auditlog noemt alleen welk blok
  is ingezien (actie en id), nooit de inhoud.
- Inzien van een blok vraagt het recht van dat blok (`gegevens.identiteit`, `gegevens.gezondheid`, `gegevens.religie`)
  op de server, en wordt gelogd.
- Art. 9-gegevens alleen opslaan met een eigen toestemming (tabel `consents`), en wissen bij intrekking.
