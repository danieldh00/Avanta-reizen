// @ts-check
/**
 * Personen van het CRM (tabel `persons`): één persoon, meerdere aanmeldingen. Bijzondere en identiteitsgegevens staan
 * per categorie versleuteld in een eigen blok (zie `docs/OPZET-CRM.md` §3), met AAD `persons:<blok>:<id>` zodat een
 * blok niet naar een ander record te kopiëren is. Ontdubbelen gaat met `match_key`: een HMAC over het e-mailadres en
 * de geboortedatum, zodat zoeken kan zonder de geboortedatum leesbaar op te slaan.
 *
 * Een openbaar formulier mag nooit gegevens van een bestaande persoon overschrijven: bij een gelijke `match_key`
 * worden alleen lege velden aangevuld. Wijkt een ingevuld veld af, of klopt alleen het e-mailadres, dan komt er een
 * nieuwe persoon met `duplicate_of` (mogelijk dubbel) en beslist kantoor.
 */
const crypto = require('node:crypto');
const { createVault } = require('../security/vault');
const { FIELDS, CONSENT_TEXT_VERSION } = require('../booking/fields');
const { asError } = require('../shared/errors');

/** Velden die leesbaar in `persons` staan (NAW en contact). */
const PLAIN_FIELDS = ['gender', 'first_names', 'call_name', 'last_name', 'email', 'mobile', 'phone', 'street', 'postal_code', 'city', 'occupation'];

/** De versleutelde blokken en welke formuliervelden erin horen. */
const BLOCKS = {
  identity_data: ['birth_date', 'nationality', 'document_type', 'document_number', 'document_valid_until'],
  special_data: ['church'],
  health_data: ['particulars'],
  emergency_data: ['emergency_phone'],
  guardian_data: ['guardian_name', 'guardian_relation', 'guardian_email', 'guardian_phone'],
};

/** Welk recht nodig is om een blok in te zien (`crm/rights.js`). */
const BLOCK_RIGHTS = {
  identity_data: 'gegevens.identiteit',
  special_data: 'gegevens.religie',
  health_data: 'gegevens.gezondheid',
  emergency_data: 'gegevens.gezondheid',
  // Net als het noodnummer: wie in een noodgeval moet bellen, heeft ook de ouder van een minderjarige deelnemer nodig.
  guardian_data: 'gegevens.gezondheid',
};

/** Toestemming die bij een blok met bijzondere gegevens (art. 9) hoort. */
const BLOCK_CONSENTS = { special_data: 'art9_religie', health_data: 'art9_gezondheid' };

/** Soort toestemming van de ouder of voogd voor de aanmelding van een deelnemer onder de 16 (migratie 29). */
const GUARDIAN_CONSENT = 'ouder_voogd';

/** Advisory lock (eerste sleutel) rond het zoeken en aanmaken van een persoon, tegen dubbel aanmaken bij gelijktijdige aanmeldingen. */
const PERSON_LOCK = 727010;

/** Hoogstens zoveel personen met dezelfde match_key vergelijken bij een aanmelding. */
const MAX_CANDIDATES = 20;

/** Tekstversie voor toestemmingen die uit een aanmelding van vóór de losse vinkjes komen (één vinkje voor alles). */
const LEGACY_TEXT_VERSION = 'oud-formulier';

/**
 * Tekstversie van art. 9-toestemmingen die een eerdere versie bij het omzetten van oude aanmeldingen vastlegde (het oude
 * formulier vroeg die niet los). Nieuwe regels komen er niet meer bij; `purgeLegacyArt9` wist de bijbehorende gegevens.
 */
const LEGACY_ART9_TEXT_VERSION = 'oud-formulier, geen losse art. 9-toestemming';

/** Auditactie per persoon bij het wissen van art. 9-gegevens uit het oude formulier (`purgeLegacyArt9`, bevinding A10). */
const LEGACY_ART9_PURGE_ACTION = 'deelnemer.art9-oud-formulier.gewist';

/**
 * Normaliseert een waarde om twee invoeren te vergelijken: hoofdletterongevoelig, witruimte samengevoegd.
 * @param {*} value Waarde.
 * @returns {string} Genormaliseerde tekst.
 */
function comparable(value) {
  return String(value ?? '').trim().replace(/\s+/g, ' ').toLowerCase();
}

/**
 * Maakt het hulpmiddel voor personen.
 * @param {{vault: {seal: Function, open: Function, deriveKey: Function, previousKeys?: Buffer[]}}} options De kluis (`security/vault.js`).
 * @returns {any} Functies voor de opslag van personen.
 */
function createPersons(options) {
  const { vault } = options;
  const matchSecret = vault.deriveKey('persons:match');
  // Na een sleutelrotatie: de match_key's van vóór de rotatie (nog niet herberekend door security/key-rotation.js)
  // blijven vindbaar met de afgeleide sleutels van de vorige hoofdsleutels.
  const previousMatchSecrets = (vault.previousKeys || []).map((previousKey) => createVault(previousKey).deriveKey('persons:match'));

  /**
   * Berekent de match_key met een bepaalde afgeleide sleutel.
   * @param {Buffer} secret HMAC-sleutel.
   * @param {string} email E-mailadres.
   * @param {string} birthDate Geboortedatum (jjjj-mm-dd), mag leeg zijn.
   * @returns {string} HMAC-SHA256 in hex.
   */
  const matchKeyWith = (secret, email, birthDate) => crypto.createHmac('sha256', secret)
    .update(`${comparable(email)}\n${String(birthDate || '').trim()}`)
    .digest('hex');

  /**
   * Berekent de sleutel om dezelfde persoon terug te vinden (met de huidige hoofdsleutel).
   * @param {string} email E-mailadres.
   * @param {string} birthDate Geboortedatum (jjjj-mm-dd), mag leeg zijn.
   * @returns {string} HMAC-SHA256 in hex.
   */
  const matchKey = (email, birthDate) => matchKeyWith(matchSecret, email, birthDate);

  /**
   * Alle sleutels waaronder dezelfde persoon kan staan: de huidige en die van vóór een sleutelrotatie.
   * @param {string} email E-mailadres.
   * @param {string} birthDate Geboortedatum.
   * @returns {string[]} match_key's, huidige eerst.
   */
  const matchKeyCandidates = (email, birthDate) => [matchKey(email, birthDate), ...previousMatchSecrets.map((secret) => matchKeyWith(secret, email, birthDate))];

  /**
   * De context (AAD) van een blok van één persoon.
   * @param {string} block Naam van het blok.
   * @param {number} personId Id van de persoon.
   * @returns {string} Context.
   */
  const contextOf = (block, personId) => `persons:${block}:${personId}`;

  /**
   * Versleutelt een blok; een blok zonder ingevulde velden wordt null (niets opslaan).
   * @param {string} block Naam van het blok.
   * @param {number} personId Id van de persoon.
   * @param {Record<string, string>} data Velden van het blok.
   * @returns {(string|null)} Versleutelde tekst of null.
   */
  const sealBlock = (block, personId, data) => {
    const filled = Object.fromEntries(Object.entries(data).filter(([, value]) => value));
    return Object.keys(filled).length ? vault.seal(filled, contextOf(block, personId)) : null;
  };

  /**
   * Ontsleutelt een blok van een persoon.
   * @param {string} block Naam van het blok.
   * @param {{id: number}} person De persoon met de versleutelde kolom.
   * @returns {Record<string, string>} De velden; leeg als het blok leeg is.
   */
  const openBlock = (block, person) => {
    if (!Object.hasOwn(BLOCKS, block)) throw new Error('onbekend blok');
    return person[block] ? vault.open(person[block], contextOf(block, person.id)) : {};
  };

  /**
   * Verdeelt de waarden van het aanmeldformulier over de leesbare velden en de blokken.
   * @param {Record<string, string>} values Gecontroleerde waarden (`booking/fields.js`).
   * @returns {{plain: Record<string, string>, blocks: Record<string, Record<string, string>>}} Verdeling.
   */
  const splitValues = (values) => {
    const plain = Object.fromEntries(PLAIN_FIELDS.map((name) => [name, String(values[name] || '')]));
    plain.email = plain.email.toLowerCase();
    plain.postal_code = plain.postal_code.toUpperCase();
    const blocks = Object.fromEntries(Object.entries(BLOCKS).map(([block, names]) => [block, Object.fromEntries(names.map((name) => [name, String(values[name] || '')]))]));
    return { plain, blocks };
  };

  /**
   * Voegt nieuwe gegevens samen met een bestaande persoon, maar alleen als niets wat al is ingevuld wordt overschreven.
   * @param {any} existing Bestaande persoon (met versleutelde blokken).
   * @param {{plain: any, blocks: any}} incoming Nieuwe gegevens.
   * @returns {({plain: any, blocks: any}|null)} De aangevulde gegevens, of null als er een ingevuld veld afwijkt of
   *   een blok van de bestaande persoon niet te openen is.
   */
  const mergeInto = (existing, incoming) => {
    let opened;
    try {
      opened = Object.fromEntries(Object.keys(BLOCKS).map((block) => [block, openBlock(block, existing)]));
    } catch {
      // Een blok dat niet te openen is (andere hoofdsleutel, beschadigd): niet samenvoegen, de aanmelding gaat gewoon door.
      console.error(`personen: blok van persoon ${existing.id} niet te openen; nieuwe aanmelding als mogelijk dubbel opgeslagen`);
      return null;
    }
    const plain = {};
    for (const name of PLAIN_FIELDS) {
      const current = existing[name] || '';
      const next = incoming.plain[name] || '';
      if (current && next && comparable(current) !== comparable(next)) return null;
      plain[name] = current || next;
    }
    const blocks = {};
    for (const block of Object.keys(BLOCKS)) {
      const current = opened[block];
      const merged = {};
      for (const name of BLOCKS[block]) {
        const before = current[name] || '';
        const next = incoming.blocks[block][name] || '';
        if (before && next && comparable(before) !== comparable(next)) return null;
        merged[name] = before || next;
      }
      blocks[block] = merged;
    }
    return { plain, blocks };
  };

  /**
   * Slaat een nieuwe persoon op.
   * @param {{query: Function}} client Transactie-client.
   * @param {{plain: any, blocks: any}} data Gegevens.
   * @param {string} key De match_key.
   * @param {(number|null)} duplicateOf Mogelijk dezelfde persoon als deze id.
   * @returns {Promise<number>} Id van de nieuwe persoon.
   */
  const insertPerson = async (client, data, key, duplicateOf) => {
    // Eerst het id, want de versleuteling van de blokken hoort bij dat id (AAD).
    const [{ id }] = await client.query("SELECT nextval(pg_get_serial_sequence('persons', 'id'))::int AS id");
    const { plain } = data;
    await client.query(
      `INSERT INTO persons (id, gender, first_names, call_name, last_name, email, mobile, phone, street, postal_code, city,
         occupation, match_key, identity_data, special_data, health_data, emergency_data, guardian_data, duplicate_of)
       VALUES ($1,$2,$3,$4,$5,$6,$7,$8,$9,$10,$11,$12,$13,$14,$15,$16,$17,$18,$19)`,
      [id, plain.gender, plain.first_names, plain.call_name, plain.last_name, plain.email, plain.mobile, plain.phone,
        plain.street, plain.postal_code, plain.city, plain.occupation, key,
        sealBlock('identity_data', id, data.blocks.identity_data), sealBlock('special_data', id, data.blocks.special_data),
        sealBlock('health_data', id, data.blocks.health_data), sealBlock('emergency_data', id, data.blocks.emergency_data),
        sealBlock('guardian_data', id, data.blocks.guardian_data), duplicateOf],
    );
    return id;
  };

  /**
   * Werkt een bestaande persoon bij met aangevulde gegevens.
   * @param {{query: Function}} client Transactie-client.
   * @param {number} id Id van de persoon.
   * @param {{plain: any, blocks: any}} data Aangevulde gegevens.
   * @returns {Promise<void>}
   */
  const updatePerson = async (client, id, data) => {
    const { plain } = data;
    await client.query(
      `UPDATE persons SET gender = $2, first_names = $3, call_name = $4, last_name = $5, email = $6, mobile = $7, phone = $8,
         street = $9, postal_code = $10, city = $11, occupation = $12, identity_data = $13, special_data = $14,
         health_data = $15, emergency_data = $16, guardian_data = $17, updated_at = now(), last_activity_at = now()
       WHERE id = $1`,
      [id, plain.gender, plain.first_names, plain.call_name, plain.last_name, plain.email, plain.mobile, plain.phone,
        plain.street, plain.postal_code, plain.city, plain.occupation,
        sealBlock('identity_data', id, data.blocks.identity_data), sealBlock('special_data', id, data.blocks.special_data),
        sealBlock('health_data', id, data.blocks.health_data), sealBlock('emergency_data', id, data.blocks.emergency_data),
        sealBlock('guardian_data', id, data.blocks.guardian_data)],
    );
  };

  /** De kolommen die nodig zijn om een bestaande persoon te vergelijken. */
  const PERSON_COLUMNS = `id, ${PLAIN_FIELDS.join(', ')}, ${Object.keys(BLOCKS).join(', ')}`;

  /**
   * Zoekt of maakt de persoon bij een aanmelding (in de transactie van de aanmelding).
   * @param {{query: Function}} client Transactie-client.
   * @param {Record<string, string>} values Gecontroleerde waarden van het aanmeldformulier.
   * @returns {Promise<{personId: number, outcome: ('nieuw'|'bestaand'|'mogelijk-dubbel')}>} De persoon en wat er gebeurde.
   */
  const savePerson = async (client, values) => {
    const incoming = splitValues(values);
    const key = matchKey(incoming.plain.email, incoming.blocks.identity_data.birth_date);
    // Slot per e-mailadres: twee gelijktijdige aanmeldingen van dezelfde persoon maken niet elk een eigen persoon.
    await client.query('SELECT pg_advisory_xact_lock($1, hashtext($2))', [PERSON_LOCK, incoming.plain.email]);
    // Eerst de oorspronkelijke persoon, daarna de al bestaande mogelijke dubbelen met dezelfde sleutel: wie twee keer
    // met hetzelfde nieuwe adres boekt, komt zo bij dat ene dubbel uit in plaats van steeds een nieuwe persoon te maken.
    const candidates = await client.query(
      `SELECT ${PERSON_COLUMNS}, duplicate_of FROM persons WHERE match_key = ANY($1::text[])
        ORDER BY (duplicate_of IS NOT NULL), id LIMIT $2 FOR UPDATE`,
      [matchKeyCandidates(incoming.plain.email, incoming.blocks.identity_data.birth_date), MAX_CANDIDATES],
    );
    for (const candidate of candidates) {
      const merged = mergeInto(candidate, incoming);
      if (merged) {
        await updatePerson(client, candidate.id, merged);
        return { personId: candidate.id, outcome: candidate.duplicate_of ? 'mogelijk-dubbel' : 'bestaand' };
      }
    }
    if (candidates.length) {
      const original = candidates[0].duplicate_of || candidates[0].id;
      return { personId: await insertPerson(client, incoming, key, original), outcome: 'mogelijk-dubbel' };
    }
    const [sameEmail] = await client.query(
      'SELECT id FROM persons WHERE lower(email) = $1 AND duplicate_of IS NULL ORDER BY id LIMIT 1',
      [incoming.plain.email],
    );
    const personId = await insertPerson(client, incoming, key, sameEmail ? sameEmail.id : null);
    return { personId, outcome: sameEmail ? 'mogelijk-dubbel' : 'nieuw' };
  };

  /**
   * Legt de toestemmingen van een aanmelding vast: altijd de voorwaarden, art. 9 alleen als het vinkje aan stond, en bij
   * een deelnemer onder de 16 de toestemming van de ouder of voogd. Heeft de ouder getekend (`consent_guardian`, alleen
   * mogelijk onder de grens, zie `booking/fields.js`), dan krijgen alle regels van deze aanmelding `given_by =
   * 'ouder_voogd'`; wie het was, staat in het blok `guardian_data` van de persoon.
   * @param {{query: Function}} client Transactie-client.
   * @param {{personId: number, bookingId: number, values: Record<string, string>, textVersion?: string, givenAt?: Date}} consent
   *   Persoon, aanmelding, de formulierwaarden en (bij het omzetten van oude aanmeldingen) de tekstversie en het tijdstip.
   * @returns {Promise<string[]>} De vastgelegde soorten.
   */
  const recordConsents = async (client, consent) => {
    const kinds = ['voorwaarden'];
    for (const field of FIELDS) {
      const { consentFor } = field;
      if (!consentFor) continue;
      const block = Object.keys(BLOCKS).find((name) => BLOCKS[name].includes(consentFor));
      if (block && consent.values[field.name] === 'ja' && consent.values[consentFor]) kinds.push(BLOCK_CONSENTS[block]);
    }
    const byGuardian = consent.values.consent_guardian === 'ja';
    if (byGuardian) kinds.push(GUARDIAN_CONSENT);
    await client.query(
      `INSERT INTO consents (person_id, booking_id, kind, text_version, given_at, given_by)
       SELECT $1, $2, kind, $4, coalesce($5::timestamptz, now()), $6 FROM unnest($3::text[]) AS kind`,
      [consent.personId, consent.bookingId, kinds, consent.textVersion || CONSENT_TEXT_VERSION, consent.givenAt || null,
        byGuardian ? 'ouder_voogd' : 'deelnemer'],
    );
    return kinds;
  };

  /**
   * Zet aanmeldingen van vóór de personen-tabel om: per aanmelding de persoon zoeken of maken, de identiteitsgegevens
   * en het noodnummer naar de blokken van de persoon en `bookings.sensitive_data` leeg. Art. 9-gegevens (kerkgenootschap,
   * bijzonderheden) gaan **niet** mee: het oude formulier vroeg daar geen losse toestemming voor, dus er is geen
   * grondslag (art. 9.2a AVG, bevinding A10). Ze verdwijnen met `sensitive_data`. Draait bij het starten, samen met
   * `purgeLegacyArt9` voor wat eerder wel is overgenomen; elke aanmelding in een eigen transactie, dus een onderbreking
   * is veilig. Een aanmelding die niet te ontsleutelen of op te slaan is blijft staan en wordt geteld.
   * @param {{query: Function, transaction: Function}} db Database.
   * @param {{batchSize?: number}} [settings] Aantal per ronde.
   * @returns {Promise<{converted: number, failed: number, purged: number, purgeFailed: number}>} Aantallen (nooit
   *   persoonsgegevens): omgezet, mislukt, personen bij wie overgenomen art. 9-gegevens zijn gewist, en personen bij wie
   *   dat wissen mislukte (opnieuw bij de volgende start).
   */
  const backfillPersons = async (db, settings = {}) => {
    const batchSize = settings.batchSize || 100;
    let converted = 0;
    let failed = 0;
    let afterId = 0;
    for (;;) {
      const rows = await db.query(
        `SELECT id, gender, first_names, call_name, last_name, email, mobile, phone, street, postal_code, city, occupation,
                sensitive_data, consent_at
           FROM bookings WHERE person_id IS NULL AND sensitive_data IS NOT NULL AND id > $1 ORDER BY id LIMIT $2`,
        [afterId, batchSize],
      );
      if (!rows.length) break;
      for (const row of rows) {
        afterId = row.id;
        let sensitive;
        try {
          sensitive = vault.open(row.sensitive_data);
        } catch {
          failed++;
          continue;
        }
        // Kerkgenootschap en bijzonderheden leeg: zonder losse toestemming geen art. 9-gegevens overnemen.
        const values = { ...row, ...sensitive, church: '', particulars: '', consent_religion: '', consent_health: '' };
        try {
          await db.transaction(async (client) => {
            const [current] = await client.query('SELECT id FROM bookings WHERE id = $1 AND person_id IS NULL AND sensitive_data IS NOT NULL FOR UPDATE', [row.id]);
            if (!current) return;
            const { personId } = await savePerson(client, values);
            await client.query('UPDATE bookings SET person_id = $2, sensitive_data = NULL WHERE id = $1', [row.id, personId]);
            await recordConsents(client, { personId, bookingId: row.id, values, textVersion: LEGACY_TEXT_VERSION, givenAt: row.consent_at });
          });
        } catch (caught) {
          const error = asError(caught);
          // Eén onbruikbare aanmelding houdt de rest niet tegen; hij blijft staan en wordt bij de volgende start opnieuw geprobeerd.
          // Alleen het id en de foutcode in het log, nooit de melding zelf (die kan waarden bevatten).
          console.error(`personen: aanmelding ${row.id} niet omgezet (${error.code || error.name})`);
          failed++;
          continue;
        }
        converted++;
      }
    }
    const purge = await purgeLegacyArt9(db);
    return { converted, failed, purged: purge.purged, purgeFailed: purge.failed };
  };

  /**
   * Wist art. 9-gegevens die een eerdere versie bij het omzetten van oude aanmeldingen wél overnam (toestemmingsregel
   * met tekstversie `LEGACY_ART9_TEXT_VERSION`, bevinding A10). Per persoon: het blok van die soort leeg, tenzij er ook
   * een echte, niet ingetrokken toestemming van dezelfde soort is (dan gaf de deelnemer later zelf toestemming), en de
   * oude regels krijgen `withdrawn_at`, zodat ze als bewijs blijven staan maar nergens meer tellen. Idempotent: na één
   * ronde is er niets meer te doen. Elke persoon in een eigen transactie met de rij vergrendeld; een fout bij één persoon
   * wordt geteld en houdt de anderen niet tegen (die persoon komt bij de volgende start opnieuw aan bod).
   * @param {{query: Function, transaction: Function}} db Database.
   * @returns {Promise<{purged: number, failed: number}>} Aantal personen bij wie minstens één blok is gewist, en aantal
   *   mislukte personen (nooit persoonsgegevens). Alleen bij een gewist blok komt er een auditregel.
   */
  const purgeLegacyArt9 = async (db) => {
    const people = await db.query(
      'SELECT DISTINCT person_id FROM consents WHERE text_version = $1 AND withdrawn_at IS NULL ORDER BY person_id',
      [LEGACY_ART9_TEXT_VERSION],
    );
    let purged = 0;
    let failed = 0;
    for (const { person_id: personId } of people) {
      let cleared = false;
      try {
        await db.transaction(async (client) => {
          await client.query('SELECT id FROM persons WHERE id = $1 FOR UPDATE', [personId]);
          const kinds = await client.query(
            `SELECT legacy.kind,
                    EXISTS (SELECT 1 FROM consents valid WHERE valid.person_id = $1 AND valid.kind = legacy.kind
                              AND valid.withdrawn_at IS NULL AND valid.text_version <> $2) AS still_valid
               FROM (SELECT DISTINCT kind FROM consents WHERE person_id = $1 AND text_version = $2 AND withdrawn_at IS NULL) AS legacy`,
            [personId, LEGACY_ART9_TEXT_VERSION],
          );
          for (const { kind, still_valid: stillValid } of kinds) {
            const block = Object.keys(BLOCK_CONSENTS).find((name) => BLOCK_CONSENTS[name] === kind);
            if (block && !stillValid) {
              await writeBlock(client, personId, block, {});
              cleared = true;
            }
          }
          await client.query(
            'UPDATE consents SET withdrawn_at = now() WHERE person_id = $1 AND text_version = $2 AND withdrawn_at IS NULL',
            [personId, LEGACY_ART9_TEXT_VERSION],
          );
          // Verantwoording (art. 5.2 AVG): bij welke persoon wanneer iets is gewist, zonder gegevens; door het systeem.
          if (cleared) {
            await client.query(
              'INSERT INTO audit_log (user_id, action, entity, entity_id) VALUES (NULL, $1, $2, $3)',
              [LEGACY_ART9_PURGE_ACTION, 'persons', String(personId)],
            );
          }
        });
      } catch (caught) {
        const error = asError(caught);
        // Alleen het id en de foutcode in het log, nooit de melding zelf (die kan waarden bevatten).
        console.error(`personen: art. 9-gegevens van persoon ${personId} niet gewist (${error.code || error.name})`);
        failed++;
        continue;
      }
      if (cleared) purged++;
    }
    return { purged, failed };
  };

  /**
   * Slaat één blok van een persoon opnieuw op (wijzigen in het CRM of wissen na het intrekken van een toestemming).
   * @param {{query: Function}} client Database of transactie-client.
   * @param {number} personId Id van de persoon.
   * @param {string} block Naam van het blok (uit BLOCKS).
   * @param {Record<string, string>} data Velden; leeg = blok wissen.
   * @returns {Promise<void>}
   */
  const writeBlock = async (client, personId, block, data) => {
    if (!Object.hasOwn(BLOCKS, block)) throw new Error('onbekend blok');
    const known = Object.fromEntries(BLOCKS[block].map((name) => [name, String(data[name] || '')]));
    // De kolomnaam komt uit de vaste lijst BLOCKS, nooit uit invoer.
    await client.query(`UPDATE persons SET ${block} = $2, updated_at = now() WHERE id = $1`, [personId, sealBlock(block, personId, known)]);
  };

  /**
   * Berekent de match_key van een persoon opnieuw uit het (gewijzigde) e-mailadres en de geboortedatum.
   * @param {{query: Function}} client Database of transactie-client.
   * @param {number} personId Id van de persoon.
   * @returns {Promise<void>}
   */
  const refreshMatchKey = async (client, personId) => {
    const [person] = await client.query('SELECT id, email, identity_data FROM persons WHERE id = $1', [personId]);
    if (!person) return;
    const key = matchKey(person.email, openBlock('identity_data', person).birth_date);
    await client.query('UPDATE persons SET match_key = $2 WHERE id = $1', [personId, key]);
  };

  /**
   * Zoekt een persoon op id, met de versleutelde blokken (die pas na *Toon* worden geopend).
   * @param {{query: Function}} client Database of transactie-client.
   * @param {(number|string)} id Id (alleen cijfers, zie de routes).
   * @param {{lock?: boolean}} [mode] Met `lock` de rij vergrendelen (in een transactie).
   * @returns {Promise<(any|null)>} Persoon, of null.
   */
  const findPerson = async (client, id, mode = {}) => {
    const [person] = await client.query(
      `SELECT ${PERSON_COLUMNS}, duplicate_of, created_at, updated_at, last_activity_at, anonymized_at FROM persons WHERE id = $1${mode.lock ? ' FOR UPDATE' : ''}`,
      [Number(id)],
    );
    return person || null;
  };

  /**
   * Voegt een mogelijk dubbel samen met de persoon die blijft: gekozen NAW-waarden, blokken per keuze, aanmeldingen
   * en toestemmingen gaan mee, verwijzingen van andere dubbels wijzen daarna naar de blijvende persoon en het dubbel
   * wordt verwijderd. Draait in de transactie van de route, met beide rijen vergrendeld.
   * @param {{query: Function}} client Transactie-client.
   * @param {any} keep Persoon die blijft (met blokken).
   * @param {any} remove Persoon die verdwijnt (met blokken).
   * @param {{plain: Record<string, ('keep'|'remove')>, blocks: Record<string, ('fill'|'keep'|'remove')>}} choices Keuze
   *   per NAW-veld (standaard: de ingevulde waarde van wie blijft) en per blok (standaard `fill`: lege velden aanvullen).
   * @returns {Promise<void>}
   */
  const mergePersons = async (client, keep, remove, choices) => {
    const plain = Object.fromEntries(PLAIN_FIELDS.map((name) => [name, choices.plain[name] === 'remove' ? (remove[name] || '') : (keep[name] || remove[name] || '')]));
    const blocks = {};
    for (const block of Object.keys(BLOCKS)) {
      const kept = openBlock(block, keep);
      const removed = openBlock(block, remove);
      const choice = choices.blocks[block] || 'fill';
      blocks[block] = choice === 'remove' ? removed : choice === 'keep' ? kept
        : Object.fromEntries(BLOCKS[block].map((name) => [name, kept[name] || removed[name] || '']));
    }
    await client.query(
      `UPDATE persons SET gender = $2, first_names = $3, call_name = $4, last_name = $5, email = $6, mobile = $7, phone = $8,
         street = $9, postal_code = $10, city = $11, occupation = $12, identity_data = $13, special_data = $14,
         health_data = $15, emergency_data = $16, guardian_data = $18, updated_at = now(),
         last_activity_at = GREATEST(last_activity_at, $17::timestamptz)
       WHERE id = $1`,
      [keep.id, plain.gender, plain.first_names, plain.call_name, plain.last_name, plain.email, plain.mobile, plain.phone,
        plain.street, plain.postal_code, plain.city, plain.occupation,
        sealBlock('identity_data', keep.id, blocks.identity_data), sealBlock('special_data', keep.id, blocks.special_data),
        sealBlock('health_data', keep.id, blocks.health_data), sealBlock('emergency_data', keep.id, blocks.emergency_data), remove.last_activity_at,
        sealBlock('guardian_data', keep.id, blocks.guardian_data)],
    );
    await client.query('UPDATE bookings SET person_id = $1 WHERE person_id = $2', [keep.id, remove.id]);
    await client.query('UPDATE consents SET person_id = $1 WHERE person_id = $2', [keep.id, remove.id]);
    await client.query('UPDATE persons SET duplicate_of = $1 WHERE duplicate_of = $2 AND id <> $1', [keep.id, remove.id]);
    await client.query('DELETE FROM persons WHERE id = $1', [remove.id]);
    await refreshMatchKey(client, keep.id);
  };

  return { matchKey, sealBlock, openBlock, savePerson, recordConsents, backfillPersons, purgeLegacyArt9, splitValues, writeBlock, refreshMatchKey, findPerson, mergePersons };
}

module.exports = {
  createPersons, PLAIN_FIELDS, BLOCKS, BLOCK_RIGHTS, BLOCK_CONSENTS, LEGACY_TEXT_VERSION, LEGACY_ART9_TEXT_VERSION,
  LEGACY_ART9_PURGE_ACTION,
};
