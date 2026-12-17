---
titel: Na inloggen naar het CRM-overzicht
---

## Nieuws
- Na het inloggen op /inloggen kom je op het CRM-overzicht in plaats van op een lege startpagina.

## Changelog
`LoginView` gebruikt `/app` als terugval van `safeRedirect` wanneer er geen geldig `?terug=` is; voorheen `/` (de placeholder `StartView`).
