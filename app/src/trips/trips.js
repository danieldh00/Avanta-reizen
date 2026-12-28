// @ts-check
/**
 * Reizen beheren (CMS-pakket G2, migratie 15). Een reis is één vertrek (URL per vertrek, zoals de huidige site) met
 * prijs, reisgegevens, teksten, landen en reistypes (`trip_category_links`), de reisleider (`trip_guides`, één per reis),
 * aantal plaatsen en concept of gepubliceerd. Een reis die hier is opgeslagen krijgt `managed_in_crm`, zodat de
 * WordPress-import hem niet meer overschrijft. Een gewijzigde slug maakt een 301. Alle vragen met gebonden parameters.
 */
const { sanitizeHtml } = require('../../tools/import/sanitize');
const { tripPath } = require('../site/format');
const { schemaFromFields, parseForm, isValidDate, idList } = require('../shared/form-schema');
const { slugify, isValidSlug, isDuplicateSlug, recordMove, MAX_SLUG_LENGTH } = require('./slugs');
const { bookedSeatsSql } = require('./seats');
const { TODAY_SQL } = require('../shared/dates');
const { asError } = require('../shared/errors');

/** Maximale lengtes van de tekstvelden. */
const LIMITS = {
  title: 200, trip_code: 30, duration_label: 60, price_note: 500, status_label: 100, tagline: 300, summary: 1000, body: 200_000,
};

/** Hoogste bedrag in euro's dat een prijsveld accepteert. */
const MAX_EUROS = 100_000;

/** Ruimte in de slug voor `-kopie-<n>` bij Kopiëren naar nieuw vertrek. */
const COPY_SUFFIX_ROOM = 10;


/** Kolommen van een reis voor het bewerkscherm (nooit `SELECT *`). */
const TRIP_COLUMNS = `t.id, t.legacy_id, t.slug, t.title, t.tagline, t.summary, t.body_html, t.trip_code, t.departure_date,
  t.duration_label, t.duration_days, t.price_cents, t.old_price_cents, t.offer_until, t.extra_costs_cents, t.deposit_cents,
  t.price_note, t.status_label, t.guaranteed, t.fully_booked, t.is_new, t.capacity, t.published, t.managed_in_crm,
  t.hero_image_url, t.card_image_url, t.gallery_title, t.gallery_subtitle, t.created_at, t.updated_at`;

/** Bedragvelden van het formulier en hun kolom. */
const MONEY_FIELDS = { price: 'priceCents', old_price: 'oldPriceCents', extra_costs: 'extraCostsCents', deposit: 'depositCents' };

/**
 * Leest een bedrag in euro's ("1849", "1.849,50", "€ 1849,-") als centen.
 * @param {string} text Invoer.
 * @returns {{cents: (number|null), ok: boolean}} Centen (null bij leeg) en of de invoer klopte.
 */
function parseEuros(text) {
  const value = String(text || '').replace(/[€\s]/g, '').replace(/,-$/, '');
  if (!value) return { cents: null, ok: true };
  const match = /^(\d{1,3}(?:\.\d{3})+|\d{1,6})(?:,(\d{1,2}))?$/.exec(value);
  if (!match) return { cents: null, ok: false };
  const euros = Number(match[1].replace(/\./g, ''));
  const cents = euros * 100 + Number((match[2] || '0').padEnd(2, '0'));
  return euros > MAX_EUROS ? { cents: null, ok: false } : { cents, ok: true };
}

/**
 * Een bedrag in centen als tekst voor het formulier ("1849" of "1849,50").
 * @param {(number|null)} cents Centen.
 * @returns {string} Tekst, of leeg.
 */
function eurosText(cents) {
  if (cents === null || cents === undefined) return '';
  const rest = cents % 100;
  return rest ? `${Math.floor(cents / 100)},${String(rest).padStart(2, '0')}` : String(cents / 100);
}

/**
 * Of een tekst een geldige datum (jjjj-mm-dd) is, binnen de jaren waarin een reis kan vallen (2000 tot en met 2100).
 * @param {string} text Invoer.
 * @returns {boolean} Waar als de datum bestaat.
 */
function isDate(text) {
  return isValidDate(text) && text >= '2000-01-01' && text <= '2100-12-31';
}

/** Melding bij een ongeldig bedrag. */
const MONEY_MESSAGE = `Vul een bedrag in euro's in (bijvoorbeeld 1849 of 1849,50; maximaal ${MAX_EUROS}).`;

/**
 * Een bedragveld van het formulier.
 * @template {string} Name
 * @param {Name} name Naam van het veld.
 * @returns {{name: Name, check: (value: string) => boolean, messages: {invalid: string}}} Veld.
 */
const moneyField = (name) => ({ name, check: (/** @type {string} */ value) => parseEuros(value).ok, messages: { invalid: MONEY_MESSAGE } });

/**
 * Een veld met een heel getal dat ook leeg mag zijn.
 * @template {string} Name
 * @param {Name} name Naam van het veld.
 * @param {number} min Laagste waarde.
 * @param {number} max Hoogste waarde.
 * @returns {{name: Name, type: 'integer', min: number, max: number, messages: {invalid: string}}} Veld.
 */
const optionalIntegerField = (name, min, max) => ({ name, type: /** @type {const} */ ('integer'), min, max, messages: { invalid: `Vul een heel getal in van ${min} tot en met ${max}, of laat het leeg.` } });

/** Velden van het reisformulier (Zod via `shared/form-schema.js`); landen, types en de reisleider zijn id-lijsten. */
const TRIP_FIELDS = /** @type {const} */ ([
  { name: 'title', required: true, max: LIMITS.title, messages: { required: 'Vul een titel in.' } },
  { name: 'trip_code', max: LIMITS.trip_code },
  { name: 'slug' },
  { name: 'departure_date', type: 'date', required: true, check: isDate, messages: { required: 'Vul een geldige vertrekdatum in.', invalid: 'Vul een geldige vertrekdatum in.' } },
  { name: 'offer_until', type: 'date', check: isDate, messages: { invalid: 'Vul een geldige datum in, of laat het leeg.' } },
  moneyField('price'),
  moneyField('old_price'),
  moneyField('extra_costs'),
  moneyField('deposit'),
  { name: 'duration_label', max: LIMITS.duration_label },
  optionalIntegerField('duration_days', 1, 400),
  optionalIntegerField('capacity', 0, 10000),
  { name: 'price_note', max: LIMITS.price_note },
  { name: 'status_label', max: LIMITS.status_label },
  { name: 'tagline', max: LIMITS.tagline },
  { name: 'summary', type: 'textarea', max: LIMITS.summary },
  { name: 'body_html', type: 'richtext', max: LIMITS.body, messages: { max: 'De tekst is te lang.' } },
  { name: 'guaranteed', type: 'checkbox', checkedValue: '1' },
  { name: 'fully_booked', type: 'checkbox', checkedValue: '1' },
  { name: 'is_new', type: 'checkbox', checkedValue: '1' },
  { name: 'published', type: 'checkbox', checkedValue: '1' },
]);

/**
 * De slug van een reis: de ingevulde (in kleine letters), anders gemaakt uit de titel.
 * @param {{slug: string, title: string}} values Schone waarden.
 * @returns {string} Slug.
 */
const tripSlug = (values) => values.slug.toLowerCase() || slugify(values.title);

/** Het schema van het reisformulier: per veld de regels uit `TRIP_FIELDS`, plus de vorm van de (afgeleide) slug. */
const TRIP_SCHEMA = schemaFromFields(TRIP_FIELDS).superRefine((values, issues) => {
  if (!isValidSlug(tripSlug(values))) issues.addIssue({ code: 'custom', path: ['slug'], message: 'Gebruik alleen kleine letters, cijfers en streepjes (maximaal 80 tekens).' });
});

/**
 * Een getal uit een gecontroleerd veld, of null als het leeg of fout is.
 * @param {string} value Schone waarde.
 * @param {(string|undefined)} error Melding bij het veld.
 * @returns {(number|null)} Getal.
 */
const numberOrNull = (value, error) => (value && !error ? Number(value) : null);

/**
 * Leest en controleert de velden van een reis uit een formulier met het Zod-schema `TRIP_SCHEMA`.
 * @param {Record<string, unknown>} body Ingezonden velden.
 * @returns {{values: any, errors: Record<string, string>}} Opgeschoonde waarden en fouten per veld.
 */
function validateTrip(body) {
  const { values: form, errors } = parseForm(TRIP_SCHEMA, TRIP_FIELDS, body);
  /** @type {Record<string, (number|null)>} */
  const money = {};
  for (const [field, key] of Object.entries(MONEY_FIELDS)) money[key] = parseEuros(form[/** @type {keyof typeof form} */ (field)]).cents;
  // Een reis heeft hoogstens één reisleider; de koppeltabel `trip_guides` blijft, met één rij per reis.
  const guideIds = idList(body.reisleider).slice(0, 1);
  return {
    values: {
      title: form.title,
      slug: tripSlug(form),
      tripCode: form.trip_code,
      departureDate: form.departure_date,
      offerUntil: form.offer_until || null,
      ...money,
      durationLabel: form.duration_label,
      durationDays: numberOrNull(form.duration_days, errors.duration_days),
      capacity: numberOrNull(form.capacity, errors.capacity),
      priceNote: form.price_note,
      statusLabel: form.status_label,
      tagline: form.tagline,
      summary: form.summary,
      bodyHtml: errors.body_html ? '' : sanitizeHtml(form.body_html),
      guaranteed: form.guaranteed === '1',
      fullyBooked: form.fully_booked === '1',
      isNew: form.is_new === '1',
      published: form.published === '1',
      categoryIds: idList(body.categorie),
      guideIds,
    },
    errors,
  };
}

/**
 * Maakt de functies voor reizen.
 * @param {{db: AvantaDb}} options Database.
 * @returns {any} Functies.
 */
function createTrips(options) {
  const { db } = options;

  /**
   * Een pagina reizen voor de lijst in het CRM.
   * @param {{status: ('komend'|'vertrokken'|'concept'|'alle'), patterns: string[], limit: number, offset: number}} filter Filter.
   * @returns {Promise<any[]>} Reizen met landen en reisleiders als tekst.
   */
  const list = (filter) => db.query(
    `SELECT t.id, t.slug, t.title, t.trip_code, t.departure_date, t.published, t.fully_booked, t.capacity, t.managed_in_crm,
            ${bookedSeatsSql('t')} AS booked_seats,
            ARRAY(SELECT c.name FROM trip_category_links l JOIN trip_categories c ON c.id = l.category_id
                   WHERE l.trip_id = t.id AND c.kind = 'bestemming' ORDER BY c.sort_order, c.name) AS countries,
            ARRAY(SELECT g.name FROM trip_guides tg JOIN guides g ON g.id = tg.guide_id WHERE tg.trip_id = t.id ORDER BY tg.sort_order, g.name) AS guides
       FROM trips t
      WHERE CASE $1::text
              WHEN 'komend' THEN t.departure_date >= ${TODAY_SQL}
              WHEN 'vertrokken' THEN t.departure_date < ${TODAY_SQL}
              WHEN 'concept' THEN NOT t.published
              ELSE true END
        AND NOT EXISTS (SELECT 1 FROM unnest($2::text[]) AS term WHERE lower(t.title || ' ' || coalesce(t.trip_code, '') || ' ' || t.slug) NOT LIKE term)
      ORDER BY CASE WHEN $1::text = 'vertrokken' THEN NULL ELSE t.departure_date END ASC NULLS LAST,
               t.departure_date DESC NULLS LAST, t.title, t.id
      LIMIT $3 OFFSET $4`,
    [filter.status, filter.patterns, filter.limit, filter.offset],
  );

  /**
   * Eén reis met de id's van zijn categorieën en reisleiders (op volgorde).
   * @param {(number|string)} id Id.
   * @returns {Promise<(any|null)>} Reis of null.
   */
  const get = async (id) => {
    const [trip] = await db.query(
      `SELECT ${TRIP_COLUMNS},
              ARRAY(SELECT l.category_id FROM trip_category_links l WHERE l.trip_id = t.id ORDER BY l.category_id) AS category_ids,
              ARRAY(SELECT tg.guide_id FROM trip_guides tg WHERE tg.trip_id = t.id ORDER BY tg.sort_order, tg.guide_id) AS guide_ids,
              ${bookedSeatsSql('t')} AS booked_seats,
              u.name AS updated_by_name
         FROM trips t LEFT JOIN users u ON u.id = t.updated_by
        WHERE t.id = $1`,
      [Number(id)],
    );
    return trip || null;
  };

  /**
   * De keuzelijsten: alle categorieën (per soort) en alle reisleiders.
   * @returns {Promise<{categories: any[], guides: any[]}>} Keuzes.
   */
  const choices = async () => {
    const [categories, guides] = await Promise.all([
      db.query('SELECT id, name, kind FROM trip_categories ORDER BY kind, sort_order, name, id'),
      db.query('SELECT id, name, published FROM guides ORDER BY name, id'),
    ]);
    return { categories, guides };
  };

  /**
   * Schrijft de categorieën en reisleiders van een reis opnieuw (alleen bestaande id's).
   * @param {AvantaDbClient} client Transactie-client.
   * @param {number} tripId Id van de reis.
   * @param {any} values Waarden uit `validateTrip`.
   * @returns {Promise<void>}
   */
  const writeLinks = async (client, tripId, values) => {
    await client.query('DELETE FROM trip_category_links WHERE trip_id = $1', [tripId]);
    await client.query(
      'INSERT INTO trip_category_links (trip_id, category_id) SELECT $1, c.id FROM trip_categories c WHERE c.id = ANY($2::int[])',
      [tripId, values.categoryIds],
    );
    await client.query('DELETE FROM trip_guides WHERE trip_id = $1', [tripId]);
    await client.query(
      `INSERT INTO trip_guides (trip_id, guide_id, sort_order)
         SELECT $1, g.id, chosen.position FROM unnest($2::int[]) WITH ORDINALITY AS chosen(id, position) JOIN guides g ON g.id = chosen.id`,
      [tripId, values.guideIds],
    );
  };

  /** De waarden van een reis in de volgorde van de kolommen in `create` en `update` ($2 t/m $23). */
  const columnValues = (values) => [values.slug, values.title, values.tagline, values.summary, values.bodyHtml, values.tripCode || null,
    values.departureDate, values.durationLabel, values.durationDays, values.priceCents, values.oldPriceCents, values.offerUntil,
    values.extraCostsCents, values.depositCents, values.priceNote, values.statusLabel, values.guaranteed, values.fullyBooked,
    values.isNew, values.capacity, values.published, values.userId];

  /**
   * Maakt een nieuwe reis.
   * @param {any} values Waarden uit `validateTrip`.
   * @param {{userId: number, audit: Function}} context Gebruiker en audit (`(client, id) => Promise`).
   * @returns {Promise<{id?: number, errors?: any}>} Het nieuwe id, of fouten.
   */
  const create = async (values, context) => {
    try {
      return await db.transaction(async (client) => {
        const [row] = await client.query(
          `INSERT INTO trips (slug, title, tagline, summary, body_html, trip_code, departure_date, duration_label, duration_days,
             price_cents, old_price_cents, offer_until, extra_costs_cents, deposit_cents, price_note, status_label, guaranteed,
             fully_booked, is_new, capacity, published, updated_by, managed_in_crm)
           VALUES ($1,$2,$3,$4,$5,$6,$7,$8,$9,$10,$11,$12,$13,$14,$15,$16,$17,$18,$19,$20,$21,$22, true) RETURNING id`,
          columnValues({ ...values, userId: context.userId }),
        );
        await writeLinks(client, row.id, values);
        await client.query('DELETE FROM redirects WHERE from_path = $1', [tripPath(values.slug)]);
        await context.audit(client, row.id);
        return { id: row.id };
      });
    } catch (error) {
      if (isDuplicateSlug(asError(error))) return { errors: { slug: 'Deze slug is al in gebruik door een andere reis.' } };
      throw error;
    }
  };

  /**
   * Wijzigt een reis; bij een andere slug komt er een 301 van het oude adres.
   * @param {(number|string)} id Id.
   * @param {any} values Waarden uit `validateTrip`.
   * @param {{userId: number, audit: Function}} context Gebruiker en audit (`(client) => Promise`).
   * @returns {Promise<{status: ('ok'|'weg'|'fout'), errors?: any, moved?: boolean}>} Uitkomst.
   */
  const update = async (id, values, context) => {
    try {
      return await db.transaction(async (client) => {
        const [current] = await client.query('SELECT id, slug FROM trips WHERE id = $1 FOR UPDATE', [Number(id)]);
        if (!current) return { status: 'weg' };
        await client.query(
          `UPDATE trips SET slug = $2, title = $3, tagline = $4, summary = $5, body_html = $6, trip_code = $7, departure_date = $8,
             duration_label = $9, duration_days = $10, price_cents = $11, old_price_cents = $12, offer_until = $13,
             extra_costs_cents = $14, deposit_cents = $15, price_note = $16, status_label = $17, guaranteed = $18,
             fully_booked = $19, is_new = $20, capacity = $21, published = $22, updated_by = $23, managed_in_crm = true,
             updated_at = now()
           WHERE id = $1`,
          [current.id, ...columnValues({ ...values, userId: context.userId })],
        );
        await writeLinks(client, current.id, values);
        // Altijd een 301, ook bij een concept: een reis kan eerder gepubliceerd zijn geweest (en dat staat nergens vast).
        const moved = current.slug !== values.slug;
        if (moved) await recordMove(client, { fromPath: tripPath(current.slug), toPath: tripPath(values.slug), userId: context.userId, note: 'Automatisch: slug van reis gewijzigd' });
        await context.audit(client);
        return { status: 'ok', moved };
      });
    } catch (error) {
      if (isDuplicateSlug(asError(error))) return { status: 'fout', errors: { slug: 'Deze slug is al in gebruik door een andere reis.' } };
      throw error;
    }
  };

  /**
   * Zoekt een vrije slug voor een kopie: `<slug>-kopie`, `<slug>-kopie-2`, … (niet in gebruik door een reis en geen
   * oud adres in de doorverwijzingen).
   * @param {AvantaDbClient} client Transactie-client.
   * @param {string} slug Slug van de originele reis.
   * @returns {Promise<string>} Vrije slug.
   */
  const freeCopySlug = async (client, slug) => {
    const base = `${slug.slice(0, MAX_SLUG_LENGTH - COPY_SUFFIX_ROOM).replace(/-+$/, '')}-kopie`;
    const rows = await client.query(
      `SELECT slug FROM trips WHERE slug = $1 OR slug LIKE $1 || '-%'
       UNION SELECT substring(from_path FROM 7 FOR length(from_path) - 7) FROM redirects WHERE from_path = '/reis/' || $1 || '/' OR from_path LIKE '/reis/' || $1 || '-%'`,
      [base],
    );
    const taken = new Set(rows.map((row) => row.slug));
    for (let number = 1; ; number++) {
      const candidate = number === 1 ? base : `${base}-${number}`;
      if (!taken.has(candidate)) return candidate;
    }
  };

  /**
   * Kopieert een reis naar een nieuw vertrek: een concept met dezelfde teksten, prijs, landen, reistypes, reisleiders
   * en foto's, zonder vertrekdatum, aanbieding (had die een einddatum, dan met de oude prijs), statustekst, *gegarandeerd* en *volgeboekt*; aanmeldingen gaan niet mee.
   * @param {(number|string)} id Id van de originele reis.
   * @param {{userId: number, audit: Function}} context Gebruiker en audit (`(client, newId) => Promise`).
   * @returns {Promise<{status: ('ok'|'weg'), id?: number}>} Uitkomst en het id van de kopie.
   */
  const copy = async (id, context) => {
    // Gelijktijdige kopieën van verschillende reizen kunnen toch dezelfde slug kiezen: dan opnieuw proberen.
    for (let attempt = 1; ; attempt++) {
      try {
        return await copyOnce(id, context);
      } catch (error) {
        if (!isDuplicateSlug(asError(error)) || attempt >= 3) throw error;
      }
    }
  };

  /**
   * Eén poging van `copy`, in één transactie.
   * @param {(number|string)} id Id van de originele reis.
   * @param {{userId: number, audit: Function}} context Gebruiker en audit.
   * @returns {Promise<{status: ('ok'|'weg'), id?: number}>} Uitkomst.
   */
  const copyOnce = (id, context) => db.transaction(async (client) => {
    // FOR UPDATE: twee kopieën van dezelfde reis lopen na elkaar, zodat de tweede de slug van de eerste al ziet.
    const [original] = await client.query('SELECT id, slug FROM trips WHERE id = $1 FOR UPDATE', [Number(id)]);
    if (!original) return { status: 'weg' };
    const slug = await freeCopySlug(client, original.slug);
    const [row] = await client.query(
      `INSERT INTO trips (slug, title, tagline, summary, body_html, trip_code, departure_date, duration_label, duration_days,
         price_cents, old_price_cents, offer_until, extra_costs_cents, deposit_cents, price_note, status_label, guaranteed,
         fully_booked, is_new, capacity, published, hero_image_url, card_image_url, gallery, gallery_title, gallery_subtitle,
         updated_by, managed_in_crm)
       SELECT $2, title, tagline, summary, body_html, trip_code, NULL, duration_label, duration_days,
              CASE WHEN offer_until IS NOT NULL THEN COALESCE(old_price_cents, price_cents) ELSE price_cents END, NULL, NULL, extra_costs_cents, deposit_cents, price_note, '', false,
              false, is_new, capacity, false, hero_image_url, card_image_url, gallery, gallery_title, gallery_subtitle,
              $3, true
         FROM trips WHERE id = $1
       RETURNING id`,
      [original.id, slug, context.userId],
    );
    await client.query('INSERT INTO trip_category_links (trip_id, category_id) SELECT $2, category_id FROM trip_category_links WHERE trip_id = $1', [original.id, row.id]);
    // Hoogstens één reisleider per reis (unieke index op trip_id sinds migratie 35).
    await client.query(
      'INSERT INTO trip_guides (trip_id, guide_id, sort_order) SELECT $2, guide_id, 0 FROM trip_guides WHERE trip_id = $1 ORDER BY sort_order, guide_id LIMIT 1',
      [original.id, row.id],
    );
    await client.query(
      'INSERT INTO trip_media (trip_id, media_id, role, sort_order) SELECT $2, media_id, role, sort_order FROM trip_media WHERE trip_id = $1 ORDER BY id',
      [original.id, row.id],
    );
    await context.audit(client, row.id);
    return { status: 'ok', id: row.id };
  });

  return { list, get, choices, create, update, copy };
}

module.exports = { createTrips, validateTrip, parseEuros, eurosText, isDate, LIMITS };
