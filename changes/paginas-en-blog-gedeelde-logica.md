---
titel: Pagina's en blog op één gedeelde logica
---

## Changelog
Uit de technische audit van 29-11-2026 (T02). Geen gedragswijziging voor gebruikers; de schermen, adressen, meldingen
en auditacties zijn gelijk gebleven.

- Nieuw `cms/drafts.js`: de opslag die voor pagina's en blogberichten gelijk was (concept wijzigen met controle op
  `draft_version`, versies, concept weggooien, offline/online, de eerste helft van publiceren, foto bij een adres,
  menu-item bij een adres) staat nu op één plek. `pages.js` en `posts.js` houden alleen hun eigen kolommen en regels.
- Nieuw `cms/draft-routes.js`: de 404, audit, het afhandelen van een uitkomst en de routes bewerkscherm, publiceren,
  concept weggooien, versie terugzetten, offline/online en verwijderen zijn gedeeld; `page-routes.js` en
  `post-routes.js` leveren de teksten en hun eigen schermen.
