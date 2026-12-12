---
titel: Cache die opruimt, livegang-regel en blok voor aanmelden en betalingen
---

## Changelog
- Migratie 0030 maakt de cache-tabellen; de compose-stack en `.env.example` gebruiken `database` als cache-store (het file-stuurprogramma ruimt verlopen items niet op).
- Livegang-controle, groep Server: regel Cache, open zolang `CACHE_STORE` op `file` staat.
- `docs/omzetting/migratienummers.md`: blok 0019-0029 is voor contact, aanmelden, betalingen en Mollie.
- Smoke-test: de controles op de oude app falen nu ook bij een mislukte aanvraag.
