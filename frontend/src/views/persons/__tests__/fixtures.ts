import type { BlockState, Person, PersonSummary } from '@/api/persons';

/** Test data for the participant screens (never real people). */
export const ANNE_ID = '0b5e8f1c-3c3a-4f7e-9a51-2c9d6f0e4b11';

export const ANNE_SUMMARY: PersonSummary = {
  id: ANNE_ID,
  name: 'Anne de Vries',
  first_names: 'Johanna',
  last_name: 'de Vries',
  email: 'anne@example.com',
  mobile: '0612345678',
  city: 'Zwolle',
  duplicate_of: null,
  anonymized: false,
  last_activity_at: '2026-12-01T09:00:00+01:00',
};

export function blockState(slug: BlockState['slug'], label: string, overrides: Partial<BlockState> = {}): BlockState {
  return {
    slug,
    label,
    filled: false,
    can_view: true,
    can_edit: true,
    needs_consent: false,
    consent_active: true,
    ...overrides,
  };
}

export function anne(overrides: Partial<Person> = {}): Person {
  return {
    id: ANNE_ID,
    name: 'Anne de Vries',
    gender: 'vrouw',
    first_names: 'Johanna',
    call_name: 'Anne',
    last_name: 'de Vries',
    email: 'anne@example.com',
    mobile: '0612345678',
    phone: '',
    street: 'Kerkstraat 1',
    postal_code: '8011 AB',
    city: 'Zwolle',
    occupation: 'Verpleegkundige',
    duplicate_of: null,
    anonymized_at: null,
    last_activity_at: '2026-12-01T09:00:00+01:00',
    created_at: '2026-11-01T09:00:00+01:00',
    can_edit: true,
    can_privacy: true,
    blocks: [
      blockState('identiteit', 'Identiteit en paspoort', { filled: true }),
      blockState('religie', 'Kerkgenootschap', {
        needs_consent: true,
        consent_active: false,
        can_view: false,
        can_edit: false,
      }),
      blockState('gezondheid', 'Bijzonderheden (gezondheid)', { needs_consent: true, filled: true }),
      blockState('noodnummer', 'Noodnummer'),
      blockState('ouder', 'Ouder of voogd (deelnemer onder 16)'),
    ],
    consents: [
      {
        id: '5d6e7f80-1a2b-4c3d-8e9f-0a1b2c3d4e5f',
        kind: 'art9_gezondheid',
        label: 'Gezondheid vastleggen en delen met de reisleiding (art. 9)',
        given_by: 'deelnemer',
        given_via: '',
        text_version: '2026-12',
        given_at: '2026-11-01T09:00:00+01:00',
        withdrawn_at: null,
        withdrawable: true,
      },
      {
        id: '6e7f8091-2b3c-4d4e-9f0a-1b2c3d4e5f60',
        kind: 'voorwaarden',
        label: 'Algemene voorwaarden en privacyverklaring',
        given_by: 'ouder_voogd',
        given_via: '',
        text_version: '2026-12',
        given_at: '2026-11-01T09:00:00+01:00',
        withdrawn_at: null,
        withdrawable: false,
      },
    ],
    ...overrides,
  };
}
