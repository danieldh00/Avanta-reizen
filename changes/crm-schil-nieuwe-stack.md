---
titel: CRM-schil in de nieuwe omgeving
---

## Changelog
- Nieuwe stack (`frontend/`): CRM-schil op `/app` met hoofdmenu (alleen onderdelen waarvoor de gebruiker het recht
  heeft), kruimelpad uit `meta.title`, uitloggen en een eerste overzichtsscherm. Routes en menu-onderdelen per domein
  worden vanzelf geladen uit `src/views/<domein>/routes.ts` en `nav.ts`.
- Nieuwe stack (`backend/`): disks `media` (fotobibliotheek, URL `MEDIA_URL`) en `media-incoming` (uploads voor
  verwerking, niet publiek).
