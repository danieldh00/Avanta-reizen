# Stand per PR (ombouw naar Laravel + Vue)

Elke PR van de ombouw die **niet** van de kernthread komt, legt zijn stand vast in een eigen bestand in deze map in
plaats van in `docs/STAND.md`. Zo geven parallelle PR's geen merge-conflicten. `docs/STAND.md` werkt alleen de
kernthread bij; wat daar moet veranderen (*Nu*, *Volgende*, *Open voor Daniël*), meld je aan de kernthread.

## Bestand

Naam: `docs/stand/<pakket>-<korte-naam>.md`, bijvoorbeeld `docs/stand/2.A1-instellingen.md`. Eén bestand per PR; een
vervolg-PR op hetzelfde pakket krijgt een eigen bestand (`2.A1-instellingen-deel-2.md`). Een bestaand bestand pas je
niet meer aan.

```markdown
# 2.A1 Instellingen

- **Wat**: één tot drie zinnen, wat er nu werkt.
- **Thread**: inhoud | mensen | ops | kern
- **Migraties**: 0005_create_settings_table (of: geen)

## Snelheid
Alleen als de PR een scherm of bundel raakt: grootte van het nieuwe stuk bundel (`npm run build`), aantal verzoeken.

## Open voor Daniël
Alleen als Daniël iets moet doen (instelling, besluit). Anders weglaten.
```

Het PR-nummer staat niet in het bestand: `git log --follow docs/stand/<bestand>` geeft het. Bestanden met alleen
`.md` laten geen CI of review draaien.
