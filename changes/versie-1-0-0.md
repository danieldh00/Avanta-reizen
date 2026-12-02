---
titel: Versie 1.0.0
bump: major
---

## Nieuws
- De nieuwe website en het CRM gaan verder als versie 1.0.0.

## Changelog
- Versienummer naar 1.0.0 (major, op woord van de beheerder). Het releasescript kent daarvoor nu `bump: major`
  in `changes/<naam>.md` (`tools/release-notes.js`, `changes/README.md`).
- Image: `apk upgrade` bij het bouwen, zodat beveiligingsupdates van Alpine (OpenSSL: `libssl3`, `libcrypto3`)
  meekomen voordat het basisimage is bijgewerkt (`app/Dockerfile`).
