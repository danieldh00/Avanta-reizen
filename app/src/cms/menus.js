// @ts-check
/**
 * Menu's van de website (CMS-pakket H3, migratie 18): het hoofdmenu (met één niveau submenu) en het menu in de
 * voettekst, in de tabel `menu_items`. De site leest ze uit het geheugen (`current()`); na elke wijziging in het CRM
 * worden ze opnieuw geladen. Alle vragen met gebonden parameters; elke wijziging met audit in dezelfde transactie.
 */
const { schemaFromFields, parseForm } = require('../shared/form-schema');
const { isSafeUrl } = require('../../tools/import/sanitize');

/** De menu's met hun naam voor het scherm. */
const MENUS = { hoofd: 'Hoofdmenu', voet: 'Menu in de voettekst' };

/** Maximaal aantal items per menu (inclusief submenu's). */
const MAX_ITEMS = 40;

/** Maximale lengtes. */
const MENU_LIMITS = { label: 60, href: 300 };

/**
 * Of een menu-adres mag: een pad op de eigen site (begint met één /) of https.
 * @param {string} href Adres.
 * @returns {boolean} Waar als het mag.
 */
function isMenuHref(href) {
  return typeof href === 'string' && href.length <= MENU_LIMITS.href && isSafeUrl(href) && /^(\/(?!\/)[^\s"<>\\]*|https:\/\/[^\s"<>\\/][^\s"<>\\]*)$/.test(href);
}

/** Velden van een menu-item (Zod via `shared/form-schema.js`). */
const MENU_ITEM_FIELDS = /** @type {const} */ ([
  { name: 'menu', required: true, options: Object.keys(MENUS).map((value) => ({ value })), messages: { required: 'Kies een menu.', invalid: 'Kies een menu.' } },
  { name: 'label', required: true, max: MENU_LIMITS.label, messages: { required: 'Vul de tekst in.' } },
  { name: 'href', required: true, check: isMenuHref, messages: { required: 'Gebruik een adres op deze site (begint met /) of https://.', invalid: 'Gebruik een adres op deze site (begint met /) of https://.' } },
  { name: 'parent_id', type: 'integer', min: 0, max: 999_999_999, messages: { invalid: 'Kies een bovenliggend item uit de lijst.' } },
  { name: 'sort_order', type: 'integer', min: -9999, max: 9999, messages: { invalid: 'Vul een heel getal in tussen -9999 en 9999.' } },
]);

/** Het schema van een menu-item: de regels uit `MENU_ITEM_FIELDS`, plus een submenu alleen in het hoofdmenu. */
const MENU_ITEM_SCHEMA = schemaFromFields(MENU_ITEM_FIELDS).superRefine((values, issues) => {
  if (values.parent_id && values.menu !== 'hoofd') issues.addIssue({ code: 'custom', path: ['parent_id'], message: 'Alleen het hoofdmenu heeft een submenu.' });
});

/**
 * Leest en controleert de velden van een menu-item met het Zod-schema `MENU_ITEM_SCHEMA`.
 * @param {Record<string, unknown>} body Ingezonden velden.
 * @returns {{values: {menu: string, parentId: (number|null), label: string, href: string, sortOrder: number}, errors: Record<string, string>}} Waarden en fouten.
 */
function validateMenuItem(body) {
  const { values, errors } = parseForm(MENU_ITEM_SCHEMA, MENU_ITEM_FIELDS, body);
  const parentId = values.parent_id && !errors.parent_id ? Number(values.parent_id) : null;
  const sortOrder = values.sort_order && !errors.sort_order ? Number(values.sort_order) : 0;
  return { values: { menu: values.menu, parentId, label: values.label, href: values.href, sortOrder }, errors };
}

/**
 * Bouwt de menu's uit de rijen: per menu de items op volgorde, met `children` voor het hoofdmenu.
 * @param {any[]} rows Rijen uit `menu_items`.
 * @returns {{hoofd: any[], voet: any[]}} Menu's in de vorm die `site/layout.js` verwacht.
 */
function buildMenus(rows) {
  const result = { hoofd: [], voet: [] };
  const byParent = new Map();
  for (const row of rows) {
    if (row.parent_id) byParent.set(row.parent_id, [...(byParent.get(row.parent_id) || []), row]);
  }
  for (const row of rows) {
    if (row.parent_id || !result[row.menu]) continue;
    const children = (byParent.get(row.id) || []).map((child) => ({ label: child.label, href: child.href }));
    result[row.menu].push({ label: row.label, href: row.href, ...(children.length ? { children } : {}) });
  }
  return result;
}

/**
 * Maakt de functies voor menu's.
 * @param {{db: AvantaDb}} options Database.
 * @returns {any} Functies: `ready`, `reload`, `current`, `list`, `create`, `update`, `remove`.
 */
function createMenus(options) {
  const { db } = options;
  /** @type {{hoofd: any[], voet: any[]}|null} */
  let menus = null;
  /** @type {Promise<void>|null} */
  let loading = null;
  let reloadCounter = 0;

  /**
   * Alle items op menu, ouder en volgorde.
   * @returns {Promise<any[]>} Rijen.
   */
  const list = () => db.query(
    `SELECT m.id, m.menu, m.parent_id, m.label, m.href, m.sort_order
       FROM menu_items m LEFT JOIN menu_items p ON p.id = m.parent_id
      ORDER BY m.menu, coalesce(p.sort_order, m.sort_order), coalesce(p.id, m.id), m.parent_id NULLS FIRST, m.sort_order, m.id`,
  );

  /**
   * Leest de menu's opnieuw in het geheugen (alleen de nieuwste aanroep schrijft het resultaat weg).
   * @returns {Promise<void>}
   */
  const reload = async () => {
    // Volgnummer: bij twee gelijktijdige herlaadacties wint de laatst gestarte, ook als een oudere later klaar is.
    reloadCounter += 1;
    const ticket = reloadCounter;
    const rows = await list();
    if (ticket === reloadCounter) menus = buildMenus(rows);
  };

  /**
   * Wacht tot de menu's één keer zijn geladen; bij een fout probeert het volgende verzoek het opnieuw.
   * @returns {Promise<void>}
   */
  const ready = () => {
    if (!loading) loading = reload().catch((error) => { loading = null; throw error; });
    return loading;
  };

  /**
   * De menu's uit het geheugen (null als ze nog niet geladen zijn: dan toont de site de vaste standaard).
   * @returns {({hoofd: any[], voet: any[]}|null)} Menu's.
   */
  const current = () => menus;

  /**
   * Controleert het bovenliggende item (bestaat, zelf geen submenu-item, in het hoofdmenu, niet het item zelf) en het
   * maximum aantal items. Binnen de transactie, met een slot op de items van het menu.
   * @param {AvantaDbClient} client Transactie-client.
   * @param {any} values Waarden uit `validateMenuItem`.
   * @param {(number|null)} selfId Id van het item dat je wijzigt (of null bij een nieuw item).
   * @returns {Promise<(any|null)>} Fouten, of null als het klopt.
   */
  const checkPlacement = async (client, values, selfId) => {
    // Slot per menu: FOR UPDATE vergrendelt alleen bestaande rijen, dus zonder dit slot zien twee gelijktijdige
    // toevoegingen allebei 39 items en komt het menu op 41.
    await client.query('SELECT pg_advisory_xact_lock(hashtext($1))', [`menu:${values.menu}`]);
    const rows = await client.query('SELECT id, parent_id FROM menu_items WHERE menu = $1 ORDER BY id FOR UPDATE', [values.menu]);
    // Tel de andere items van dit menu: zo telt ook een item dat uit een ander menu hierheen verhuist mee.
    if (rows.filter((row) => row.id !== selfId).length >= MAX_ITEMS) return { label: `Een menu heeft hoogstens ${MAX_ITEMS} items.` };
    if (values.parentId === null) return null;
    const parent = rows.find((row) => row.id === values.parentId);
    if (!parent || parent.parent_id !== null || parent.id === selfId) return { parent_id: 'Kies een hoofditem uit het hoofdmenu.' };
    if (selfId !== null && rows.some((row) => row.parent_id === selfId)) return { parent_id: 'Dit item heeft zelf een submenu; het kan niet onder een ander item.' };
    return null;
  };

  /**
   * Maakt een menu-item.
   * @param {any} values Waarden uit `validateMenuItem`.
   * @param {{userId: number, audit: Function}} context Gebruiker en audit (`(client, id) => Promise`).
   * @returns {Promise<{id?: number, errors?: any}>} Nieuw id of fouten.
   */
  const create = async (values, context) => {
    const outcome = await db.transaction(async (client) => {
      const errors = await checkPlacement(client, values, null);
      if (errors) return { errors };
      const [row] = await client.query(
        'INSERT INTO menu_items (menu, parent_id, label, href, sort_order, updated_by) VALUES ($1, $2, $3, $4, $5, $6) RETURNING id',
        [values.menu, values.parentId, values.label, values.href, values.sortOrder, context.userId],
      );
      await context.audit(client, row.id);
      return { id: row.id };
    });
    if (outcome.id) await reload();
    return outcome;
  };

  /**
   * Wijzigt een menu-item (een item met een submenu blijft in zijn menu).
   * @param {(number|string)} id Id.
   * @param {any} values Waarden uit `validateMenuItem`.
   * @param {{userId: number, audit: Function}} context Gebruiker en audit (`(client) => Promise`).
   * @returns {Promise<{status: ('ok'|'weg'|'fout'), errors?: any}>} Uitkomst.
   */
  const update = async (id, values, context) => {
    if (!/^\d{1,9}$/.test(String(id))) return { status: 'weg' };
    const outcome = await db.transaction(/** @returns {Promise<{status: ('ok'|'weg'|'fout'), errors?: any}>} */ async (client) => {
      // Eerst de sloten per menu (altijd beide, in vaste volgorde), dan pas de rij: zelfde volgorde als `create`
      // (slot → rijen), zodat gelijktijdig wijzigen en toevoegen nooit op elkaar wachten in een kring.
      for (const menu of Object.keys(MENUS).sort()) await client.query('SELECT pg_advisory_xact_lock(hashtext($1))', [`menu:${menu}`]);
      const [existing] = await client.query('SELECT id, menu FROM menu_items WHERE id = $1 FOR UPDATE', [Number(id)]);
      if (!existing) return { status: 'weg' };
      if (existing.menu !== values.menu) {
        const [child] = await client.query('SELECT id FROM menu_items WHERE parent_id = $1 LIMIT 1', [existing.id]);
        if (child) return { status: 'fout', errors: { menu: 'Dit item heeft een submenu en blijft in het hoofdmenu.' } };
      }
      const errors = await checkPlacement(client, values, existing.id);
      if (errors) return { status: 'fout', errors };
      await client.query(
        'UPDATE menu_items SET menu = $2, parent_id = $3, label = $4, href = $5, sort_order = $6, updated_at = now(), updated_by = $7 WHERE id = $1',
        [existing.id, values.menu, values.parentId, values.label, values.href, values.sortOrder, context.userId],
      );
      await context.audit(client);
      return { status: 'ok' };
    });
    if (outcome.status === 'ok') await reload();
    return outcome;
  };

  /**
   * Verwijdert een menu-item (met zijn submenu).
   * @param {(number|string)} id Id.
   * @param {Function} audit Audit (`(client) => Promise`).
   * @returns {Promise<('ok'|'weg')>} Uitkomst.
   */
  const remove = async (id, audit) => {
    if (!/^\d{1,9}$/.test(String(id))) return 'weg';
    const outcome = await db.transaction(async (client) => {
      const [row] = await client.query('DELETE FROM menu_items WHERE id = $1 RETURNING id', [Number(id)]);
      if (!row) return 'weg';
      await audit(client);
      return 'ok';
    });
    if (outcome === 'ok') await reload();
    return outcome;
  };

  return { ready, reload, current, list, create, update, remove };
}

module.exports = { createMenus, validateMenuItem, buildMenus, isMenuHref, MENUS, MAX_ITEMS, MENU_LIMITS };
