---
titel: Wachtwoord vergeten en Mijn account in de nieuwe stack
---

## Nieuws
- Nieuw CRM in opbouw: via "Wachtwoord vergeten?" op het inlogscherm vraag je een link aan om een nieuw wachtwoord te kiezen.
- Onder Mijn account wijzig je je naam en je wachtwoord, en log je op al je apparaten tegelijk uit.
- Na elk nieuw wachtwoord krijg je een beveiligingsmail.

## Changelog
- Nieuwe stack (fase 1.3): `POST /api/auth/wachtwoord-vergeten` (zelfde antwoord voor elk adres, geen link voor geblokkeerde gebruikers, limiet 3 per minuut per adres) en `POST /api/auth/wachtwoord-herstellen` (broker `users`, 60 minuten).
- `PATCH /api/account` (naam), `PUT /api/account/wachtwoord` (met het huidige wachtwoord; andere sessies en "ingelogd blijven" elders eindigen) en `POST /api/account/overal-uitloggen`, alle met audit.
- `PasswordChangedNotification` na wijzigen of herstellen; `UserSessions` beëindigt sessies en remember-token, ook bij blokkeren en het accepteren van een uitnodiging.
- Schermen `/wachtwoord-vergeten`, `/wachtwoord-herstellen` (zelfde scherm als `/wachtwoord-instellen`) en `/app/account`, link in het gebruikersmenu.
