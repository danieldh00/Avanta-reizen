---
titel: Gebruikersbeheer in de nieuwe omgeving
---

## Changelog
- Nieuwe stack (`backend/`): `/api/gebruikers` (recht `gebruikers`): lijst, uitnodigen met een mail via de queue
  (link 72 uur geldig), naam en rol wijzigen, blokkeren (beëindigt alle sessies) en deblokkeren, nieuwe uitnodiging;
  elke wijziging in het auditlog. Niemand wijzigt de eigen rol of blokkeert zichzelf, en de laatste actieve beheerder
  blijft. `/api/auth/uitnodiging` zet het eerste wachtwoord (minimaal 12 tekens, controle op gelekte wachtwoorden die
  open faalt). Een geblokkeerde gebruiker kan niet inloggen. Migratie 0006: `users.blocked_at`, `users.last_login_at`,
  tabel `password_reset_tokens`.
- Nieuwe stack (`frontend/`): scherm Gebruikers (lijst + zijpaneel, `/app/gebruikers/:id`) en `/wachtwoord-instellen`.
