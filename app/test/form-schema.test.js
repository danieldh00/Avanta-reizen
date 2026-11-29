// Tests van shared/form-schema.js: Zod-schema uit velddefinities, schoonmaken en de eerste melding per veld.
const test = require('node:test');
const assert = require('node:assert/strict');
const { fieldSchema, schemaFromFields, parseForm, parseFormAsync, cleanFieldInput, isValidDate, idList } = require('../src/shared/form-schema');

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

test('cleanFieldInput: opgemaakte tekst en wachtwoorden blijven ongewijzigd, vinkje met eigen waarde', () => {
  assert.equal(cleanFieldInput({ type: 'richtext' }, '  <p>a  b</p>\r\n'), '  <p>a  b</p>\r\n');
  assert.equal(cleanFieldInput({ type: 'password' }, ' geheim  wachtwoord '), ' geheim  wachtwoord ');
  assert.equal(cleanFieldInput({ type: 'checkbox', checkedValue: '1' }, '1'), '1');
  assert.equal(cleanFieldInput({ type: 'checkbox', checkedValue: '1' }, 'ja'), '');
});

test('parseForm: heel getal, eigen controle en eigen meldingen per veld', () => {
  const fields = [
    { name: 'aantal', type: 'integer', min: 0, max: 10 },
    { name: 'volgorde', type: 'integer', min: -5, max: 5, messages: { invalid: 'Vul een heel getal in.' } },
    { name: 'slug', check: (value) => /^[a-z-]+$/.test(value), messages: { invalid: 'Alleen kleine letters.' } },
    { name: 'titel', required: true, max: 3, messages: { required: 'Vul een titel in.', max: 'Te lang.' } },
    { name: 'vrij', check: () => false },
  ];
  const schema = schemaFromFields(fields);
  assert.deepEqual(parseForm(schema, fields, { aantal: '11', volgorde: '1,5', slug: 'A', vrij: 'x' }).errors, {
    aantal: 'Vul een heel getal in van 0 tot en met 10.',
    volgorde: 'Vul een heel getal in.',
    slug: 'Alleen kleine letters.',
    titel: 'Vul een titel in.',
    vrij: 'Deze waarde klopt niet.',
  });
  assert.deepEqual(parseForm(schema, fields, { titel: 'lang' }).errors, { titel: 'Te lang.' }, 'de lengte geldt niet voor een getal');
  assert.deepEqual(parseForm(schema, fields, { aantal: '10', volgorde: '-5', slug: 'a-b', titel: 'ok' }).errors, {});
});

test('parseForm: alleen eigen velden van de invoer tellen', () => {
  const fields = [{ name: 'toString', required: true }];
  assert.deepEqual(parseForm(schemaFromFields(fields), fields, {}).errors, { toString: 'Dit veld is verplicht.' });
  assert.deepEqual(parseForm(schemaFromFields(fields), fields, undefined).errors, { toString: 'Dit veld is verplicht.' });
});

test('parseFormAsync wacht op een controle die moet wachten', async () => {
  const fields = [{ name: 'code' }];
  const schema = schemaFromFields(fields).superRefine(async (values, issues) => {
    await new Promise((resolve) => setImmediate(resolve));
    if (values.code !== 'goed') issues.addIssue({ code: 'custom', path: ['code'], message: 'Fout.' });
  });
  assert.deepEqual((await parseFormAsync(schema, fields, { code: 'mis' })).errors, { code: 'Fout.' });
  assert.deepEqual((await parseFormAsync(schema, fields, { code: 'goed' })).errors, {});
});

test('idList: alleen gehele getallen, zonder dubbele', () => {
  assert.deepEqual(idList(['3', '3', '12', 'x', '1234567890', 5]), [3, 12]);
  assert.deepEqual(idList('7'), [7]);
  assert.deepEqual(idList(undefined), []);
});

test('newPasswordRule: eerst de wachtwoordcontrole, dan de herhaling', async () => {
  const { newPasswordRule, NEW_PASSWORD_FIELDS } = require('../src/security/password-check');
  const seen = [];
  const passwordCheck = { problem: async (password, context) => { seen.push(context.email); return password === 'zwak' ? 'Te zwak.' : ''; } };
  const schema = schemaFromFields(NEW_PASSWORD_FIELDS).superRefine(newPasswordRule(passwordCheck, () => 'jan@example.com'));
  assert.deepEqual((await parseFormAsync(schema, NEW_PASSWORD_FIELDS, { password: 'zwak', password2: 'anders' })).errors, { password: 'Te zwak.' });
  assert.deepEqual((await parseFormAsync(schema, NEW_PASSWORD_FIELDS, { password: 'sterk genoeg', password2: 'anders' })).errors, { password2: 'De wachtwoorden zijn niet gelijk.' });
  assert.deepEqual((await parseFormAsync(schema, NEW_PASSWORD_FIELDS, { password: ' sterk genoeg ', password2: ' sterk genoeg ' })).errors, {});
  assert.deepEqual(seen, ['jan@example.com', 'jan@example.com', 'jan@example.com']);
  const withName = schemaFromFields([{ name: 'naam', required: true }, ...NEW_PASSWORD_FIELDS]).superRefine(newPasswordRule(passwordCheck, () => ''));
  assert.deepEqual((await parseFormAsync(withName, [{ name: 'naam' }, ...NEW_PASSWORD_FIELDS], { password: 'zwak' })).errors, { naam: 'Dit veld is verplicht.', password: 'Te zwak.' }, 'de wachtwoordregel draait ook als een ander veld fout is');
  const single = schemaFromFields([{ name: 'password', type: 'password' }]).superRefine(newPasswordRule(passwordCheck, () => '', { repeat: false }));
  assert.deepEqual((await parseFormAsync(single, [{ name: 'password', type: 'password' }], { password: 'sterk genoeg' })).errors, {});
});
