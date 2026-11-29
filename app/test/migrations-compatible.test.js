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

/** Uitleg per soort brekende stap, zoals de test hem bij een treffer geeft. */
const REASONS = {
  dropObject: 'tabel, view of ander object weghalen (de vorige versie leest het nog)',
  dropColumn: 'kolom weghalen (de vorige versie leest hem nog)',
  dropConstraint: 'constraint of index weghalen (de vorige versie kan erop steunen, bijv. ON CONFLICT)',
  dropDefault: 'standaardwaarde weghalen (INSERT van de vorige versie rekent erop)',
  rename: 'hernoemen (de vorige versie zoekt de oude naam)',
  changeType: 'type van een kolom wijzigen',
  setNotNull: 'bestaande kolom verplicht maken (de vorige versie laat hem soms leeg)',
  requiredColumn: 'nieuwe verplichte kolom zonder DEFAULT (INSERT van de vorige versie mislukt)',
};

/** `ADD` gevolgd door een van deze woorden voegt een constraint toe, geen kolom. */
const ADD_CONSTRAINT_WORDS = /^ADD\s+(?:CONSTRAINT|PRIMARY|UNIQUE|CHECK|FOREIGN|EXCLUDE)\b/i;

/**
 * Splitst tekst op een scheidingsteken dat buiten haakjes staat, zodat `NUMERIC(10,2)` of `CHECK (x IN (1, 2))` heel
 * blijft.
 * @param {string} text De tekst.
 * @param {string} separator Eén teken, bijvoorbeeld `,` of `;`.
 * @returns {string[]} De delen, zonder witruimte eromheen en zonder lege delen.
 */
function splitOutsideParentheses(text, separator) {
  const parts = [];
  let depth = 0;
  let start = 0;
  for (let index = 0; index < text.length; index += 1) {
    if (text[index] === '(') depth += 1;
    else if (text[index] === ')') depth -= 1;
    else if (depth === 0 && text[index] === separator) {
      parts.push(text.slice(start, index));
      start = index + 1;
    }
  }
  parts.push(text.slice(start));
  return parts.map((part) => part.trim()).filter(Boolean);
}

/**
 * Beoordeelt één actie uit een `ALTER TABLE`-opdracht. In PostgreSQL is het woord `COLUMN` optioneel, dus
 * `DROP naam`, `ADD naam type` en `ALTER naam TYPE` tellen ook.
 * @param {string} action Bijvoorbeeld `DROP COLUMN old_price` of `ADD code TEXT NOT NULL`.
 * @returns {string|null} De uitleg bij een brekende actie, anders null.
 */
function judgeAlterTableAction(action) {
  if (/^DROP\s+CONSTRAINT\b/i.test(action)) return REASONS.dropConstraint;
  if (/^DROP\b/i.test(action)) return REASONS.dropColumn;
  if (/^ADD\b/i.test(action) && !ADD_CONSTRAINT_WORDS.test(action)) {
    const required = /\bNOT\s+NULL\b/i.test(action) && !/\b(?:DEFAULT|GENERATED)\b/i.test(action);
    return required ? REASONS.requiredColumn : null;
  }
  const alterColumn = /^ALTER\s+(?:COLUMN\s+)?\S+\s+(.*)$/is.exec(action);
  if (!alterColumn) return null;
  const change = alterColumn[1];
  if (/^(?:SET\s+DATA\s+)?TYPE\b/i.test(change)) return REASONS.changeType;
  if (/^SET\s+NOT\s+NULL\b/i.test(change)) return REASONS.setNotNull;
  if (/^DROP\s+DEFAULT\b/i.test(change)) return REASONS.dropDefault;
  return null;
}

/**
 * Beoordeelt één SQL-opdracht (tekst tussen puntkomma's). Een `ALTER TABLE` mag ook binnen een `DO $$ … $$`-blok staan.
 * @param {string} statement De opdracht, zonder commentaar en tekstwaarden.
 * @returns {string[]} Uitleg per brekende stap.
 */
function judgeStatement(statement) {
  const found = [];
  if (/\bRENAME\b/i.test(statement)) found.push(REASONS.rename);
  if (/\bDROP\s+INDEX\b/i.test(statement)) found.push(REASONS.dropConstraint);
  else if (/(?:^|\bBEGIN\s+|\bTHEN\s+)DROP\s+\w+/i.test(statement)) found.push(REASONS.dropObject);
  const alterTable = /\bALTER\s+TABLE\s+(?:IF\s+EXISTS\s+)?(?:ONLY\s+)?\S+\s+([\s\S]*)$/i.exec(statement);
  if (alterTable) {
    for (const action of splitOutsideParentheses(alterTable[1], ',')) {
      const reason = judgeAlterTableAction(action);
      if (reason && reason !== REASONS.rename) found.push(reason);
    }
  }
  return found;
}

/**
 * Zoekt in een migratie de stappen die de vorige versie van de code kunnen breken.
 * @param {string} sql De SQL van een migratie.
 * @returns {string[]} Uitleg per gevonden stap (elke soort één keer); leeg als de migratie alleen toevoegt.
 */
function findBreakingSteps(sql) {
  const statements = splitOutsideParentheses(stripCommentsAndStrings(sql), ';');
  return [...new Set(statements.flatMap(judgeStatement))];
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
    ALTER TABLE trips ADD CONSTRAINT trips_price_check CHECK (price >= 0) NOT VALID;
    ALTER TABLE trips ADD UNIQUE (slug), ADD extra TEXT, ALTER COLUMN note SET DEFAULT '', ALTER note DROP NOT NULL;
    DO $$ BEGIN IF NOT EXISTS (SELECT 1) THEN CREATE TABLE extra (id INT); END IF; END $$;`), []);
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
    ['kolom weghalen (de vorige versie leest hem nog)']);
  assert.equal(findBreakingSteps("-- it's\nDO $$ BEGIN ALTER TABLE trips RENAME TO journeys; END $$;").length, 1);
});

test('migraties: elke brekende stap wordt herkend', () => {
  const cases = {
    'ALTER TABLE trips DROP COLUMN old_price': 'kolom weghalen',
    'ALTER TABLE trips DROP old_price': 'kolom weghalen',
    'DROP TABLE IF EXISTS old_notes': 'object weghalen',
    'DROP VIEW IF EXISTS trip_overview': 'object weghalen',
    'ALTER TABLE trips ALTER COLUMN price DROP DEFAULT': 'standaardwaarde weghalen',
    'ALTER TABLE trips DROP CONSTRAINT trips_price_check': 'constraint of index weghalen',
    'DROP INDEX IF EXISTS trip_guides_trip_key': 'constraint of index weghalen',
    'ALTER TABLE trips RENAME COLUMN title TO name': 'hernoemen',
    'ALTER TABLE trips RENAME TO journeys': 'hernoemen',
    'ALTER TABLE trips ALTER COLUMN price TYPE NUMERIC': 'type van een kolom',
    'ALTER TABLE trips ALTER COLUMN price SET DATA TYPE NUMERIC': 'type van een kolom',
    'ALTER TABLE trips ALTER price TYPE NUMERIC': 'type van een kolom',
    'ALTER TABLE trips ALTER title SET NOT NULL': 'verplicht maken',
    'ALTER TABLE trips ADD code TEXT NOT NULL': 'zonder DEFAULT',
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
