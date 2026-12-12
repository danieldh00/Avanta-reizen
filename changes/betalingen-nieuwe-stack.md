---
titel: Betalingen in het nieuwe CRM
---

## Nieuws
- In het nieuwe CRM staat het scherm Betalingen: wie nog moet betalen, te laat is of te veel betaalde, met een
  Excel-bestand van hetzelfde overzicht. Per aanmelding betalingen registreren en bedragen (korting, annulering,
  overig) toevoegen of weghalen; de status van de aanmelding schuift mee.
- Online betalen met iDEAL via Mollie (standaard uit): elke aanmelding krijgt een vaste, niet te raden betaallink; een
  geslaagde betaling komt vanzelf bij de aanmelding te staan en de status schuift mee. In het betalingenscherm staat de
  betaallink met de pogingen.

## Changelog
- Nieuwe stack: domein Payments met tabel `payments` (migratie 0020), `/api/betalingen` (recht `betalingen`, versie-
  controle tegen dubbel verzenden, `.xlsx`-export) en scherm `/app/betalingen`; instellingen Betalingen (termijnen).
- Nieuwe stack 2.B7: tabel `online_payments` (migratie 0021), `MollieClient`, `OnlinePayments`, `PayLink` (HMAC uit de kluis,
  doel `betaallink`), openbare routes `/api/public/betalen/{link}` (pagina, `/start`, `/status`) en `/api/public/betalen/webhook`;
  instellingen `mollie_enabled` en `mollie_api_key` (geheim).
