---
titel: Marges en uitlijning in het CRM
---

## Nieuws
- Overzicht, Instellingen, Livegang-controle, Servertaken, Deelnemerslijsten en Zoeken hebben nu dezelfde ruimte rondom de inhoud als de andere schermen; niets plakt meer tegen het menu.
- Op het Overzicht past de tabel met komende vertrekken weer zonder zijwaarts scrollen.
- Op mobiel blijft de naam van het huidige scherm in de kop volledig leesbaar; het zoekveld krimpt mee.

## Changelog
Nieuwe component `PageContainer` (padding gelijk aan de lijst van `SplitView`) rond de schermen zonder `SplitView`; kolomverhouding van het Overzicht aangepast naar 7:3 met een minimum van 16rem voor recente activiteit.
Kruimelpad op mobiel krijgt `flex: 0 0 auto` (max 45%) zodat het zoekveld krimpt.
