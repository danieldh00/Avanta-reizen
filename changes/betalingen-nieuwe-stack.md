---
titel: Betalingen in het nieuwe CRM
---

## Nieuws
- In het nieuwe CRM staat het scherm Betalingen: wie nog moet betalen, te laat is of te veel betaalde, met een
  Excel-bestand van hetzelfde overzicht. Per aanmelding betalingen registreren en bedragen (korting, annulering,
  overig) toevoegen of weghalen; de status van de aanmelding schuift mee.

## Changelog
- Nieuwe stack: domein Payments met tabel `payments` (migratie 0020), `/api/betalingen` (recht `betalingen`, versie-
  controle tegen dubbel verzenden, `.xlsx`-export) en scherm `/app/betalingen`; instellingen Betalingen (termijnen).
