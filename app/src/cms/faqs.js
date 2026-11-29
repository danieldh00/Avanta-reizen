// @ts-check
/**
 * Veelgestelde vragen beheren (CMS-pakket I3, migratie 21): categorieën met een volgorde (`faq_categories`) en vragen
 * met een opgemaakt antwoord (`faqs`). `faqs.category` is een afgeleide kopie van de categorienaam (de site, het
 * FAQ-blok en de keuzelijst van blokken lezen die); hij wordt in dezelfde transactie bijgewerkt. Een vraag die hier is
 * gemaakt of gewijzigd krijgt `managed_in_crm`, zodat de WordPress-import hem laat staan. Elke wijziging schrijft de
 * audit in dezelfde transactie. Alle vragen met gebonden parameters.
 */
const { schemaFromFields, parseForm } = require('../shared/form-schema');
const { slugify } = require('../trips/slugs');
const { sanitizeHtml } = require('../../tools/import/sanitize');
const { validId } = require('../shared/text');

/** Maximale lengtes en aantallen. */
const FAQ_LIMITS = { category: 120, question: 300, answer: 20_000, categories: 50, questions: 500 };

/** Volgorde in de lijst: een heel getal, leeg = 0. */
const SORT_ORDER_FIELD = /** @type {const} */ ({ name: 'sort_order', type: 'integer', min: -999_999, max: 999_999, messages: { invalid: 'Vul een heel getal in.' } });

/**
 * De volgorde uit een gecontroleerd formulier.
 * @param {string} value Schone waarde.
 * @param {(string|undefined)} error Melding bij het veld.
 * @returns {number} Volgorde (0 als leeg of ongeldig).
 */
const sortOrderOf = (value, error) => (value && !error ? Number(value) : 0);

/**
 * Velden van een FAQ-categorie (Zod via `shared/form-schema.js`). De naam mag geen `<` of `>` bevatten (het FAQ-blok
 * kiest een categorie op naam).
 */
const CATEGORY_FIELDS = /** @type {const} */ ([
  { name: 'name', required: true, max: FAQ_LIMITS.category, check: (/** @type {string} */ value) => !/[<>]/.test(value), messages: { required: 'Vul een naam in.', invalid: 'Gebruik geen < of >.' } },
  SORT_ORDER_FIELD,
]);
const CATEGORY_SCHEMA = schemaFromFields(CATEGORY_FIELDS);

/**
 * Leest en controleert een categorie met het Zod-schema `CATEGORY_SCHEMA`.
 * @param {Record<string, unknown>} body Ingezonden velden.
 * @returns {{values: {name: string, sortOrder: number}, errors: Record<string, string>}} Waarden en fouten.
 */
function validateCategoryFields(body) {
  const { values, errors } = parseForm(CATEGORY_SCHEMA, CATEGORY_FIELDS, body);
  return { values: { name: values.name, sortOrder: sortOrderOf(values.sort_order, errors.sort_order) }, errors };
}

/** Velden van een vraag; het antwoord is opgemaakte tekst en gaat door `sanitizeHtml`. */
const QUESTION_FIELDS = /** @type {const} */ ([
  { name: 'question', required: true, max: FAQ_LIMITS.question, messages: { required: 'Vul een vraag in.' } },
  { name: 'category_id', required: true, check: validId, messages: { required: 'Kies een categorie.', invalid: 'Kies een categorie.' } },
  { name: 'answer', type: 'richtext', max: FAQ_LIMITS.answer },
  SORT_ORDER_FIELD,
]);

/** Het schema van een vraag: de regels uit `QUESTION_FIELDS`, plus een antwoord dat na het opschonen niet leeg is. */
const QUESTION_SCHEMA = schemaFromFields(QUESTION_FIELDS).superRefine((values, issues) => {
  if (values.answer.length <= FAQ_LIMITS.answer && !sanitizeHtml(values.answer)) issues.addIssue({ code: 'custom', path: ['answer'], message: 'Vul een antwoord in.' });
});

/**
 * Leest en controleert een vraag met het Zod-schema `QUESTION_SCHEMA`; het antwoord gaat door `sanitizeHtml`.
 * @param {Record<string, unknown>} body Ingezonden velden.
 * @returns {{values: {question: string, categoryId: string, answerHtml: string, answerInput: string, sortOrder: number}, errors: Record<string, string>}} Waarden en fouten.
 */
function validateQuestionFields(body) {
  const { values, errors } = parseForm(QUESTION_SCHEMA, QUESTION_FIELDS, body);
  return {
    values: {
      question: values.question,
      categoryId: values.category_id,
      answerHtml: errors.answer ? '' : sanitizeHtml(values.answer),
      answerInput: values.answer,
      sortOrder: sortOrderOf(values.sort_order, errors.sort_order),
    },
    errors,
  };
}

/**
 * Maakt de functies voor de FAQ.
 * @param {{db: AvantaDb}} options Database.
 * @returns {any} Functies.
 */
function createFaqs(options) {
  const { db } = options;

  /**
   * Alle categorieën (op volgorde en naam) met hun vragen (op volgorde en vraag), en vragen zonder categorie apart.
   * @returns {Promise<{categories: any[], loose: any[]}>} Categorieën met `questions`, en losse vragen.
   */
  const overview = async () => {
    const [categories, questions] = await Promise.all([
      db.query('SELECT id, name, sort_order FROM faq_categories ORDER BY sort_order, name LIMIT $1', [FAQ_LIMITS.categories * 2]),
      db.query('SELECT id, question, category, category_id, sort_order FROM faqs ORDER BY sort_order, question LIMIT $1', [FAQ_LIMITS.questions * 2]),
    ]);
    const byCategory = new Map(categories.map((category) => [category.id, { ...category, questions: [] }]));
    const loose = [];
    for (const question of questions) {
      const category = byCategory.get(question.category_id);
      if (category) category.questions.push(question);
      else loose.push(question);
    }
    return { categories: [...byCategory.values()], loose };
  };

  /**
   * Eén categorie.
   * @param {(number|string)} id Id.
   * @returns {Promise<(any|null)>} Rij met `question_count`, of null.
   */
  const getCategory = async (id) => {
    if (!validId(id)) return null;
    const [row] = await db.query(
      'SELECT c.id, c.name, c.sort_order, (SELECT count(*)::int FROM faqs f WHERE f.category_id = c.id) AS question_count FROM faq_categories c WHERE c.id = $1',
      [Number(id)],
    );
    return row || null;
  };

  /**
   * Eén vraag.
   * @param {(number|string)} id Id.
   * @returns {Promise<(any|null)>} Rij of null.
   */
  const getQuestion = async (id) => {
    if (!validId(id)) return null;
    const [row] = await db.query('SELECT id, slug, question, answer_html, category, category_id, sort_order, updated_at FROM faqs WHERE id = $1', [Number(id)]);
    return row || null;
  };

  /**
   * Maakt een categorie.
   * @param {{name: string, sortOrder: number}} values Uit `validateCategoryFields`.
   * @param {{userId: number, audit: Function}} context Gebruiker en audit (`(client, id) => Promise`).
   * @returns {Promise<{id?: number, errors?: any}>} Nieuw id of fouten.
   */
  const createCategory = (values, context) => db.transaction(async (client) => {
    await client.query('SELECT pg_advisory_xact_lock(hashtext($1))', ['faq-categorieen']);
    const [{ count }] = await client.query('SELECT count(*)::int AS count FROM faq_categories');
    if (count >= FAQ_LIMITS.categories) return { errors: { name: `Er zijn hoogstens ${FAQ_LIMITS.categories} categorieën.` } };
    const [row] = await client.query(
      'INSERT INTO faq_categories (name, sort_order, updated_by) VALUES ($1, $2, $3) ON CONFLICT DO NOTHING RETURNING id',
      [values.name, values.sortOrder, context.userId],
    );
    if (!row) return { errors: { name: 'Deze categorie bestaat al.' } };
    await context.audit(client, row.id);
    return { id: row.id };
  });

  /**
   * Wijzigt een categorie; een andere naam gaat mee naar de vragen (`faqs.category`).
   * @param {(number|string)} id Id.
   * @param {{name: string, sortOrder: number}} values Uit `validateCategoryFields`.
   * @param {{userId: number, audit: Function}} context Gebruiker en audit.
   * @returns {Promise<{status: ('ok'|'weg'|'fout'), errors?: any, renamed?: boolean}>} Uitkomst.
   */
  const updateCategory = (id, values, context) => db.transaction(async (client) => {
    if (!validId(id)) return { status: 'weg' };
    await client.query('SELECT pg_advisory_xact_lock(hashtext($1))', ['faq-categorieen']);
    const [category] = await client.query('SELECT id, name FROM faq_categories WHERE id = $1 FOR UPDATE', [Number(id)]);
    if (!category) return { status: 'weg' };
    const [other] = await client.query('SELECT id FROM faq_categories WHERE lower(name) = lower($1) AND id <> $2', [values.name, category.id]);
    if (other) return { status: 'fout', errors: { name: 'Deze categorie bestaat al.' } };
    await client.query(
      'UPDATE faq_categories SET name = $2, sort_order = $3, updated_at = now(), updated_by = $4 WHERE id = $1',
      [category.id, values.name, values.sortOrder, context.userId],
    );
    const renamed = values.name !== category.name;
    if (renamed) {
      await client.query('UPDATE faqs SET category = $2, managed_in_crm = true, updated_at = now(), updated_by = $3 WHERE category_id = $1', [category.id, values.name, context.userId]);
    }
    await context.audit(client);
    return { status: 'ok', renamed };
  });

  /**
   * Verwijdert een lege categorie.
   * @param {(number|string)} id Id.
   * @param {{audit: Function}} context Audit.
   * @returns {Promise<{status: ('ok'|'weg'|'vol')}>} Uitkomst (`vol`: er staan nog vragen in).
   */
  const removeCategory = (id, context) => db.transaction(async (client) => {
    if (!validId(id)) return { status: 'weg' };
    const [category] = await client.query('SELECT id FROM faq_categories WHERE id = $1 FOR UPDATE', [Number(id)]);
    if (!category) return { status: 'weg' };
    const [used] = await client.query('SELECT 1 AS used FROM faqs WHERE category_id = $1 LIMIT 1', [category.id]);
    if (used) return { status: 'vol' };
    await client.query('DELETE FROM faq_categories WHERE id = $1', [category.id]);
    await context.audit(client);
    return { status: 'ok' };
  });

  /**
   * Zoekt de gekozen categorie op en houdt die vast tot het einde van de transactie.
   * @param {AvantaDbClient} client Databaseclient in een transactie.
   * @param {string} categoryId Gekozen id.
   * @returns {Promise<(any|null)>} Categorie of null.
   */
  const lockCategory = async (client, categoryId) => {
    const [category] = await client.query('SELECT id, name FROM faq_categories WHERE id = $1 FOR SHARE', [Number(categoryId)]);
    return category || null;
  };

  /**
   * Maakt een vraag; de slug (alleen voor oude adressen, die naar /faq/ verwijzen) komt uit de vraag en is uniek.
   * @param {any} values Uit `validateQuestionFields`.
   * @param {{userId: number, audit: Function}} context Gebruiker en audit (`(client, id) => Promise`).
   * @returns {Promise<{id?: number, errors?: any}>} Nieuw id of fouten.
   */
  const createQuestion = (values, context) => db.transaction(async (client) => {
    await client.query('SELECT pg_advisory_xact_lock(hashtext($1))', ['faq-vragen']);
    const [{ count }] = await client.query('SELECT count(*)::int AS count FROM faqs');
    if (count >= FAQ_LIMITS.questions) return { errors: { question: `Er zijn hoogstens ${FAQ_LIMITS.questions} vragen.` } };
    const category = await lockCategory(client, values.categoryId);
    if (!category) return { errors: { category_id: 'Kies een categorie.' } };
    const base = slugify(values.question).slice(0, 80).replace(/-+$/, '') || 'vraag';
    for (let number = 1; number <= 50; number += 1) {
      const slug = number === 1 ? base : `${base}-${number}`;
      const [row] = await client.query(
        `INSERT INTO faqs (slug, question, answer_html, category, category_id, sort_order, managed_in_crm, updated_by)
         VALUES ($1, $2, $3, $4, $5, $6, true, $7) ON CONFLICT (slug) DO NOTHING RETURNING id`,
        [slug, values.question, values.answerHtml, category.name, category.id, values.sortOrder, context.userId],
      );
      if (row) {
        await context.audit(client, row.id);
        return { id: row.id };
      }
    }
    return { errors: { question: 'Er bestaan al te veel vragen met deze tekst.' } };
  });

  /**
   * Wijzigt een vraag.
   * @param {(number|string)} id Id.
   * @param {any} values Uit `validateQuestionFields`.
   * @param {{userId: number, audit: Function}} context Gebruiker en audit.
   * @returns {Promise<{status: ('ok'|'weg'|'fout'), errors?: any}>} Uitkomst.
   */
  const updateQuestion = (id, values, context) => db.transaction(async (client) => {
    if (!validId(id)) return { status: 'weg' };
    const [question] = await client.query('SELECT id FROM faqs WHERE id = $1 FOR UPDATE', [Number(id)]);
    if (!question) return { status: 'weg' };
    const category = await lockCategory(client, values.categoryId);
    if (!category) return { status: 'fout', errors: { category_id: 'Kies een categorie.' } };
    await client.query(
      `UPDATE faqs SET question = $2, answer_html = $3, category = $4, category_id = $5, sort_order = $6, managed_in_crm = true,
         updated_at = now(), updated_by = $7 WHERE id = $1`,
      [question.id, values.question, values.answerHtml, category.name, category.id, values.sortOrder, context.userId],
    );
    await context.audit(client);
    return { status: 'ok' };
  });

  /**
   * Verwijdert een vraag.
   * @param {(number|string)} id Id.
   * @param {{audit: Function}} context Audit.
   * @returns {Promise<{status: ('ok'|'weg')}>} Uitkomst.
   */
  const removeQuestion = (id, context) => db.transaction(async (client) => {
    if (!validId(id)) return { status: 'weg' };
    const [question] = await client.query('DELETE FROM faqs WHERE id = $1 RETURNING id', [Number(id)]);
    if (!question) return { status: 'weg' };
    await context.audit(client);
    return { status: 'ok' };
  });

  return { overview, getCategory, getQuestion, createCategory, updateCategory, removeCategory, createQuestion, updateQuestion, removeQuestion };
}

module.exports = { createFaqs, validateCategoryFields, validateQuestionFields, FAQ_LIMITS };
