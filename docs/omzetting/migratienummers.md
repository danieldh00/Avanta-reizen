# Nummerblokken voor migraties en ADR's

Parallelle threads mogen elkaar niet in de nummering vastzetten. Daarom krijgt elk domein vooraf een vast blok;
gaten zijn toegestaan. **Nooit "het volgende vrije nummer" nemen**: pak het volgende nummer binnen het blok van je
eigen domein. De coördinator deelt de blokken uit bij de start van een thread; een thread kiest of wijzigt er zelf geen.

## Migraties (`backend/database/migrations/NNNN_naam.php`)

`MigrationConventionsTest` eist: nummers uniek en oplopend, elk nummer valt in een blok uit deze tabel, en
`database/laatste-migratie.txt` noemt het bestand met het hoogste nummer. Een nieuw blok of een uitbreiding gaat via
een PR die alleen dit bestand (en de test) raakt. Regels van de tabel hebben de vorm `| 0019–0029 | …`; de test leest ze.

| Blok | Domein (map in `backend/app/Domains/`) | Stand |
|---|---|---|
| 0001–0018 | Kern en alle domeinen tot 12-12 (Identity, Settings, Media, Trips, Guides, Persons, Bookings, Cms, Queue, Retention, Monitoring, Pages/Blog/Redirects) | gebruikt, gesloten |
| 0019–0029 | Contact, berichten en aanmelden, betalingen en Mollie (2.B5–2.B7); 0019 contact_messages, 0020 payments, 0021 online_payments | in gebruik |
| 0030–0049 | Kern: Identity, Settings, Audit, System, Users, Account; 0030 cache | in gebruik |
| 0050–0069 | Publieke site en publieke API (`PublicSite`, reisaanbod, zoeken) | vrij |
| 0070–0089 | WordPress-import (`Import`) | vrij |
| 0090–0109 | Betalingen en Mollie, vervolg als 0019–0029 vol zit (`Payments`) | vrij |
| 0110–0129 | Infobrief (`Infobrief`) | vrij |
| 0130–0149 | Deelnemerslijsten en dashboard (`Lists`, `Dashboard`) | vrij |
| 0150–0169 | Reizigersaccount (`Traveller`) | vrij |
| 0170–0189 | Monitoring en bewaking (`Monitoring`) | vrij |
| 0190–0219 | Reserve; alleen op uitdrukkelijke toewijzing van de coördinator | vrij |
| 0220–0229 | Herstel na de audit van 28-12: aanmeldingen, betalingen, reizen; 0220 failure_reason op media | in gebruik |
| 0230–0239 | Herstel na de audit van 28-12: deelnemers, AVG, inloggen; 0230 invite_tokens | in gebruik |
| 0240–0249 | Import, doorverwijzingen en publieke site, herstel na de audit van 28-12 (`Import`, `Trips`); 0240 reis zonder reisleider, 0241 import_records | in gebruik |
| 0250–0299 | Reserve; alleen op uitdrukkelijke toewijzing van de coördinator | vrij |

De mapnamen zonder bestaande map (`Contact`, `PublicSite`, `Import`, `Payments`, `Infobrief`, `Lists`, `Dashboard`,
`Traveller`) zijn voorstellen; het blok hoort bij het domein, niet bij de naam.

## ADR's (`docs/adr/NNNN-titel.md`)

0001–0010 bestaan. Per thread een vast blok van 5 (kern 9), bij de start meegegeven door de coördinator. Binnen het
blok gaan nummers op volgorde; de index in `docs/adr/README.md` krijgt bij een conflict beide regels.
Regels van deze tabel beginnen met `ADR`, zodat de migratietest ze negeert.

| Blok | Domein | Stand |
|---|---|---|
| ADR 0001–0010 | Besluiten tot 12-12 | gebruikt |
| ADR 0011–0019 | Kern | vrij |
| ADR 0020–0024 | Contact en berichten | vrij |
| ADR 0025–0029 | Publieke site en API | vrij |
| ADR 0030–0034 | WordPress-import | vrij |
| ADR 0035–0039 | Betalingen en Mollie | vrij |
| ADR 0040–0044 | Infobrief | vrij |
| ADR 0045–0049 | Deelnemerslijsten en dashboard | vrij |
| ADR 0050–0054 | Reizigersaccount | vrij |
| ADR 0055–0059 | Monitoring | vrij |
| ADR 0060–0099 | Reserve | vrij |

## Conflicten

- `laatste-migratie.txt` en de ADR-index: houd de hoogste waarde van beide kanten. Verschuif nooit je eigen nummer.
- Gedeelde lijsten (menu, routeconfig, `ops/web/spa-paths.conf`, inventaris): houd beide regels.
