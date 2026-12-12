# 0010 Geen datamigratie uit het huidige CRM

- Status: vervangen door [0011](0011-gebruikers-en-instellingen-een-op-een-over.md) (12-12-2026)

## Besluit
Het huidige CRM bevat geen echte gegevens (alleen testdata en de import van de oude site). Er komt dus geen migratie
uit het Node-CRM. De nieuwe stack krijgt een eigen import van de oude site (artisan-command: idempotent, droogloop,
telling oud tegen nieuw) en een testdata-seeder. Gebruikers krijgen een uitnodiging; wachtwoordhashes gaan niet mee.
