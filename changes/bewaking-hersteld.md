---
titel: Bewaking die een storing echt meldt
---

## Changelog
- De alarmmail van de bewaking gaat direct weg, ook als de wachtrij stilstaat. Lukt het
  verzenden niet, dan volgt de volgende ronde een nieuwe poging.
- Nieuwe controles in Beheer > Systeem: de back-up en de hersteltest van het nieuwe CRM, en de sleutel van de kluis.
- Een melding zakt weer van Probleem naar Waarschuwing als het minder erg is, zodat de heartbeat weer wordt aangeroepen.
- Beheer > Systeem waarschuwt als de bewaking zelf stilstaat en heeft een knop *Testmelding*. Onderaan staan links naar
  de schermen die alleen het oude beheer heeft: updates, back-ups, Google Drive en hersteltest.
- De livegang-controle kijkt nu ook naar mailserver, bewaking, meldadres, heartbeat en betalingen.
- Een webhook- of heartbeatadres dat geen volledig https-adres is, wordt bij het opslaan geweigerd.
- Een afgebroken opschoonronde telt niet meer als gelukt, en een geplande taak start na een harde stop van de server
  weer binnen tien minuten tot twee uur in plaats van na een dag.
- Na de overstap roept alleen het nieuwe CRM het heartbeatadres aan, zodat uitval daarvan opvalt.
