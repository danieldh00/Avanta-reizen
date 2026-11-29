// @ts-check
/**
 * Reistypes en landen (CMS-pakket G1, migratie 14): de tabel `trip_categories` met soort (`type`, `bestemming`,
 * `overig`), naam, slug, icoon (uit de vaste set eigen iconen), inleiding, tekst, foto uit de fotobibliotheek, volgorde
 * en "tonen op de homepage". Alle landen van de wereld staan erin met hun ISO 3166-1-code (`iso_code`, migratie 33).
 * Dubbelingen uit de import (bijv. `saudi-arabie-2`) kunnen worden samengevoegd: de reizen en
 * foto's gaan naar de andere categorie en het oude adres krijgt een 301. Een gewijzigde slug maakt ook een 301.
 * Alle vragen met gebonden parameters; elke wijziging met audit in dezelfde transactie.
 */
const { sanitizeHtml } = require('../../tools/import/sanitize');
const { TYPE_ICONS } = require('../site/icons');
const { categoryPath } = require('../site/format');
const { lockMediaForUse, mediaUrl } = require('../media/library');
const { schemaFromFields, parseForm } = require('../shared/form-schema');
const { slugify, isValidSlug, isDuplicateSlug, recordMove } = require('./slugs');
const { TODAY_SQL } = require('../shared/dates');
const { asError } = require('../shared/errors');

/** Soorten met hun naam voor het scherm. */
const KINDS = { type: 'Reistype', bestemming: 'Land', overig: 'Overig' };

/** De iconen die een reistype kan krijgen (de eigen SVG-set uit `site/icons.js`). */
const ICON_CHOICES = [...new Set(Object.values(TYPE_ICONS))].sort();

/** Maximale lengtes van de velden. */
const LIMITS = { name: 120, intro: 2000, body: 100_000 };

/** Breedte van de foto die bij een categorie wordt opgeslagen (kopfoto en banner). */
const IMAGE_WIDTH = 1600;

/** Kolommen van een categorie (nooit `SELECT *`). */
const CATEGORY_COLUMNS = `c.id, c.slug, c.name, c.kind, c.icon, c.intro, c.body_html, c.image_url, c.sort_order, c.show_on_home,
  c.legacy_id, c.iso_code, c.updated_at`;

/** Melding bij een ongeldige volgorde. */
const SORT_MESSAGE = 'Vul een heel getal in tussen -9999 en 9999.';

/** Velden van het formulier van een categorie (Zod via `shared/form-schema.js`). */
const CATEGORY_FIELDS = /** @type {const} */ ([
  { name: 'name', required: true, max: LIMITS.name, messages: { required: 'Vul een naam in.' } },
  { name: 'slug' },
  { name: 'kind', required: true, options: Object.keys(KINDS).map((value) => ({ value })), messages: { required: 'Kies een soort.', invalid: 'Kies een soort.' } },
  { name: 'icon', options: ICON_CHOICES.map((value) => ({ value })), messages: { invalid: 'Kies een icoon uit de lijst.' } },
  { name: 'intro', type: 'textarea', max: LIMITS.intro },
  { name: 'body_html', type: 'richtext', max: LIMITS.body, messages: { max: 'De tekst is te lang.' } },
  { name: 'sort_order', type: 'integer', min: -9999, max: 9999, messages: { invalid: SORT_MESSAGE } },
  { name: 'show_on_home', type: 'checkbox', checkedValue: '1' },
]);

/**
 * De slug van een categorie: de ingevulde (in kleine letters), anders gemaakt uit de naam.
 * @param {{slug: string, name: string}} values Schone waarden.
 * @returns {string} Slug.
 */
const categorySlug = (values) => values.slug.toLowerCase() || slugify(values.name);

/** Het schema van een categorie: de regels uit `CATEGORY_FIELDS`, plus de vorm van de (afgeleide) slug. */
const CATEGORY_SCHEMA = schemaFromFields(CATEGORY_FIELDS).superRefine((values, issues) => {
  if (!isValidSlug(categorySlug(values))) issues.addIssue({ code: 'custom', path: ['slug'], message: 'Gebruik alleen kleine letters, cijfers en streepjes (maximaal 80 tekens).' });
});

/**
 * Leest en controleert de velden van een categorie uit een formulier met het Zod-schema `CATEGORY_SCHEMA`.
 * @param {Record<string, unknown>} body Ingezonden velden.
 * @returns {{values: any, errors: Record<string, string>}} Opgeschoonde waarden en fouten per veld.
 */
function validateCategory(body) {
  const { values: form, errors } = parseForm(CATEGORY_SCHEMA, CATEGORY_FIELDS, body);
  return {
    values: {
      name: form.name,
      slug: categorySlug(form),
      kind: form.kind,
      icon: form.icon,
      intro: form.intro,
      bodyHtml: errors.body_html ? '' : sanitizeHtml(form.body_html),
      sortOrder: form.sort_order && !errors.sort_order ? Number(form.sort_order) : 0,
      showOnHome: form.show_on_home === '1',
    },
    errors,
  };
}

/**
 * Maakt de functies voor reistypes en landen.
 * @param {{db: AvantaDb}} options Database.
 * @returns {any} Functies.
 */
function createCategories(options) {
  const { db } = options;

  /**
   * Alle categorieën van een soort (of alle), met het aantal reizen (komend en totaal) en foto's.
   * @param {{kind?: string}} [filter] Soort.
   * @returns {Promise<any[]>} Categorieën op volgorde en naam.
   */
  const list = (filter = {}) => db.query(
    `SELECT c.id, c.slug, c.name, c.kind, c.icon, c.image_url, c.sort_order, c.show_on_home, c.iso_code,
            (SELECT count(*)::int FROM trip_category_links l WHERE l.category_id = c.id) AS trip_count,
            (SELECT count(*)::int FROM trip_category_links l JOIN trips t ON t.id = l.trip_id
              WHERE l.category_id = c.id AND t.departure_date >= ${TODAY_SQL}) AS upcoming_count,
            (SELECT count(*)::int FROM media_countries mc WHERE mc.category_id = c.id) AS photo_count
       FROM trip_categories c
      WHERE ($1::text IS NULL OR c.kind = $1)
      ORDER BY c.kind, c.sort_order, c.name, c.id`,
    [filter.kind && Object.hasOwn(KINDS, filter.kind) ? filter.kind : null],
  );

  /**
   * Eén categorie met dezelfde tellingen als in de lijst.
   * @param {(number|string)} id Id.
   * @returns {Promise<(any|null)>} Categorie of null.
   */
  const get = async (id) => {
    const [row] = await db.query(
      `SELECT ${CATEGORY_COLUMNS},
              (SELECT count(*)::int FROM trip_category_links l WHERE l.category_id = c.id) AS trip_count,
              (SELECT count(*)::int FROM media_countries mc WHERE mc.category_id = c.id) AS photo_count
         FROM trip_categories c WHERE c.id = $1`,
      [Number(id)],
    );
    return row || null;
  };

  /**
   * Maakt een nieuwe categorie.
   * @param {any} values Waarden uit `validateCategory`.
   * @param {{userId: number, audit: Function}} context Gebruiker en audit (`(client, id) => Promise`).
   * @returns {Promise<{id?: number, errors?: any}>} Het nieuwe id, of fouten.
   */
  const create = async (values, context) => {
    try {
      return await db.transaction(async (client) => {
        const [row] = await client.query(
          `INSERT INTO trip_categories (slug, name, kind, icon, intro, body_html, sort_order, show_on_home)
           VALUES ($1, $2, $3, $4, $5, $6, $7, $8) RETURNING id`,
          [values.slug, values.name, values.kind, values.icon, values.intro, values.bodyHtml, values.sortOrder, values.showOnHome],
        );
        // Een oude doorverwijzing vanaf dit adres zou de nieuwe pagina verbergen.
        await client.query('DELETE FROM redirects WHERE from_path = $1', [categoryPath(values.slug)]);
        await context.audit(client, row.id);
        return { id: row.id };
      });
    } catch (error) {
      if (isDuplicateSlug(asError(error))) return { errors: { slug: 'Deze slug is al in gebruik.' } };
      throw error;
    }
  };

  /**
   * Wijzigt een categorie; bij een andere slug komt er een 301 van het oude adres.
   * @param {(number|string)} id Id.
   * @param {any} values Waarden uit `validateCategory`.
   * @param {{userId: number, audit: Function}} context Gebruiker en audit (`(client) => Promise`).
   * @returns {Promise<{status: ('ok'|'weg'|'fout'), errors?: any, moved?: boolean}>} Uitkomst.
   */
  const update = async (id, values, context) => {
    try {
      return await db.transaction(async (client) => {
        const [current] = await client.query(
          'SELECT id, slug, kind, EXISTS (SELECT 1 FROM media_countries mc WHERE mc.category_id = trip_categories.id) AS has_photos FROM trip_categories WHERE id = $1 FOR UPDATE',
          [Number(id)],
        );
        if (!current) return { status: 'weg' };
        // Foto's hangen aan landen: een land met foto's een andere soort geven zou die foto's uit de bibliotheek laten vallen.
        if (current.kind !== values.kind && current.has_photos) {
          return { status: 'fout', errors: { kind: 'Er hangen foto\'s aan dit land. Koppel die eerst los in de fotobibliotheek, of voeg samen met een ander land.' } };
        }
        await client.query(
          `UPDATE trip_categories SET slug = $2, name = $3, kind = $4, icon = $5, intro = $6, body_html = $7, sort_order = $8,
             show_on_home = $9, updated_at = now() WHERE id = $1`,
          [current.id, values.slug, values.name, values.kind, values.icon, values.intro, values.bodyHtml, values.sortOrder, values.showOnHome],
        );
        const moved = current.slug !== values.slug;
        if (moved) {
          await recordMove(client, { fromPath: categoryPath(current.slug), toPath: categoryPath(values.slug), userId: context.userId, note: 'Automatisch: slug van reistype of land gewijzigd' });
        }
        await context.audit(client);
        return { status: 'ok', moved };
      });
    } catch (error) {
      if (isDuplicateSlug(asError(error))) return { status: 'fout', errors: { slug: 'Deze slug is al in gebruik.' } };
      throw error;
    }
  };

  /**
   * Zet de foto van een categorie: een foto uit de bibliotheek (vergrendeld met `FOR SHARE`, zodat hij niet tegelijk
   * verwijderd kan worden) of geen foto.
   * @param {(number|string)} id Id van de categorie.
   * @param {(number|null)} mediaId Id van de foto, of null voor geen foto.
   * @param {Function} audit Audit in dezelfde transactie (`(client) => Promise`).
   * @returns {Promise<('ok'|'weg'|'foto-weg')>} Uitkomst.
   */
  const setImage = (id, mediaId, audit) => db.transaction(async (client) => {
    const [current] = await client.query('SELECT id FROM trip_categories WHERE id = $1 FOR UPDATE', [Number(id)]);
    if (!current) return 'weg';
    /** @type {string|null} */
    let url = null;
    if (mediaId !== null) {
      const photo = await lockMediaForUse(client, mediaId);
      if (!photo) return 'foto-weg';
      url = mediaUrl(photo, IMAGE_WIDTH);
    }
    await client.query('UPDATE trip_categories SET image_url = $2, updated_at = now() WHERE id = $1', [current.id, url]);
    await audit(client);
    return 'ok';
  });

  /**
   * Voegt een categorie samen met een andere van dezelfde soort (dubbelingen opruimen): de reizen en foto's van de bron
   * horen voortaan bij het doel, de bron verdwijnt en zijn adres krijgt een 301 naar het doel. Een andere soort wordt
   * geweigerd, zodat foto's van een land nooit aan een reistype komen te hangen.
   * @param {(number|string)} sourceId Categorie die verdwijnt.
   * @param {(number|string)} targetId Categorie die blijft.
   * @param {{userId: number, audit: Function}} context Gebruiker en audit (`(client) => Promise`).
   * @returns {Promise<{status: ('ok'|'weg'|'doel-weg'|'zelfde'|'andere-soort'), trips?: number, target?: any}>} Uitkomst.
   */
  const merge = (sourceId, targetId, context) => {
    if (Number(sourceId) === Number(targetId)) return Promise.resolve({ status: 'zelfde' });
    return db.transaction(async (client) => {
      // Beide rijen op volgorde van id vergrendelen, zodat twee gelijktijdige samenvoegingen niet op elkaar wachten.
      const rows = await client.query('SELECT id, slug, name, kind FROM trip_categories WHERE id = ANY($1::int[]) ORDER BY id FOR UPDATE', [[Number(sourceId), Number(targetId)]]);
      const source = rows.find((row) => row.id === Number(sourceId));
      const target = rows.find((row) => row.id === Number(targetId));
      if (!source) return { status: 'weg' };
      if (!target) return { status: 'doel-weg' };
      if (source.kind !== target.kind) return { status: 'andere-soort' };
      const moved = await client.query(
        `INSERT INTO trip_category_links (trip_id, category_id)
           SELECT trip_id, $2 FROM trip_category_links WHERE category_id = $1
         ON CONFLICT DO NOTHING RETURNING trip_id`,
        [source.id, target.id],
      );
      await client.query(
        `INSERT INTO media_countries (media_id, category_id)
           SELECT media_id, $2 FROM media_countries WHERE category_id = $1
         ON CONFLICT DO NOTHING`,
        [source.id, target.id],
      );
      await client.query('DELETE FROM trip_categories WHERE id = $1', [source.id]);
      await recordMove(client, { fromPath: categoryPath(source.slug), toPath: categoryPath(target.slug), userId: context.userId, note: `Automatisch: samengevoegd met ${target.name}` });
      await context.audit(client);
      return { status: 'ok', trips: moved.length, target };
    });
  };

  /**
   * Verwijdert een categorie die nergens gebruikt wordt (geen reizen en geen foto's).
   * @param {(number|string)} id Id.
   * @param {Function} audit Audit in dezelfde transactie (`(client) => Promise`).
   * @returns {Promise<('ok'|'weg'|'gebruikt')>} Uitkomst.
   */
  const remove = (id, audit) => db.transaction(async (client) => {
    const [row] = await client.query('SELECT id FROM trip_categories WHERE id = $1 FOR UPDATE', [Number(id)]);
    if (!row) return 'weg';
    const [usage] = await client.query(
      `SELECT EXISTS (SELECT 1 FROM trip_category_links WHERE category_id = $1)
              OR EXISTS (SELECT 1 FROM media_countries WHERE category_id = $1) AS used`,
      [row.id],
    );
    if (usage.used) return 'gebruikt';
    await client.query('DELETE FROM trip_categories WHERE id = $1', [row.id]);
    await audit(client);
    return 'ok';
  });

  return { list, get, create, update, setImage, merge, remove };
}

module.exports = { createCategories, validateCategory, KINDS, ICON_CHOICES, LIMITS, IMAGE_WIDTH };
