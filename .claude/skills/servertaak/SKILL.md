---
name: servertaak
description: Voegt een servertaak toe voor werk op apps01 of de Proxmox-host dat install.sh niet zelf doet. Gebruik in plaats van ooit losse servercommando's aan Daniël te geven.
---

# Nieuwe servertaak

Daniël krijgt **nooit** losse servercommando's in de chat. Alles wat op de server moet gebeuren en dat `install.sh`
(draait bij elke update) niet zelf doet, wordt een servertaak. Daniël draait daarna het vaste commando uit
Beheer > Systeem > Servertaken. Achtergrond: `docs/WERKWIJZE.md`, *Servertaken en scripts*.

## Eerst afwegen

- Kan `install.sh` of de app het zelf (bij de volgende update)? Dan dáár bouwen, geen servertaak.
- Is het een terugkerende handeling (schijf, testdata, logs)? Dan een vaste actie in `servertaken.sh`, geen taak.

## Stappen

1. **Id kiezen**: volgende vrije nummer + korte naam, formaat `NNN-kebab-case` (`/^[0-9]{3}-[a-z0-9-]{1,80}$/`).
   Een bestaande id verandert nooit; het hostscript onthoudt id's als gedaan.
2. **`app/src/system/host-tasks.js`**: één regel onderaan `HOST_TASKS` met `id`, `title`, `description` (wat er
   gebeurt en wat Daniël daarna nog met de hand moet doen) en `addedAt` (vandaag, `JJJJ-MM-DD`). Dezelfde regel
   (met `added_at`) onderaan `tasks` in **`backend/config/host-tasks.php`** (Beheer > Servertaken van de nieuwe stack;
   na het opruimen van `app/` is dat de enige lijst).
3. **`deploy/apps01/servertaken.sh`**:
   - de id onderaan `HOST_TASK_IDS`;
   - een functie `hosttask_<id met underscores>` bij de andere taken. Eisen: idempotent (een tweede keer draaien
     doet niets), geen geheimen of `.env`-inhoud in de uitvoer, duidelijke Nederlandse meldingen, `return 1` bij een
     fout zodat de taak open blijft.
4. **Testen**
   ```sh
   node --test tests/deploy-update.test.js
   cd app && node --test test/system-update.test.js
   cd ../backend && php artisan test --filter=HostTasksTest
   ```
   De tests bewaken dat de lijsten gelijk zijn.
5. **Releasenotes**: `changes/<naam>.md` (de taak verschijnt in Beheer, dus `app/` is gewijzigd).
6. **PR-tekst en melding aan Daniël**: noem de titel van de taak en zeg dat hij het vaste commando uit
   Beheer > Systeem > Servertaken moet draaien. Geen commando's uitschrijven.
