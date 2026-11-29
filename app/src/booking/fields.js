// @ts-check
/**
 * Velden van het aanmeldformulier (gelijk aan het huidige formulier) en de controle van de invoer.
 * Velden met `sensitive: true` worden versleuteld opgeslagen (bijzondere persoonsgegevens en paspoortgegevens).
 * Een veld met `consentFor` is het losse toestemmingsvinkje (AVG art. 9.2a) voor dat bijzondere veld: niet verplicht,
 * maar wie het bijzondere veld invult, moet het aanvinken.
 * Velden met `guardian: true` horen bij de ouder of voogd: verplicht als de deelnemer op de dag van aanmelden jonger is
 * dan `GUARDIAN_AGE` (art. 8 AVG, art. 5 UAVG), anders worden ze leeggemaakt en niet opgeslagen (dataminimalisatie).
 * De controle is een Zod-schema uit dezelfde velden (`bookingSchema`, met `shared/form-schema.js`).
 */

const { schemaFromFields, parseForm, isValidDate } = require('../shared/form-schema');

/** Versie van de toestemmingsteksten; komt bij elke toestemming in `consents.text_version`. Verhogen bij een nieuwe tekst. */
const CONSENT_TEXT_VERSION = '2026-11-23';

/** Vaste bedragen bij elke aanmelding (in centen): SGR-garantie en boekingskosten (vervallen bij het totaalbedrag). */
const SGR_CENTS = 500;
const BOOKING_FEE_CENTS = 1500;

/** Jonger dan deze leeftijd (in jaren, op de dag van aanmelden) geeft een ouder of voogd de toestemmingen. */
const GUARDIAN_AGE = 16;

/** Velden van de ouder of voogd die verplicht zijn bij een deelnemer onder `GUARDIAN_AGE` (telefoon is vrijwillig). */
const GUARDIAN_REQUIRED = ['guardian_name', 'guardian_relation', 'guardian_email', 'consent_guardian'];

const YES_NO = [{ value: 'ja', label: 'ja' }, { value: 'nee', label: 'nee' }];

/**
 * Eén veld van het formulier (zie de kop van dit bestand voor `sensitive`, `consentFor` en `guardian`).
 * @typedef {{name: string, label: string, type?: string, required?: boolean, max?: number, help?: string,
 *   options?: {value: string, label: string}[], sensitive?: boolean, guardian?: boolean, consentFor?: string,
 *   store?: boolean, full?: boolean}} BookingField
 */

/**
 * Alle velden, per groep, in de volgorde van het formulier.
 * @type {{title: string, intro?: string, guardian?: boolean, fields: BookingField[]}[]}
 */
const FIELD_GROUPS = [
  {
    title: 'Persoonlijke gegevens',
    fields: [
      { name: 'gender', label: 'Geslacht', type: 'radio', required: true, options: [{ value: 'man', label: 'Man' }, { value: 'vrouw', label: 'Vrouw' }] },
      { name: 'first_names', label: 'Voornamen (voluit!) volgens paspoort', required: true, max: 120, help: 'Voornamen zoals in je paspoort. Kosten die voortvloeien uit verkeerde opgave zijn voor eigen rekening.' },
      { name: 'call_name', label: 'Roepnaam', required: true, max: 60 },
      { name: 'last_name', label: 'Achternaam', required: true, max: 120, help: 'Achternaam volgens paspoort. Getrouwde dames voeren hier hun meisjesnaam in (evt. gevolgd door e/v: echtgenoot van...).' },
      { name: 'birth_date', label: 'Geboortedatum', type: 'date', required: true, sensitive: true },
      { name: 'mobile', label: 'Mobiel telefoonnummer', type: 'tel', required: true, max: 30 },
      { name: 'phone', label: 'Telefoonnummer', type: 'tel', max: 30 },
      { name: 'email', label: 'E-mailadres', type: 'email', required: true, max: 200 },
      { name: 'email_confirm', label: 'Bevestig e-mailadres', type: 'email', required: true, max: 200, store: false },
      { name: 'street', label: 'Straat + huisnummer', required: true, max: 160, full: true },
      { name: 'postal_code', label: 'Postcode', required: true, max: 12 },
      { name: 'city', label: 'Woonplaats', required: true, max: 100 },
      { name: 'occupation', label: 'Beroep', required: true, max: 120 },
      { name: 'church', label: 'Kerkgenootschap', max: 120, sensitive: true, help: 'Niet verplicht. Vul je het in, geef dan hieronder ook toestemming.' },
      { name: 'consent_religion', label: 'Ik geef uitdrukkelijk toestemming om mijn kerkgenootschap vast te leggen voor deze reis. Intrekken kan altijd.', type: 'checkbox', consentFor: 'church', store: false },
      { name: 'emergency_phone', label: 'Noodnummer tijdens de reis', type: 'tel', max: 30, sensitive: true, help: 'Telefoonnummer van familielid/vriend/kennis dat we in een acuut noodgeval tijdens je reis kunnen bellen.' },
    ],
  },
  {
    title: 'Paspoort of ID-kaart',
    intro: 'Het is mogelijk om de reis te boeken en later het documentnummer en de vervaldatum van je paspoort of ID-kaart per mail na te zenden.',
    fields: [
      { name: 'nationality', label: 'Nationaliteit', required: true, max: 60, sensitive: true },
      { name: 'document_type', label: 'Paspoort of ID-kaart', type: 'radio', required: true, sensitive: true, options: [{ value: 'paspoort', label: 'Paspoort' }, { value: 'id-kaart', label: 'ID-kaart' }, { value: 'aanvragen', label: 'Moet ik nog aanvragen' }], help: 'Buiten Europa is sowieso een paspoort vereist.' },
      { name: 'document_number', label: 'Documentnummer', max: 20, sensitive: true, help: 'Het documentnummer staat rechtsboven in je paspoort. Hier dus niet je persoonsnummer of BSN invullen.' },
      { name: 'document_valid_until', label: 'Geldig tot', type: 'date', sensitive: true, help: 'Bij veel niet-westerse landen moet je paspoort minimaal geldig zijn tot 6 maanden na afloop van je reis.' },
    ],
  },
  {
    title: 'Overige zaken',
    fields: [
      { name: 'travel_with', label: 'Ik reis samen met', max: 200, full: true },
      { name: 'particulars', label: 'Bijzonderheden (die van invloed kunnen zijn op de reis)', type: 'textarea', max: 2000, sensitive: true, full: true, help: 'Denk bijvoorbeeld aan medicijngebruik, fysieke/psychische klachten e.d. Niet verplicht; vul je het in, geef dan hieronder ook toestemming.' },
      { name: 'consent_health', label: 'Ik geef uitdrukkelijk toestemming om deze bijzonderheden over mijn gezondheid vast te leggen en te delen met de reisleiding van deze reis. Intrekken kan altijd.', type: 'checkbox', consentFor: 'particulars', store: false, full: true },
      { name: 'earlier_trip', label: 'Ben eerder op reis geweest met Avanta', type: 'radio', required: true, options: YES_NO },
      { name: 'credit_card', label: 'In het bezit van creditcard (niet zijnde debetcard) op eigen naam', type: 'radio', required: true, options: YES_NO },
      { name: 'driver_interest', label: 'Heb evt. interesse om te chauffeuren tijdens de reis (en min. 1 jaar rijbewijs)', type: 'radio', required: true, options: YES_NO },
      { name: 'driver_before', label: 'Ben eerder chauffeur geweest tijdens een Avantareis', type: 'radio', required: true, options: YES_NO },
      { name: 'driver_when', label: 'Zo ja, wanneer?', max: 200 },
    ],
  },
  {
    title: 'Ouder of voogd',
    guardian: true,
    intro: 'Alleen invullen als de deelnemer op de dag van aanmelden jonger is dan 16 jaar. Dan geeft een ouder of voogd de toestemming voor deze aanmelding en voor de gegevens in dit formulier.',
    fields: [
      { name: 'guardian_name', label: 'Naam ouder of voogd', max: 160, guardian: true },
      { name: 'guardian_relation', label: 'Ouder of voogd', type: 'radio', options: [{ value: 'ouder', label: 'Ouder' }, { value: 'voogd', label: 'Voogd' }], guardian: true },
      { name: 'guardian_email', label: 'E-mailadres ouder of voogd', type: 'email', max: 200, guardian: true, help: 'Naar dit adres sturen we een bevestiging van de aanmelding en van de toestemming.' },
      { name: 'guardian_phone', label: 'Telefoonnummer ouder of voogd', type: 'tel', max: 30, guardian: true },
      { name: 'consent_guardian', label: 'Ik ben de ouder of voogd van de deelnemer. Ik geef toestemming voor deze aanmelding en voor het vastleggen van de gegevens in dit formulier, ook van de bijzondere gegevens waarvoor een toestemmingsvinkje is gezet. Intrekken kan altijd.', type: 'checkbox', guardian: true, store: false, full: true },
    ],
  },
  {
    title: 'Betaling',
    intro: 'Na je aanmelding ontvang je een bevestiging met de betaalgegevens. Je kunt de aanbetaling binnen 24 uur overmaken naar onze rekening (NL94 RABO 0385 3731 55).',
    fields: [
      { name: 'payment_choice', label: 'Kies je gewenste betaling', type: 'radio', required: true, options: [{ value: 'aanbetaling', label: 'Aanbetaling' }, { value: 'totaal', label: 'Totaalbedrag (geen boekingskosten)' }], help: 'Kies je ervoor om het totaalbedrag in één keer te voldoen, dan worden de €15,- boekingskosten niet in rekening gebracht.' },
      { name: 'consent', label: 'Ik ga akkoord met de algemene voorwaarden en met de opslag en verwerking van mijn gegevens, zoals vermeld in onze privacy- en cookieverklaring.', type: 'checkbox', required: true, store: false },
    ],
  },
];

const FIELDS = FIELD_GROUPS.flatMap((group) => group.fields);

/** Melding bij het verplichte vinkje van het aanmeldformulier. */
const CONSENT_MESSAGE = 'Ga akkoord om je aan te melden.';

/**
 * Het Zod-schema voor een deel van de velden (ook gebruikt door het CRM bij het wijzigen van een persoon): per veld de
 * regels uit de velddefinitie (`shared/form-schema.js`), en daarbovenop de regels over meer velden: een
 * toestemmingsvinkje bij een ingevuld bijzonder veld, een geboortedatum in het verleden (na 1900) en de vorm van de
 * postcode.
 * @param {ReadonlyArray<BookingField>} fields Velden uit FIELDS.
 * @param {{today: string}} context Datum van vandaag (jjjj-mm-dd).
 * @returns {import('zod').ZodType<Record<string, string>>} Schema.
 */
function bookingSchema(fields, context) {
  return schemaFromFields(fields, { consentMessage: CONSENT_MESSAGE }).superRefine((values, issues) => {
    for (const field of fields) {
      if (field.consentFor && !values[field.name] && values[field.consentFor]) {
        issues.addIssue({ code: 'custom', path: [field.name], message: 'Geef toestemming, of laat het veld hierboven leeg.' });
      }
    }
    const birthDate = values.birth_date;
    if (birthDate && isValidDate(birthDate) && (birthDate >= context.today || birthDate < '1900-01-01')) {
      issues.addIssue({ code: 'custom', path: ['birth_date'], message: 'Vul een geldige geboortedatum in.' });
    }
    if (values.postal_code && !/^[A-Za-z0-9 -]{4,10}$/.test(values.postal_code)) {
      issues.addIssue({ code: 'custom', path: ['postal_code'], message: 'Vul een geldige postcode in.' });
    }
  });
}

/**
 * Controleert en normaliseert een deel van de velden (ook gebruikt door het CRM bij het wijzigen van een persoon).
 * @param {ReadonlyArray<BookingField>} fields Velden uit FIELDS.
 * @param {Record<string, unknown>} body Ingezonden velden.
 * @param {{today: string}} context Datum van vandaag (jjjj-mm-dd).
 * @returns {{values: Record<string, string>, errors: Record<string, string>}} Opgeschoonde waarden en fouten per veld.
 */
function validateFields(fields, body, context) {
  return parseForm(bookingSchema(fields, context), fields, body);
}

/**
 * Berekent de leeftijd in hele jaren op een dag. Wie op 29 februari jarig is, wordt in een gewoon jaar op 1 maart een
 * jaar ouder (de dag na 28 februari), zoals in het Nederlandse recht.
 * @param {string} birthDate Geboortedatum (jjjj-mm-dd, gecontroleerd).
 * @param {string} onDate De dag (jjjj-mm-dd).
 * @returns {number} Leeftijd in jaren.
 */
function ageOn(birthDate, onDate) {
  const years = Number(onDate.slice(0, 4)) - Number(birthDate.slice(0, 4));
  // Tekstvergelijking van mm-dd: vóór de verjaardag in dat jaar is iemand een jaar jonger.
  return onDate.slice(5) < birthDate.slice(5) ? years - 1 : years;
}

/**
 * Of de deelnemer op de dag van aanmelden jonger is dan `GUARDIAN_AGE`, en dus een ouder of voogd moet tekenen.
 * @param {Record<string, string>} values Gecontroleerde waarden (met `birth_date`).
 * @param {{today: string}} context Datum van vandaag (jjjj-mm-dd).
 * @returns {boolean} Waar bij een geldige geboortedatum onder de grens.
 */
function needsGuardian(values, context) {
  return isValidDate(values.birth_date || '') && ageOn(values.birth_date, context.today) < GUARDIAN_AGE;
}

/**
 * Controleert de velden van de ouder of voogd. Onder de grens zijn naam, relatie, e-mailadres en het vinkje verplicht;
 * daarboven worden alle oudervelden leeggemaakt, zodat er geen gegevens van een ouder worden bewaard die niet nodig zijn.
 * @param {Record<string, string>} values Waarden (wordt aangepast).
 * @param {Record<string, string>} errors Fouten per veld (wordt aangevuld).
 * @param {{today: string}} context Datum van vandaag (jjjj-mm-dd).
 * @returns {void}
 */
function checkGuardian(values, errors, context) {
  if (errors.birth_date) return;
  if (!needsGuardian(values, context)) {
    for (const field of FIELDS.filter((item) => item.guardian)) {
      values[field.name] = '';
      delete errors[field.name];
    }
    return;
  }
  for (const name of GUARDIAN_REQUIRED) {
    if (values[name] || errors[name]) continue;
    errors[name] = name === 'consent_guardian'
      ? 'Bij een deelnemer jonger dan 16 jaar geeft een ouder of voogd toestemming.'
      : 'Verplicht bij een deelnemer jonger dan 16 jaar.';
  }
}

/**
 * Controleert en normaliseert de invoer van het hele aanmeldformulier.
 * @param {any} body Ingezonden velden.
 * @param {{today: string}} context Datum van vandaag (jjjj-mm-dd).
 * @returns {{values: Record<string, string>, errors: Record<string, string>}} Opgeschoonde waarden en fouten per veld.
 */
function validateBooking(body, context) {
  const { values, errors } = validateFields(FIELDS, body, context);
  if (!errors.email && !errors.email_confirm && values.email.toLowerCase() !== values.email_confirm.toLowerCase()) {
    errors.email_confirm = 'De e-mailadressen zijn niet gelijk.';
  }
  checkGuardian(values, errors, context);
  return { values, errors };
}

module.exports = { FIELD_GROUPS, FIELDS, validateBooking, validateFields, bookingSchema, isValidDate, ageOn, needsGuardian, GUARDIAN_AGE, CONSENT_TEXT_VERSION, SGR_CENTS, BOOKING_FEE_CENTS };
