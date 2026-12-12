# Besluiten (ADR's)

Korte beslissingsdossiers over de ombouw naar Laravel + Vue, genummerd `NNNN-titel.md`. Een besluit wordt niet
herschreven: een nieuw besluit vervangt een oud en verwijst ernaar (status *vervangen door NNNN*).

| Nr | Besluit | Status |
|---|---|---|
| [0001](0001-laravel-api-en-vue-spa.md) | Laravel als JSON-API en Vue als losse SPA | Aangenomen |
| [0002](0002-monorepo-naast-de-huidige-app.md) | Monorepo in deze repository, naast `app/` | Aangenomen |
| [0003](0003-strangler-via-een-proxy.md) | Strangler-aanpak via één proxy op één origin | Aangenomen |
| [0004](0004-publieke-site-blijft-server-gerenderd.md) | Publieke site blijft server-gerenderd en leest de API | Aangenomen |
| [0005](0005-datamodel-uuid-timestamptz-centen.md) | Datamodel: uuid, timestamptz en centen | Aangenomen |
| [0006](0006-sleutelbeleid-gevoelige-velden.md) | Sleutelbeleid gevoelige velden: eigen kluisformaat | Aangenomen |
| [0007](0007-sessies-ingelogd-blijven-en-2fa.md) | Sessies, ingelogd blijven en 2FA | Aangenomen |
| [0008](0008-default-branch-en-versies.md) | Default branch `main`, versies als git-tags | Aangenomen |
| [0009](0009-eigen-componentenbibliotheek.md) | Eigen herbruikbare componentenbibliotheek | Aangenomen |
| [0010](0010-geen-datamigratie-uit-het-huidige-crm.md) | Geen datamigratie uit het huidige CRM | Vervangen door 0011 |
| [0011](0011-gebruikers-en-instellingen-een-op-een-over.md) | Gebruikers, wachtwoorden en instellingen één op één over uit het huidige CRM | Aangenomen |
