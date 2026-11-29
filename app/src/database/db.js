// @ts-check
/**
 * Databaseverbinding (PostgreSQL) en het uitvoeren van de migraties.
 */
const { Pool } = require('pg');
const { MIGRATIONS } = require('./migrations');
const { asError } = require('../shared/errors');

/** Standaard wachttijd (ms) op een verbinding uit de pool of een nieuwe verbinding met PostgreSQL. */
const DEFAULT_CONNECT_TIMEOUT_MS = 5000;
/** Na zoveel ms zonder gebruik wordt een verbinding in de pool gesloten. */
const IDLE_TIMEOUT_MS = 30000;
/** Standaard tijdslimiet (ms) voor één query; daarna breekt PostgreSQL hem af en komt de verbinding weer vrij. */
const DEFAULT_STATEMENT_TIMEOUT_MS = 30000;
/** Naam waaronder de app in PostgreSQL te zien is (`pg_stat_activity`), om haar verbindingen te herkennen. */
const APPLICATION_NAME = 'avanta-app';

/**
 * Leest een positief geheel getal uit een omgevingsvariabele.
 * @param {string|undefined} value Waarde uit de omgeving.
 * @param {number} fallback Standaardwaarde bij een lege of ongeldige waarde.
 * @returns {number} Het getal.
 */
const positiveInteger = (value, fallback) => {
  const number = Number(value);
  return Number.isInteger(number) && number > 0 ? number : fallback;
};

/**
 * Instellingen voor de pool. Zonder `connectionTimeoutMillis` wacht een verzoek eindeloos als de database weg is of de
 * pool vol zit; nu faalt het na enkele seconden met een fout (500) en blijft de app bereikbaar. Zonder
 * `statement_timeout` houdt een query die blijft hangen een verbinding bezet; nu breekt PostgreSQL hem na de limiet af.
 * @param {string} connectionString Verbindings-URL.
 * @param {Record<string, string | undefined>} [env] Omgeving (standaard `process.env`): `DATABASE_POOL_SIZE`,
 *   `DATABASE_CONNECT_TIMEOUT_MS`, `DATABASE_STATEMENT_TIMEOUT_MS`.
 * @returns {object} Opties voor `new Pool()`.
 */
function poolOptions(connectionString, env = process.env) {
  return {
    connectionString,
    max: positiveInteger(env.DATABASE_POOL_SIZE, 10),
    connectionTimeoutMillis: positiveInteger(env.DATABASE_CONNECT_TIMEOUT_MS, DEFAULT_CONNECT_TIMEOUT_MS),
    idleTimeoutMillis: IDLE_TIMEOUT_MS,
    statement_timeout: positiveInteger(env.DATABASE_STATEMENT_TIMEOUT_MS, DEFAULT_STATEMENT_TIMEOUT_MS),
    application_name: APPLICATION_NAME,
  };
}

/**
 * Maakt een verbinding met PostgreSQL.
 * @param {string|undefined} connectionString Verbindings-URL (DATABASE_URL); ontbreekt hij, dan volgt een fout.
 * @param {{statementTimeoutMs?: number}} [options] `statementTimeoutMs`: eigen tijdslimiet per query; `0` = geen limiet.
 *   De opdrachtregel (back-up, sleutelrotatie, testdata, import) geeft `0` mee: die doet bewust lang werk.
 * @returns {{query: Function, transaction: Function, migrate: Function, close: Function, pool: Pool}} De database.
 */
function createDatabase(connectionString, options = {}) {
  if (!connectionString) throw new Error('DATABASE_URL ontbreekt');
  const settings = /** @type {any} */ (poolOptions(connectionString));
  // Als tekst: de pg-bibliotheek stuurt het getal 0 niet mee, en dan zou een limiet op de rol of de database blijven gelden.
  if (options.statementTimeoutMs !== undefined) settings.statement_timeout = String(options.statementTimeoutMs);
  const pool = new Pool(settings);
  // Een verbinding die in rust wegvalt (herstart van PostgreSQL) mag het proces niet laten crashen; de pool maakt bij
  // het volgende verzoek een nieuwe. Alleen de foutcode loggen, nooit de verbindings-URL.
  pool.on('error', (error) => console.error(`database: verbinding in rust weggevallen (${error.code || 'onbekend'})`));

  /**
   * Voert één query uit met gebonden parameters.
   * @param {string} sql SQL met $1, $2, ...
   * @param {Array} [params] Parameters.
   * @returns {Promise<object[]>} De rijen.
   */
  const query = async (sql, params = []) => (await pool.query(sql, params)).rows;

  /**
   * Een verbinding die in gebruik is en wegvalt meldt dat met een `error`-event. Zonder luisteraar stopt Node het hele
   * proces; de fout komt al bij de aanroeper terecht via de query die op dat moment liep, dus hier valt niets te doen.
   */
  const ignoreConnectionError = () => {};

  /**
   * Draait een transactie terug. Lukt dat niet (de verbinding is weggevallen), dan komt die fout terug in plaats van
   * een exception: de aanroeper gooit zijn eigen, oorspronkelijke fout en geeft de verbinding als kapot terug aan de pool.
   * @param {import('pg').PoolClient} client Verbinding met een open transactie.
   * @returns {Promise<(Error|undefined)>} De fout van de ROLLBACK, of niets als het lukte.
   */
  const rollback = async (client) => {
    try {
      await client.query('ROLLBACK');
      return undefined;
    } catch (rollbackError) {
      return /** @type {Error} */ (rollbackError);
    }
  };

  /**
   * Voert een functie uit binnen één transactie; bij een fout wordt alles teruggedraaid.
   * @param {(client: {query: Function}) => Promise<*>} work Het werk, krijgt een client met query().
   * @returns {Promise<*>} Wat het werk teruggeeft.
   */
  const transaction = async (work) => {
    const client = await pool.connect();
    /** @type {(Error|undefined)} */
    let broken;
    client.on('error', ignoreConnectionError);
    try {
      await client.query('BEGIN');
      const result = await work({ query: async (sql, params = []) => (await client.query(sql, params)).rows });
      await client.query('COMMIT');
      return result;
    } catch (error) {
      // De oorspronkelijke fout gaat naar de aanroeper, ook als de ROLLBACK zelf mislukt.
      broken = await rollback(client);
      throw error;
    } finally {
      client.removeListener('error', ignoreConnectionError);
      // Met een fout erbij sluit de pool deze verbinding in plaats van haar opnieuw uit te delen.
      client.release(broken);
    }
  };

  /**
   * Voert de migraties uit die nog niet zijn gedraaid (met een advisory lock tegen gelijktijdig starten).
   * @returns {Promise<number[]>} De nummers van de uitgevoerde migraties.
   */
  const migrate = async () => {
    const client = await pool.connect();
    const applied = [];
    /** @type {(Error|undefined)} */
    let broken;
    client.on('error', ignoreConnectionError);
    try {
      // Een migratie mag langer duren dan een gewone query (grote tabel, nieuwe index); alleen op deze verbinding.
      await client.query('SET statement_timeout = 0');
      await client.query('SELECT pg_advisory_lock(727001)');
      await client.query('CREATE TABLE IF NOT EXISTS schema_migrations (id INTEGER PRIMARY KEY, name TEXT NOT NULL, applied_at TIMESTAMPTZ NOT NULL DEFAULT now())');
      const done = new Set((await client.query('SELECT id FROM schema_migrations')).rows.map((row) => row.id));
      for (const migration of MIGRATIONS) {
        if (done.has(migration.id)) continue;
        await client.query('BEGIN');
        try {
          await client.query(migration.sql);
          await client.query('INSERT INTO schema_migrations (id, name) VALUES ($1, $2)', [migration.id, migration.name]);
          await client.query('COMMIT');
          applied.push(migration.id);
        } catch (error) {
          broken = await rollback(client);
          throw new Error(`migratie ${migration.id} (${migration.name}) mislukt: ${asError(error).message}`, { cause: error });
        }
      }
    } finally {
      await client.query('SELECT pg_advisory_unlock(727001)').catch(() => {});
      await client.query('RESET statement_timeout').catch(() => {});
      client.removeListener('error', ignoreConnectionError);
      client.release(broken);
    }
    return applied;
  };

  /**
   * Sluit alle verbindingen.
   * @returns {Promise<void>}
   */
  const close = () => pool.end();

  return { query, transaction, migrate, close, pool };
}

module.exports = { createDatabase, poolOptions, DEFAULT_CONNECT_TIMEOUT_MS, DEFAULT_STATEMENT_TIMEOUT_MS, APPLICATION_NAME };
