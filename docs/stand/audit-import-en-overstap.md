# Herstel audit 28-12-2026: import en overstap

Punten H11, M31 t/m M36, L46 en L47.

- **Reis zonder reisleider** mag online (besluit Daniël 28-12-2026); de import noemt de komende reizen zonder reisleider.
  Een reis die een eerdere import daarom offline zette gaat bij de volgende import online.
- **Herhaald importeren** (`ImportLedger`, tabel `import_records`): een rij die niemand aanraakte volgt de oude site. "In het
  CRM gewijzigd" betekent: er is een auditregel over de rij sinds de import hem schreef. Zo'n rij blijft staan en het
  verslag noemt welke velden op de oude site zijn gewijzigd. `--update` overschrijft ook die rijen, maar nooit de stand
  online/offline en nooit pagina's en berichten die in het CRM zijn gepubliceerd.
- **Tegelijk werken in het CRM**: vlak voor het schrijven wordt de rij vergrendeld en opnieuw vergeleken
  (`ImportLedger::confirm`). Wat tijdens de import is aangepast of verwijderd blijft zo, ook met `--update`.
- **Onleesbare pagina**: reistype, land, "nieuw", kaartfoto en blogtermen van een bestaande rij blijven dan staan en de
  volgende run probeert het opnieuw.
- **Samengevoegde reistypes en landen** worden gevolgd tot de laatste (`source_id` in de auditregel van het samenvoegen).
- **FAQ**: een vraag wordt herkend aan haar tekst, niet aan haar plek. Is een vraag op de oude site weg of anders
  geformuleerd, dan blijft de oude hier staan met een melding.
- **Uitgelicht bericht**: een keuze uit het CRM blijft staan, behalve met `--update`.
- Wie een nieuwe wijzigingsroute voor reizen, reisleiders, categorieën, pagina's, berichten of blogtermen bouwt, schrijft
  dus een auditregel met de rij als onderwerp; anders ziet de import de wijziging niet.
- **Livegang**: `avanta:import-wordpress` zonder opties is de laatste import (GO-LIVE 2.1); loop daarna de waarschuwingen na.
- **Foutcode** als meer dan 5% (en meer dan 2) van een soort pagina's niet gelezen kon worden, of de oude site geen reizen
  of reisleiders noemt. Taak 004 stopt dan vóór de site omgaat.
- Reizen die op de oude site zijn verwijderd blijven hier staan; dat bepaalt kantoor.
