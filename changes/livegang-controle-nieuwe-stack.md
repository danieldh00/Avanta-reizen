---
titel: Livegang-controle in de nieuwe stack
---

## Nieuws
- Het nieuwe CRM heeft onder Beheer een Livegang-controle: per onderdeel wat nog open staat voor de livegang, met een
  link naar de plek waar je het regelt.

## Changelog
- Nieuwe stack (pakket 3.7, deel 2): `Domains/GoLive` met `GoLiveChecklist` (regels per domein via
  `callAfterResolving`), `GET /api/beheer/livegang` (recht `systeem`, alleen lezen) en contract
  `contracts/golive.show.json`. Eerste regels: captcha, tweestapsverificatie (verplicht en iedereen met bijzondere
  gegevens heeft het), balk "in ontwikkeling", basisadres en zoekmachines. Mail, bewaking, reisleidervenster, HSTS en
  homepage komen met hun eigen pakket.
- SPA: scherm `/app/beheer/livegang` met per groep een overzicht en statuslabels.
