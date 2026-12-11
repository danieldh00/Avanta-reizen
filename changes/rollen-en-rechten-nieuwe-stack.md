---
titel: Rollen en rechten in de nieuwe omgeving
---

## Changelog
- Nieuwe stack (`backend/`): de 5 rollen en 18 rechten van het CRM als `Role`/`Permission`, kolom `users.role`
  (migratie 0004, met controle op geldige waarden), één Gate per recht (`can:<recht>` op een route), `user:create --role=`,
  `/api/user` geeft rol, rechten en of ze alleen voor eigen reizen gelden. Serviceproviders van domeinen worden vanzelf geladen.
- Nieuwe stack (`frontend/`): rechten in de sessie, `meta.permission` op een route met scherm "Geen toegang", menu
  zonder links waarvoor het recht ontbreekt (`visibleNav`).
