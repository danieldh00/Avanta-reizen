# 0005 Datamodel: uuid, timestamptz en centen

- Status: aangenomen (11-12-2026)

## Besluit
- Id's zijn `uuid` (`HasUuids`, `$table->uuid('id')->primary()`), ook waar de huidige app integers gebruikt.
- Tijden zijn `timestamptz` (`timestampsTz`), opgeslagen in UTC en getoond in Europe/Amsterdam.
- Geld staat in centen als integer, nooit float of decimal.
- Oude id's uit WordPress blijven als kolom `legacy_id` waar oude URL's ze gebruiken (bijv. `/aanmelden/?id=`).
- Migraties: `NNNN_omschrijving.php`, positioneel genummerd, met `database/laatste-migratie.txt`; expand/contract.

## Gevolgen
Een conventietest bewaakt PostgreSQL, uuid en timestamptz (fase 0.2). Framework-tabellen (cache, jobs) krijgen een
expliciete uitzondering in die test.
