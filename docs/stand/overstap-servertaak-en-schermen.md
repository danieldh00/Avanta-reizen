# Overstap: servertaak en schermen

- **Wat**: servertaak `004-testomgeving-overstappen` (Beheer > Servertaken, vast commando) zet de testomgeving in vier
  stappen volledig op de nieuwe stack: de WordPress-import in de Laravel-database, de overzetting van gebruikers en
  instellingen (eerst een droogloop met aantallen, dan echt; zie `overstap-gebruikers-en-instellingen.md`), een
  controle dat de API reizen heeft, en `SITE_API_URL=http://web:3400/api/public` in `.env` met een nieuwe `app`-container
  en een controle van `/`, `/reis/` en `/contact/`. Faalt de controle, dan gaat `.env` terug. Elke stap is herhaalbaar.
- **Schermen**: `ops/web/spa-paths.conf` heeft nu elk klaar CRM-scherm (aanmeldingen, berichten, betalingen, reizen, FAQ,
  menu's, lijstpagina's, doorverwijzingen, zoeken, infobrief, wachtrij, systeem, logboek en de categorieën en tags van de
  blog, naast de eerdere). De rooktest controleert ze; `/app/inloggen/` en de oude numerieke ids blijven bij de oude app.
- **Niet meegenomen**: productie (avantareizen.nl); het reizigersaccount `/account` volgt zodra de PR van het account is
  gemerged; de back-upkopie buiten de server (later beslissen).
- **Thread**: kernthread (12-12-2026)
- **Migraties**: geen
