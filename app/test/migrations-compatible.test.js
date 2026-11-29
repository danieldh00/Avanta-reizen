/**
 * Tests zonder database die bewaken dat elke nieuwe migratie ook werkt met de vorige versie van de code
 * (`docs/ARCHITECTUUR.md`, §3, *Achterwaarts compatibel*). Mislukt een update, dan zet het updatescript de vorige
 * versie terug, maar de database niet: die oude code draait dan op het nieuwe schema. Een migratie mag daarom in één
 * stap alleen toevoegen (expand); iets weghalen, hernoemen of strenger maken (contract) mag pas in een latere release,
 * als geen code op `main` het oude meer gebruikt. Zo'n migratie zegt dat met een veld `contract` met de reden.
 */
const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { MIGRATIONS_DIR } = require('../src/database/migrations');

/** Migraties tot en met dit nummer stonden al op `main` vóór de regel en veranderen nooit meer. */
const LAST_MIGRATION_BEFORE_RULE = 35;

/**
 * Stappen die de vorige versie van de code kunnen breken, met de uitleg die de test bij een treffer geeft.
 * @type {{ pattern: RegExp, reason: string }[]}
 */
const BREAKING_STEPS = [
  { pattern: /\bDROP\s+(?:COLUMN|TABLE)\b/i, reason: 'kolom of tabel weghalen (de vorige versie leest hem nog)' },
  { pattern: /\bDROP\s+(?:CONSTRAINT|INDEX)\b/i, reason: 'constraint of index weghalen (de vorige versie kan erop steunen, bijv. ON CONFLICT)' },
  { pattern: /\bRENAME\b/i, reason: 'hernoemen (de vorige versie zoekt de oude naam)' },
  { pattern: /\bALTER\s+COLUMN\s+\w+\s+(?:SET\s+DATA\s+)?TYPE\b/i, reason: 'type van een kolom wijzigen' },
  { pattern: /\bSET\s+NOT\s+NULL\b/i, reason: 'bestaande kolom verplicht maken (de vorige versie laat hem soms leeg)' },
];

/**
 * Haalt commentaar en tekst tussen enkele aanhalingstekens uit SQL, zodat een woord als RENAME in een uitleg of een
 * waarde geen treffer geeft. Eén doorloop met alternatieven, zodat `--` binnen een tekstwaarde geen commentaar wordt en
 * een aanhalingsteken in commentaar geen tekstwaarde opent. De inhoud van `$$ … $$`-blokken blijft staan: die SQL draait
 * ook en wordt dus gecontroleerd.
 * @param {string} sql De SQL van een migratie.
 * @returns {string} De SQL zonder commentaar en zonder tekstwaarden.
 */
function stripCommentsAndStrings(sql) {
  return sql.replace(/'(?:[^']|'')*'|--[^\n]*|\/\*[\s\S]*?\*\//g, (match) => (match.startsWith("'") ? "''" : ' '));
}

/**
 * Geeft per `ADD COLUMN` de kolomdefinitie: de tekst tot de eerstvolgende komma of puntkomma buiten haakjes, zodat
 * `NUMERIC(10,2) NOT NULL` of `CHECK (x IN (1, 2))` heel blijft.
 * @param {string} code SQL zonder commentaar en tekstwaarden.
 * @returns {string[]} De kolomdefinities.
 */
function addColumnDefinitions(code) {
  const definitions = [];
  for (const match of code.matchAll(/\bADD\s+COLUMN\b/gi)) {
    let depth = 0;
    let end = match.index;
    while (end < code.length) {
      const character = code[end];
      if (character === '(') depth += 1;
      else if (character === ')') depth -= 1;
      if (depth < 0 || (depth === 0 && (character === ',' || character === ';'))) break;
      end += 1;
    }
    definitions.push(code.slice(match.index, end));
  }
  return definitions;
}

/**
 * Zoekt in een migratie de stappen die de vorige versie van de code kunnen breken.
 * @param {string} sql De SQL van een migratie.
 * @returns {string[]} Uitleg per gevonden stap; leeg als de migratie alleen toevoegt.
 */
function findBreakingSteps(sql) {
  const code = stripCommentsAndStrings(sql);
  const found = BREAKING_STEPS.filter((step) => step.pattern.test(code)).map((step) => step.reason);
  // Een nieuwe verplichte kolom zonder standaardwaarde laat elke INSERT van de vorige versie mislukken.
  for (const segment of addColumnDefinitions(code)) {
    if (/\bNOT\s+NULL\b/i.test(segment) && !/\bDEFAULT\b/i.test(segment) && !/\bGENERATED\b/i.test(segment)) {
      found.push('nieuwe verplichte kolom zonder DEFAULT (INSERT van de vorige versie mislukt)');
    }
  }
  return found;
}

/**
 * Leest de migratiebestanden met hun nummer, SQL en eventuele reden voor een contract-stap.
 * @returns {{ fileName: string, id: number, sql: string, contract: unknown }[]} De migraties op volgorde.
 */
function readMigrationFiles() {
  return fs.readdirSync(MIGRATIONS_DIR).filter((fileName) => fileName.endsWith('.js')).sort().map((fileName) => {
    // Alleen bestanden uit de eigen migratiemap, net als de lader in `database/migrations.js`.
    // eslint-disable-next-line security/detect-non-literal-require
    const migration = require(path.join(MIGRATIONS_DIR, fileName));
    return { fileName, id: migration.id, sql: migration.sql, contract: migration.contract };
  });
}

test('migraties: een nieuwe migratie werkt ook met de vorige versie van de code, of noemt de reden in contract', () => {
  for (const migration of readMigrationFiles().filter((item) => item.id > LAST_MIGRATION_BEFORE_RULE)) {
    const breaking = findBreakingSteps(migration.sql);
    if (migration.contract !== undefined) {
      assert.ok(typeof migration.contract === 'string' && migration.contract.trim().length >= 20,
        `${migration.fileName}: contract moet een reden zijn (welke release haalde het laatste gebruik weg)`);
      continue;
    }
    assert.deepEqual(breaking, [], `${migration.fileName} breekt de vorige versie: ${breaking.join('; ')}. ` +
      'Splits in toevoegen nu en weghalen in een latere release, of geef een veld contract met de reden ' +
      '(docs/ARCHITECTUUR.md, §3).');
  }
});

test('migraties: alleen toevoegen geeft geen treffer', () => {
  assert.deepEqual(findBreakingSteps(`
    CREATE TABLE notes (id BIGSERIAL PRIMARY KEY, body TEXT NOT NULL);
    ALTER TABLE trips ADD COLUMN note TEXT, ADD COLUMN active BOOLEAN NOT NULL DEFAULT true;
    ALTER TABLE trips ADD COLUMN amount NUMERIC(10,2) NOT NULL DEFAULT 0, ADD COLUMN size INT CHECK (size IN (1, 2));
    ALTER TABLE trips ADD COLUMN slug_lower TEXT NOT NULL GENERATED ALWAYS AS (lower(slug)) STORED;
    CREATE INDEX notes_body_idx ON notes (body);
    ALTER TABLE trips ADD CONSTRAINT trips_price_check CHECK (price >= 0) NOT VALID;`), []);
});

test('migraties: commentaar en tekstwaarden tellen niet mee', () => {
  assert.deepEqual(findBreakingSteps(`
    -- Later: DROP COLUMN old_name en RENAME naar new_name.
    /* SET NOT NULL volgt in een volgende release */
    INSERT INTO settings (key, value) VALUES ('uitleg', 'DROP TABLE is hier tekst, geen opdracht');
    INSERT INTO settings (key, value) VALUES ('streepjes', 'a -- b'), ('it''s', 'RENAME niet');`), []);
});

test('migraties: een aanhalingsteken of streepjes in tekst verbergen de SQL erna niet', () => {
  assert.deepEqual(findBreakingSteps("INSERT INTO notes (body) VALUES ('a -- b'); ALTER TABLE trips DROP COLUMN old_price;"),
    ['kolom of tabel weghalen (de vorige versie leest hem nog)']);
  assert.equal(findBreakingSteps("-- it's\nDO $$ BEGIN ALTER TABLE trips RENAME TO journeys; END $$;").length, 1);
});

test('migraties: elke brekende stap wordt herkend', () => {
  const cases = {
    'ALTER TABLE trips DROP COLUMN old_price': 'kolom of tabel weghalen',
    'DROP TABLE IF EXISTS old_notes': 'kolom of tabel weghalen',
    'ALTER TABLE trips DROP CONSTRAINT trips_price_check': 'constraint of index weghalen',
    'DROP INDEX IF EXISTS trip_guides_trip_key': 'constraint of index weghalen',
    'ALTER TABLE trips RENAME COLUMN title TO name': 'hernoemen',
    'ALTER TABLE trips RENAME TO journeys': 'hernoemen',
    'ALTER TABLE trips ALTER COLUMN price TYPE NUMERIC': 'type van een kolom',
    'ALTER TABLE trips ALTER COLUMN price SET DATA TYPE NUMERIC': 'type van een kolom',
    'ALTER TABLE trips ALTER COLUMN title SET NOT NULL': 'verplicht maken',
    'ALTER TABLE trips ADD COLUMN code TEXT NOT NULL': 'zonder DEFAULT',
    'ALTER TABLE trips ADD COLUMN price NUMERIC(10,2) NOT NULL': 'zonder DEFAULT',
    'ALTER TABLE trips ADD COLUMN size INT CHECK (size IN (1, 2)) NOT NULL, ADD COLUMN note TEXT': 'zonder DEFAULT',
  };
  for (const [sql, expected] of Object.entries(cases)) {
    const found = findBreakingSteps(sql);
    assert.equal(found.length, 1, sql);
    assert.ok(found[0].includes(expected), `${sql}: ${found[0]}`);
  }
});
