import { enableAutoUnmount, mount } from '@vue/test-utils';
import { afterEach, describe, expect, it } from 'vitest';
import type { SettingField } from '@/api/settings';
import { hasUnsaved } from '@/composables/useUnsavedChanges';
import SettingsForm from '../SettingsForm.vue';
import SubNav from '../SubNav.vue';
import { expectNoAxeViolations } from './axe';
import { testRouter } from './router';

function field(overrides: Partial<SettingField> & Pick<SettingField, 'key' | 'type'>): SettingField {
  return {
    label: overrides.key,
    help: '',
    required: false,
    min: null,
    max: null,
    choices: [],
    value: '',
    is_set: null,
    ...overrides,
  };
}

const FIELDS: SettingField[] = [
  field({ key: 'org_city', type: 'text', label: 'Plaats', value: 'Goes', max: 60 }),
  field({ key: 'contact_email', type: 'email', label: 'E-mailadres', value: 'info@example.com', required: true }),
  field({ key: 'note', type: 'textarea', label: 'Notitie', value: 'Regel' }),
  field({ key: 'banner', type: 'bool', label: 'Balk tonen', value: true }),
  field({ key: 'capacity', type: 'int', label: 'Plaatsen', value: 15, min: 1, max: 50 }),
  field({
    key: 'mode',
    type: 'enum',
    label: 'Stand',
    value: 'uit',
    choices: [
      { value: 'uit', label: 'Uit' },
      { value: 'aan', label: 'Aan' },
    ],
  }),
  field({ key: 'api_key', type: 'secret', label: 'Sleutel', value: null, is_set: true }),
];

enableAutoUnmount(afterEach);

describe('SettingsForm', () => {
  it('shows every type with its value and an empty secret, and is accessible', async () => {
    const wrapper = mount(SettingsForm, { props: { fields: FIELDS, errors: { 'values.org_city': ['Te lang'] } } });

    expect(wrapper.find<HTMLInputElement>('input[type="text"]').element.value).toBe('Goes');
    expect(wrapper.find<HTMLInputElement>('input[type="email"]').element.value).toBe('info@example.com');
    expect(wrapper.find<HTMLInputElement>('input[type="password"]').element.value).toBe('');
    expect(wrapper.text()).toContain('Te lang');
    expect(wrapper.text()).toContain('Er is een waarde opgeslagen');
    expect(wrapper.text()).toContain('Van 1 tot 50.');
    expect(wrapper.text()).toContain('Sleutel wissen');
    await expectNoAxeViolations(wrapper);
  });

  it('emits only changed fields, typed, and lists secrets to clear', async () => {
    const wrapper = mount(SettingsForm, { props: { fields: FIELDS } });
    await wrapper.find('form').trigger('submit');
    expect(wrapper.emitted('save')?.[0]).toEqual([{}, []]);

    const checkboxes = wrapper.findAll('input[type="checkbox"]');
    await checkboxes[0]?.setValue(false);
    await checkboxes[1]?.setValue(true);
    await wrapper.find('input[type="text"]').setValue('Middelburg');
    await wrapper.find('textarea').setValue('Andere regel');
    await wrapper.find('select').setValue('aan');
    await wrapper.findAll('input[type="text"]')[1]?.setValue('20');
    await wrapper.find('form').trigger('submit');

    expect(wrapper.emitted('save')?.[1]).toEqual([
      { org_city: 'Middelburg', note: 'Andere regel', banner: false, capacity: 20, mode: 'aan' },
      ['api_key'],
    ]);
  });

  it('lets a new value for a secret win from removing it', async () => {
    const wrapper = mount(SettingsForm, { props: { fields: FIELDS } });
    await wrapper.findAll('input[type="checkbox"]')[1]?.setValue(true);
    await wrapper.find('input[type="password"]').setValue('nieuwe-sleutel');
    expect(wrapper.text()).not.toContain('wissen');
    await wrapper.find('form').trigger('submit');
    expect(wrapper.emitted('save')?.[0]).toEqual([{ api_key: 'nieuwe-sleutel' }, []]);
  });

  it('reports typed values as unsaved work until they are stored', async () => {
    const wrapper = mount(SettingsForm, { props: { fields: FIELDS } });
    expect(hasUnsaved()).toBe(false);
    await wrapper.find('input[type="text"]').setValue('Middelburg');
    expect(hasUnsaved()).toBe(true);
    await wrapper.setProps({ fields: [...FIELDS] });
    expect(hasUnsaved()).toBe(false);
  });

  it('sends an empty or invalid number as typed so the server can refuse it', async () => {
    const number = field({ key: 'capacity', type: 'int', label: 'Plaatsen', value: 15, min: 1, max: 50 });
    const wrapper = mount(SettingsForm, { props: { fields: [number] } });
    const input = wrapper.find('input');

    for (const typed of ['', 'abc', '1,5', '1e3']) {
      await input.setValue(typed);
      await wrapper.find('form').trigger('submit');
    }
    await input.setValue(' 15 ');
    await wrapper.find('form').trigger('submit');

    expect(wrapper.emitted('save')?.map(([values]) => values)).toEqual([
      { capacity: '' },
      { capacity: 'abc' },
      { capacity: '1,5' },
      { capacity: '1e3' },
      {},
    ]);
  });

  it('sends a new secret and resets the form when new fields arrive', async () => {
    const wrapper = mount(SettingsForm, {
      props: { fields: [field({ key: 'api_key', type: 'secret', label: 'Sleutel', value: null, is_set: false })] },
    });
    expect(wrapper.text()).toContain('Nog niet ingesteld.');
    expect(wrapper.findAll('input[type="checkbox"]')).toHaveLength(0);

    await wrapper.find('input[type="password"]').setValue('nieuw-geheim');
    await wrapper.find('form').trigger('submit');
    expect(wrapper.emitted('save')?.[0]).toEqual([{ api_key: 'nieuw-geheim' }, []]);

    await wrapper.setProps({
      fields: [field({ key: 'api_key', type: 'secret', label: 'Sleutel', value: null, is_set: true })],
    });
    expect(wrapper.find<HTMLInputElement>('input[type="password"]').element.value).toBe('');
  });
});

describe('SubNav', () => {
  it('renders titled groups of links and marks the current one', async () => {
    const router = await testRouter('/beheer');
    const wrapper = mount(SubNav, {
      props: {
        label: 'Groepen',
        groups: [
          {
            title: 'Organisatie',
            items: [
              { label: 'Contact', to: '/beheer' },
              { label: 'Weblog', to: '/reizen' },
            ],
          },
        ],
      },
      global: { plugins: [router] },
    });

    expect(wrapper.find('nav').attributes('aria-label')).toBe('Groepen');
    expect(wrapper.text()).toContain('Organisatie');
    expect(wrapper.findAll('a')[0]?.attributes('aria-current')).toBe('page');
    expect(wrapper.findAll('a')[1]?.attributes('aria-current')).toBeUndefined();
    await expectNoAxeViolations(wrapper);
  });
});
