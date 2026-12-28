---
titel: Back-ups terugzetten, kluissleutel en updates op de server
---

## Changelog
- De nieuwe stack krijgt op de server een eigen hoofdsleutel voor gevoelige gegevens (`vault_master_key`); zonder die
  sleutel mislukten aanmelden en deelnemers met een fout 500. Zet hem in de wachtwoordkluis.
- Een back-up van vóór een nieuwe tabel is weer terug te zetten, in beide databases; dat gaat in één transactie.
- Vóór een update komt er ook een back-up van de database van het nieuwe CRM. Een onderbroken update wordt de volgende keer
  alsnog geïnstalleerd in plaats van als geslaagd gezien.
- Mail die door een storing niet weg kan, gaat na 1, 10 en 30 minuten opnieuw.
- Een scanner op de publieke site blokkeert de aanmeldingen van andere bezoekers niet meer; elke bezoeker heeft een eigen
  limiet.
- Het logboek van de webserver bevat alleen ingekorte IP-adressen en geen betaallinks, en containerlogs hebben een maximum.
- Back-ups worden opgeruimd vóór de nieuwe wordt gemaakt, en onveranderde foto's nemen geen extra ruimte in.
- Een ontbrekend bestand van een andere release blijft niet meer een jaar in de browser bewaard.
