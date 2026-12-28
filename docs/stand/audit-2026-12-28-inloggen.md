# Audit 28-12: inloggen, gebruikers en reizigersaccount

- **Wat**: H1, M40, M41, M42, M45, M56, M57, L54 tot en met L62, L78 en L79 uit de audit van 28-12.
- **Thread**: deelnemers, AVG en inloggen
- **Migraties**: 0230 `invite_tokens`

## Bewust niet gedaan
- L58: het sitetoken verplicht maken voor de openbare formulieren. De bestaande site en de SPA sturen beide formulieren
  in; een ontbrekend token telt nu gewoon als het adres van de afzender.
- L60: het tijdelijke scherm op `/` blijft bestaan (de e2e-test en de lokale omgeving gebruiken het); er gaat geen knop
  meer naartoe.
