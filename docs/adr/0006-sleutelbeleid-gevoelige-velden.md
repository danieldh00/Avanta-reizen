# 0006 Sleutelbeleid gevoelige velden: eigen kluisformaat

- Status: aangenomen (11-12-2026)

## Context
De huidige kluis versleutelt bijzondere gegevens (art. 9 AVG) en paspoortgegevens met AES-256-GCM, een sleutel-id
in het formaat en AAD per blok (`persons:<blok>:<id>`), en ondersteunt sleutelrotatie. De standaard Laravel-cast
`encrypted` gebruikt APP_KEY zonder sleutel-id en zonder AAD.

## Besluit
Een eigen cast in PHP met hetzelfde formaat (`v2.<sleutel-id>.<iv>.<tag>.<data>`, AES-256-GCM, HKDF per doel, AAD,
rotatie met vorige sleutels). De hoofdsleutel komt uit een env-variabele of secret-bestand. Losse geheimen in de
instellingen mogen de Laravel-cast gebruiken. Uitwerking in `docs/beveiliging/SLEUTELBELEID.md` (fase 2).
