---
titel: Instellingenscherm in de nieuwe SPA (fase 2.A1, deel 2)
---

## Changelog
- Beheer > Instellingen in de nieuwe SPA (`/app/beheer/instellingen`, recht `systeem`): groepen en secties in een
  submenu, per sectie een formulier dat alleen gewijzigde velden opslaat. Geheimen blijven leeg en tonen alleen of ze
  gezet zijn; met "wissen" haal je een geheim weg. Foutmeldingen van de server staan bij het veld.
- Nieuwe componenten `SubNav` (submenu met titels per groep) en `SettingsForm` (formulier uit de velddefinities).
