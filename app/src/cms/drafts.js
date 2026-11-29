// @ts-check
/**
 * Gedeelde opslag voor inhoud met een concept en versies: pagina's (`cms/pages.js`) en blogberichten
 * (`cms/posts.js`). Beide tabellen werken hetzelfde: het concept staat in de kolom `draft`, elke wijziging controleert
 * `draft_version` (twee tabbladen overschrijven elkaar niet), publiceren schrijft een rij in de versietabel en elke
 * wijziging schrijft de audit in dezelfde transactie. Wat per soort verschilt (kolommen, de stand die je bewerkt, de
 * kolommen bij publiceren) blijft in het eigen bestand. Tabel- en kolomnamen komen als vaste tekst uit die bestanden,
 * nooit uit invoer; alle waarden gaan als gebonden parameters.
 */
const { lockMediaForUse } = require('../media/library');
const { mediaIdsOf, MAX_BLOCKS, MAX_TRIP_BLOCKS } = require('./blocks');

/** Een id uit de URL of een formulier. */
const ID_PATTERN = /^\d{1,9}$/;

/** Adres van een kopfoto: een bestand onder `/media/` of een https-adres (foto uit de import). */
const IMAGE_URL_PATTERN = /^(\/media\/[A-Za-z0-9._-]+|https:\/\/[^\s"]+)$/;

/**
 * Het adres van een kopfoto uit een concept, alleen als het een toegestaan adres is.
 * @param {any} value Waarde uit het concept.
 * @returns {(string|null)} Adres of null.
 */
function safeImageUrl(value) {
  return typeof value === 'string' && IMAGE_URL_PATTERN.test(value) ? value : null;
}

/**
 * Zoekt de foto in de bibliotheek bij een adres onder `/media/` (het bestand zelf of een van zijn formaten).
 * @param {AvantaDbClient} client Database of transactie-client.
 * @param {string} url Adres.
 * @returns {Promise<({id: number, alt_text: string}|null)>} Foto, of null (bijv. een los bestand uit de import).
 */
async function mediaByUrl(client, url) {
  const [media] = await client.query(
    `SELECT m.id, m.alt_text FROM media m
      WHERE m.content_type LIKE 'image/%'
        AND ('/media/' || m.local_name = $1 OR EXISTS (SELECT 1 FROM jsonb_each_text(m.variants) AS variant WHERE '/media/' || variant.value = $1))
      ORDER BY m.id LIMIT 1`,
    [url],
  );
  return media || null;
}

/**
 * Of een menu-item nog naar een adres wijst (ook zonder slash aan het eind, of met een anker of zoekdeel erachter).
 * @param {AvantaDbClient} client Transactie-client.
 * @param {string} href Adres op de site (`/pad/`).
 * @returns {Promise<boolean>} Er is zo'n menu-item.
 */
async function hasMenuItemFor(client, href) {
  const [menuItem] = await client.query(
    `SELECT id FROM menu_items
      WHERE href = $1 OR href = rtrim($1, '/')
         OR left(href, length($1) + 1) IN ($1 || '#', $1 || '?')
         OR left(href, length(rtrim($1, '/')) + 1) IN (rtrim($1, '/') || '#', rtrim($1, '/') || '?')
      LIMIT 1`,
    [href],
  );
  return Boolean(menuItem);
}

/**
 * Maakt de gedeelde functies voor één soort inhoud.
 * @param {{db: AvantaDb, table: string, revisionTable: string, revisionKey: string, columns: string,
 *   editableState: (row: any) => any, subject: string, refuse?: (state: any) => string, offlineSql?: string}} config
 *   `table` en `revisionTable` met de kolom `revisionKey` die naar de inhoud wijst; `columns` met alias `p`;
 *   `editableState` maakt van een rij de stand die je bewerkt; `subject` voor meldingen ("Een pagina"); `refuse` geeft
 *   een eigen melding als de stand niet opgeslagen mag worden; `offlineSql` is een extra toewijzing bij offline/online
 *   (krijgt `$2` = online).
 * @returns {any} `get`, `revisions`, `changeDraft`, `discardDraft`, `setOnline`, `lockDraftForPublish`.
 */
function createDraftStore(config) {
  const { db, table, revisionTable, revisionKey, columns, editableState, subject } = config;

  /**
   * Eén rij met de naam van wie hem het laatst wijzigde.
   * @param {(number|string)} id Id.
   * @returns {Promise<(any|null)>} Rij of null.
   */
  const get = async (id) => {
    if (!ID_PATTERN.test(String(id))) return null;
    const [row] = await db.query(
      `SELECT ${columns}, u.name AS updated_by_name FROM ${table} p LEFT JOIN users u ON u.id = p.updated_by WHERE p.id = $1`,
      [Number(id)],
    );
    return row || null;
  };

  /**
   * De versies, nieuwste eerst.
   * @param {number} id Id van de inhoud.
   * @returns {Promise<any[]>} Versies (versie, notitie, moment, door wie).
   */
  const revisions = (id) => db.query(
    `SELECT r.version, r.note, r.published_at, u.name AS published_by_name
       FROM ${revisionTable} r LEFT JOIN users u ON u.id = r.published_by
      WHERE r.${revisionKey} = $1 ORDER BY r.version DESC LIMIT 100`,
    [Number(id)],
  );

  /**
   * Vergrendelt de rij en controleert de versie van het concept.
   * @param {AvantaDbClient} client Transactie-client.
   * @param {(number|string)} id Id.
   * @param {(number|string)} version De versie van het concept waar het formulier van uitging.
   * @returns {Promise<{status?: ('weg'|'verouderd'), row?: any}>} De rij, of waarom het niet kan.
   */
  const lockRow = async (client, id, version) => {
    if (!ID_PATTERN.test(String(id))) return { status: 'weg' };
    const [row] = await client.query(`SELECT ${columns} FROM ${table} p WHERE p.id = $1 FOR UPDATE`, [Number(id)]);
    if (!row) return { status: 'weg' };
    if (String(row.draft_version) !== String(version)) return { status: 'verouderd' };
    return { row };
  };

  /**
   * Waarom een stand niet opgeslagen mag worden (te veel blokken, of de eigen regel van de soort).
   * @param {any} state Stand.
   * @returns {string} Melding, of leeg.
   */
  const refusal = (state) => {
    if (state.blocks.length > MAX_BLOCKS) return `${subject} heeft hoogstens ${MAX_BLOCKS} blokken.`;
    const own = config.refuse ? config.refuse(state) : '';
    if (own) return own;
    if (state.blocks.filter((block) => block.type === 'reizen').length > MAX_TRIP_BLOCKS) {
      return `${subject} heeft hoogstens ${MAX_TRIP_BLOCKS} blokken met reizen.`;
    }
    return '';
  };

  /**
   * Wijzigt het concept in één transactie: vergrendelt de rij, controleert de versie van het concept, laat `change`
   * de stand aanpassen en slaat die op (met audit).
   * @param {(number|string)} id Id.
   * @param {(number|string)} version De versie van het concept waar het formulier van uitging.
   * @param {(state: any, client: any) => Promise<(any|undefined)>} change Past de stand aan; geeft eventueel
   *   `{errors}` of `{status}` terug om niet op te slaan.
   * @param {{userId: number, audit: Function}} context Gebruiker en audit (`(client) => Promise`).
   * @returns {Promise<{status: string, version?: number, errors?: any}>} `ok`, `weg`, `verouderd` of wat `change` teruggaf.
   */
  const changeDraft = (id, version, change, context) => db.transaction(async (client) => {
    const locked = await lockRow(client, id, version);
    if (!locked.row) return locked;
    const state = editableState(locked.row);
    const outcome = await change(state, client);
    if (outcome && (outcome.errors || outcome.status)) return { status: 'fout', ...outcome };
    const message = refusal(state);
    if (message) return { status: 'fout', message };
    const [saved] = await client.query(
      `UPDATE ${table} SET draft = $2, draft_version = draft_version + 1, updated_at = now(), updated_by = $3
        WHERE id = $1 RETURNING draft_version`,
      [locked.row.id, JSON.stringify(state), context.userId],
    );
    await context.audit(client);
    return { status: 'ok', version: saved.draft_version };
  });

  /**
   * Gooit het concept weg (de gepubliceerde stand blijft).
   * @param {(number|string)} id Id.
   * @param {(number|string)} version Versie van het concept.
   * @param {{userId: number, audit: Function}} context Gebruiker en audit.
   * @returns {Promise<{status: ('ok'|'weg'|'verouderd'|'geen-concept')}>} Uitkomst.
   */
  const discardDraft = (id, version, context) => db.transaction(async (client) => {
    const locked = await lockRow(client, id, version);
    if (!locked.row) return { status: locked.status === 'verouderd' ? 'verouderd' : 'weg' };
    if (!locked.row.draft) return { status: 'geen-concept' };
    await client.query(`UPDATE ${table} SET draft = NULL, draft_version = draft_version + 1, updated_at = now(), updated_by = $2 WHERE id = $1`, [locked.row.id, context.userId]);
    await context.audit(client);
    return { status: 'ok' };
  });

  /**
   * Eerste helft van publiceren, binnen de transactie van de aanroeper: vergrendelt de rij, controleert de versie en
   * of er een concept is, controleert en vergrendelt de gebruikte foto's (een verdwenen foto weigert) en bepaalt het
   * nummer van de laatste versie.
   * @param {AvantaDbClient} client Transactie-client.
   * @param {(number|string)} id Id.
   * @param {(number|string)} version Versie van het concept.
   * @returns {Promise<{status?: ('weg'|'verouderd'|'geen-concept'|'foto-weg'), row?: any, state?: any, latest?: number,
   *   keepsEarlier?: boolean}>} De rij, de stand en de laatste versie; `keepsEarlier` als de stand van vóór de eerste
   *   versie (online of uit de import) eerst als versie 1 bewaard moet worden. Anders waarom het niet kan.
   */
  const lockDraftForPublish = async (client, id, version) => {
    const locked = await lockRow(client, id, version);
    if (!locked.row) return locked;
    const row = locked.row;
    if (!row.draft) return { status: 'geen-concept' };
    const state = editableState(row);
    const mediaIds = mediaIdsOf(state.blocks);
    if (state.imageMediaId) mediaIds.push(state.imageMediaId);
    for (const mediaId of mediaIds) {
      if (!(await lockMediaForUse(client, mediaId))) return { status: 'foto-weg' };
    }
    const [{ latest }] = await client.query(`SELECT coalesce(max(version), 0)::int AS latest FROM ${revisionTable} WHERE ${revisionKey} = $1`, [row.id]);
    // Nieuwe inhoud (nog nooit online, niet uit de import) heeft geen eerdere stand om te bewaren.
    return { row, state, latest, keepsEarlier: latest === 0 && (row.published || row.legacy_id !== null) };
  };

  /**
   * Zet inhoud offline of weer online. Online kan alleen als hij eerder gepubliceerd is of uit de import komt (nieuwe
   * inhoud gaat online met *Publiceren*).
   * @param {(number|string)} id Id.
   * @param {boolean} online Gewenste stand.
   * @param {{userId: number, audit: Function}} context Gebruiker en audit.
   * @returns {Promise<{status: ('ok'|'weg'|'nooit-gepubliceerd')}>} Uitkomst.
   */
  const setOnline = (id, online, context) => db.transaction(async (client) => {
    if (!ID_PATTERN.test(String(id))) return { status: 'weg' };
    const [row] = await client.query(
      `SELECT p.id, p.legacy_id, EXISTS (SELECT 1 FROM ${revisionTable} r WHERE r.${revisionKey} = p.id) AS has_revisions
         FROM ${table} p WHERE p.id = $1 FOR UPDATE`,
      [Number(id)],
    );
    if (!row) return { status: 'weg' };
    if (online && !row.has_revisions && row.legacy_id === null) return { status: 'nooit-gepubliceerd' };
    await client.query(
      `UPDATE ${table} SET published = $2,${config.offlineSql ? ` ${config.offlineSql},` : ''} updated_at = now(), updated_by = $3 WHERE id = $1`,
      [row.id, online, context.userId],
    );
    await context.audit(client);
    return { status: 'ok' };
  });

  return { get, revisions, changeDraft, discardDraft, setOnline, lockDraftForPublish };
}

module.exports = { createDraftStore, mediaByUrl, hasMenuItemFor, safeImageUrl, ID_PATTERN };
