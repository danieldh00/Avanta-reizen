---
titel: Oude CRM-ingang dicht voor wie er niet meer hoort
---

## Nieuws
- Draait het nieuwe CRM, dan is van het oude CRM alleen Beheer nog open (updates en back-ups), en alleen voor beheerders. Blokkeer je een beheerder in het nieuwe CRM, dan komt die binnen een minuut ook in het oude deel niet meer binnen.

## Changelog
- M43: met `PUBLIC_API_URL` laat `crm/new-stack-access.js` alleen inloggen, tweestaps, wachtwoord en `/app/beheer/` door (hoofdletters in het adres maken niet uit); elk ander pad geeft 404.
- `POST /api/public/beheerder-actief` (alleen met het site-token) zegt of een adres van een actieve beheerder is; een geweigerde sessie wordt beëindigd en staat in het auditlog.
