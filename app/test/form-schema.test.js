// Tests van shared/form-schema.js: Zod-schema uit velddefinities, schoonmaken en de eerste melding per veld.
const test = require('node:test');
const assert = require('node:assert/strict');
const { fieldSchema, schemaFromFields, parseForm, cleanFieldInput, isValidDate } = require('../src/shared/form-schema');

const FIELDS = [
  { name: 'naam', required: true, max: 5 },
  { name: 'keuze', type: 'radio', options: [{ value: 'a' }, { value: 'b' }] },
  { name: 'mail', type: 'email' },
  { name: 'tel', type: 'tel' },
  { name: 'datum', type: 'date' },
  { name: 'tekst', type: 'textarea' },
  { name: 'akkoord', type: 'checkbox', required: true },
];

test('cleanFieldInput: stuurtekens weg, witruimte samen (niet in een tekstvak), vinkje alleen als ja', () => {
  assert.equal(cleanFieldInput({}, '  a \u0000 b  '), 'a b');
  assert.equal(cleanFieldInput({ type: 'textarea' }, 'regel 1\r\n  regel 2 '), 'regel 1\n  regel 2');
  assert.equal(cleanFieldInput({ type: 'checkbox' }, 'ja'), 'ja');
  assert.equal(cleanFieldInput({ type: 'checkbox' }, 'on'), '');
  assert.equal(cleanFieldInput({}, ['lijst']), '');
});

test('isValidDate kent alleen bestaande datums', () => {
  assert.equal(isValidDate('2024-02-29'), true);
  assert.equal(isValidDate('2023-02-29'), false);
  assert.equal(isValidDate('29-02-2024'), false);
});

test('parseForm: schone waarden en per veld de eerste melding', () => {
  const schema = schemaFromFields(FIELDS, { consentMessage: 'Vink aan.' });
  const bad = parseForm(schema, FIELDS, { naam: 'te lange naam', keuze: 'c', mail: 'geen', tel: 'abc', datum: '2023-02-30', akkoord: 'nee' });
  assert.deepEqual(bad.errors, {
    naam: 'Maximaal 5 tekens.',
    keuze: 'Kies een van de opties.',
    mail: 'Vul een geldig e-mailadres in.',
    tel: 'Vul een geldig telefoonnummer in.',
    datum: 'Vul een geldige datum in.',
    akkoord: 'Vink aan.',
  });
  assert.equal(bad.values.naam, 'te lange naam', 'waarden blijven er bij een fout');

  const empty = parseForm(schema, FIELDS, {});
  assert.deepEqual(empty.errors, { naam: 'Dit veld is verplicht.', akkoord: 'Vink aan.' }, 'lege niet-verplichte velden zijn goed');

  const good = parseForm(schema, FIELDS, { naam: 'Jan', keuze: 'b', mail: 'jan@example.com', tel: '+31 6 1234 5678', datum: '2024-02-29', tekst: 'hoi', akkoord: 'ja' });
  assert.deepEqual(good.errors, {});
  assert.equal(good.values.keuze, 'b');
});

test('fieldSchema zonder eigen melding gebruikt de standaardmelding bij een vinkje', () => {
  const result = fieldSchema({ name: 'akkoord', type: 'checkbox', required: true }).safeParse('');
  assert.equal(result.success, false);
  assert.equal(result.error.issues[0].message, 'Ga akkoord om verder te gaan.');
});

test('parseForm: een melding zonder veld komt onder _form', () => {
  const schema = schemaFromFields([{ name: 'a' }]).superRefine((_values, issues) => issues.addIssue({ code: 'custom', path: [], message: 'Algemeen.' }));
  assert.deepEqual(parseForm(schema, [{ name: 'a' }], {}).errors, { _form: 'Algemeen.' });
});
