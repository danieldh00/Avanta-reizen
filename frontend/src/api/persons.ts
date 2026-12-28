import { z } from 'zod/mini';
import { api } from './http';

/**
 * Participants (/api/deelnemers, right `deelnemers` for all persons). The list and the detail never contain special
 * data; a sealed block is only opened with revealBlock, which the server logs in the audit log. Every right (per
 * block too) is checked by the server; the SPA only hides what the user may not do.
 */

export const PERSONS_PAGE_SIZE = 50;

export const personSummarySchema = z.object({
  id: z.uuid(),
  name: z.string(),
  first_names: z.string(),
  last_name: z.string(),
  email: z.string(),
  mobile: z.string(),
  city: z.string(),
  duplicate_of: z.nullable(z.uuid()),
  anonymized: z.boolean(),
  last_activity_at: z.string(),
});

export type PersonSummary = z.infer<typeof personSummarySchema>;

const pageSchema = z.object({
  items: z.array(personSummarySchema),
  page: z.int(),
  pages: z.int(),
  total: z.int(),
  duplicates: z.int(),
});

export type PersonPage = z.infer<typeof pageSchema>;

export const blockSlugs = ['identiteit', 'religie', 'gezondheid', 'noodnummer', 'ouder'] as const;
export type BlockSlug = (typeof blockSlugs)[number];

const blockStateSchema = z.object({
  slug: z.enum(blockSlugs),
  label: z.string(),
  filled: z.boolean(),
  can_view: z.boolean(),
  can_edit: z.boolean(),
  needs_consent: z.boolean(),
  consent_active: z.boolean(),
});

export type BlockState = z.infer<typeof blockStateSchema>;

const consentSchema = z.object({
  id: z.uuid(),
  kind: z.string(),
  label: z.string(),
  given_by: z.string(),
  given_via: z.string(),
  text_version: z.string(),
  given_at: z.string(),
  withdrawn_at: z.nullable(z.string()),
  withdrawable: z.boolean(),
});

export type Consent = z.infer<typeof consentSchema>;

/** Name, address and contact: the readable fields of a person. */
export const plainFieldsSchema = z.object({
  gender: z.string(),
  first_names: z.string(),
  call_name: z.string(),
  last_name: z.string(),
  email: z.string(),
  mobile: z.string(),
  phone: z.string(),
  street: z.string(),
  postal_code: z.string(),
  city: z.string(),
  occupation: z.string(),
});

export type PlainFields = z.infer<typeof plainFieldsSchema>;

export const personSchema = z.extend(plainFieldsSchema, {
  id: z.uuid(),
  name: z.string(),
  duplicate_of: z.nullable(z.uuid()),
  anonymized_at: z.nullable(z.string()),
  last_activity_at: z.string(),
  created_at: z.string(),
  can_edit: z.boolean(),
  can_privacy: z.boolean(),
  blocks: z.array(blockStateSchema),
  consents: z.array(consentSchema),
});

export type Person = z.infer<typeof personSchema>;

const oneSchema = z.object({ data: personSchema });
const revealSchema = z.object({
  data: z.object({ slug: z.enum(blockSlugs), fields: z.record(z.string(), z.string()) }),
});

export async function listPersons(filter: { search: string; duplicates: boolean; page: number }): Promise<PersonPage> {
  const query = new URLSearchParams({ pagina: String(filter.page) });
  if (filter.search !== '') query.set('zoek', filter.search);
  if (filter.duplicates) query.set('dubbel', '1');
  return api.request(`/api/deelnemers?${query.toString()}`, { schema: pageSchema });
}

export async function getPerson(id: string): Promise<Person> {
  return (await api.request(`/api/deelnemers/${id}`, { schema: oneSchema })).data;
}

export async function updatePerson(id: string, fields: PlainFields): Promise<Person> {
  return (await api.request(`/api/deelnemers/${id}`, { method: 'PATCH', body: fields, schema: oneSchema })).data;
}

/** Opens one sealed block; the server records this in the audit log. */
export async function revealBlock(id: string, block: BlockSlug): Promise<Record<string, string>> {
  const path = `/api/deelnemers/${id}/blokken/${block}/inzien`;
  return (await api.request(path, { method: 'POST', schema: revealSchema })).data.fields;
}

export async function updateBlock(id: string, block: BlockSlug, fields: Record<string, string>): Promise<Person> {
  const path = `/api/deelnemers/${id}/blokken/${block}`;
  return (await api.request(path, { method: 'PUT', body: { fields }, schema: oneSchema })).data;
}

/** How a consent reached office when it did not come with the booking form. */
export const CONSENT_VIA = [
  { value: 'telefoon', label: 'Telefonisch' },
  { value: 'e-mail', label: 'Per e-mail' },
  { value: 'schriftelijk', label: 'Schriftelijk' },
  { value: 'gesprek', label: 'In een gesprek' },
] as const;

/** Records an art. 9 consent given after the booking; after that its block can be filled. */
export async function recordConsent(
  id: string,
  body: { kind: string; given_by: string; given_via: string; given_on: string },
): Promise<Person> {
  return (await api.request(`/api/deelnemers/${id}/toestemmingen`, { method: 'POST', body, schema: oneSchema })).data;
}

/** Withdraws an art. 9 consent; the server wipes the block it covers. */
export async function withdrawConsent(id: string, consentId: string): Promise<Person> {
  const path = `/api/deelnemers/${id}/toestemmingen/${consentId}/intrekken`;
  return (await api.request(path, { method: 'POST', schema: oneSchema })).data;
}

const mergeSideSchema = z.object({
  id: z.uuid(),
  name: z.string(),
  created_at: z.string(),
  consents: z.int(),
});

const mergePreviewSchema = z.object({
  data: z.object({
    original: mergeSideSchema,
    duplicate: mergeSideSchema,
    fields: z.array(z.object({ name: z.string(), original: z.string(), duplicate: z.string() })),
    blocks: z.array(
      z.object({
        slug: z.enum(blockSlugs),
        label: z.string(),
        original_filled: z.boolean(),
        duplicate_filled: z.boolean(),
        differs: z.boolean(),
        consent_ended: z.boolean(),
        can_choose: z.boolean(),
      }),
    ),
    // A block of either side cannot be opened: no merge, only "not a duplicate".
    unreadable: z.boolean(),
    same_trips: z.array(
      z.object({
        title: z.string(),
        departure_date: z.string(),
        bookings: z.array(z.object({ id: z.uuid(), reference: z.string() })),
      }),
    ),
  }),
});

export type MergePreview = z.infer<typeof mergePreviewSchema>['data'];

/** What merging this possible duplicate would do: both sides, the trips both are booked on, and per block only its state. */
export async function getMergePreview(id: string): Promise<MergePreview> {
  return (await api.request(`/api/deelnemers/${id}/samenvoegen`, { schema: mergePreviewSchema })).data;
}

/**
 * Merges the duplicate into the person shown as `with` and returns the person that stays. Choices per field keep or
 * remove, per block fill, keep or remove (required when a block differs); the server answers 409 when the marking changed meanwhile.
 */
export async function mergePersons(
  id: string,
  body: { with: string; fields: Record<string, string>; blocks: Record<string, string> },
): Promise<Person> {
  return (await api.request(`/api/deelnemers/${id}/samenvoegen`, { method: 'POST', body, schema: oneSchema })).data;
}

export async function markNotDuplicate(id: string): Promise<Person> {
  return (await api.request(`/api/deelnemers/${id}/niet-dubbel`, { method: 'POST', schema: oneSchema })).data;
}

/** Address of the inspection export (.xlsx); the browser downloads it with the session cookie. */
export function inspectionUrl(id: string): string {
  return `/api/deelnemers/${id}/inzage.xlsx`;
}

/** Anonymises the person; cannot be undone. `ongoing` confirms erasing despite a booking that has not ended. */
export async function erasePerson(id: string, body: { confirmation: string; ongoing: boolean }): Promise<Person> {
  return (await api.request(`/api/deelnemers/${id}/wissen`, { method: 'POST', body, schema: oneSchema })).data;
}

/** The labels of the readable fields, the same as on the booking form. */
export const PLAIN_LABELS: Record<string, string> = {
  gender: 'Geslacht',
  first_names: 'Voornamen (volgens paspoort)',
  call_name: 'Roepnaam',
  last_name: 'Achternaam',
  email: 'E-mailadres',
  mobile: 'Mobiel',
  phone: 'Telefoon',
  street: 'Straat en huisnummer',
  postal_code: 'Postcode',
  city: 'Woonplaats',
  occupation: 'Beroep',
};

/** The fields of each block in form order, with label and kind of input (the same as the booking form). */
export interface BlockField {
  name: string;
  label: string;
  kind: 'text' | 'date' | 'textarea' | 'choice' | 'email';
  max?: number;
  options?: readonly { value: string; label: string }[];
}

export const BLOCK_FIELDS: Record<BlockSlug, readonly BlockField[]> = {
  identiteit: [
    { name: 'birth_date', label: 'Geboortedatum', kind: 'date' },
    { name: 'nationality', label: 'Nationaliteit', kind: 'text', max: 60 },
    {
      name: 'document_type',
      label: 'Paspoort of ID-kaart',
      kind: 'choice',
      options: [
        { value: 'paspoort', label: 'Paspoort' },
        { value: 'id-kaart', label: 'ID-kaart' },
        { value: 'aanvragen', label: 'Moet nog aanvragen' },
      ],
    },
    { name: 'document_number', label: 'Documentnummer', kind: 'text', max: 20 },
    { name: 'document_valid_until', label: 'Geldig tot', kind: 'date' },
  ],
  religie: [{ name: 'church', label: 'Kerkgenootschap', kind: 'text', max: 120 }],
  gezondheid: [{ name: 'particulars', label: 'Bijzonderheden', kind: 'textarea', max: 2000 }],
  noodnummer: [{ name: 'emergency_phone', label: 'Noodnummer tijdens de reis', kind: 'text', max: 30 }],
  ouder: [
    { name: 'guardian_name', label: 'Naam ouder of voogd', kind: 'text', max: 160 },
    {
      name: 'guardian_relation',
      label: 'Ouder of voogd',
      kind: 'choice',
      options: [
        { value: 'ouder', label: 'Ouder' },
        { value: 'voogd', label: 'Voogd' },
      ],
    },
    { name: 'guardian_email', label: 'E-mailadres ouder of voogd', kind: 'email', max: 200 },
    { name: 'guardian_phone', label: 'Telefoonnummer ouder of voogd', kind: 'text', max: 30 },
  ],
};
