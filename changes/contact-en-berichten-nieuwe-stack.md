---
titel: Berichten via het contactformulier in het nieuwe CRM
---

## Nieuws
- In het nieuwe CRM staat het scherm Berichten: berichten via het contactformulier lezen, afhandelen met een notitie,
  weer openen en verwijderen.

## Changelog
- Nieuwe stack: domein Contact met tabel `contact_messages` (migratie 0019), `POST /api/public/contact` (limiet,
  honeypot, captcha, melding aan kantoor via de wachtrij) en `/api/berichten` (recht `berichten`) met scherm
  `/app/berichten`; testdata `contact:demo`; `BookingMailText` heet nu `App\Domains\Mail\MailText`.
