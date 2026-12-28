import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter, type Router } from 'vue-router';
import { ApiError, ApiValidationError } from '@/api/errors';
import type { SettingSection } from '@/api/settings';
import SettingsView from '../settings/SettingsView.vue';

const getSettingGroups = vi.hoisted(() => vi.fn());
const getSettingSection = vi.hoisted(() => vi.fn());
const saveSettingSection = vi.hoisted(() => vi.fn());
const showToast = vi.hoisted(() => vi.fn());
const getCaptchaStatus = vi.hoisted(() => vi.fn());
vi.mock('@/api/settings', () => ({ getSettingGroups, getSettingSection, saveSettingSection }));
vi.mock('@/api/captcha', () => ({ getCaptchaStatus, checkCaptchaSecret: vi.fn() }));
vi.mock('@/components/toast', async (original) => ({ ...(await original<object>()), showToast }));

const GROUPS = [
  {
    id: 'organisatie',
    title: 'Organisatie',
    sections: [
      { id: 'contact', label: 'Contact en organisatie' },
      { id: 'weblog', label: 'Weblog' },
    ],
  },
];

function section(id: string, city = 'Goes'): SettingSection {
  return {
    group: { id: 'organisatie', title: 'Organisatie' },
    section: { id, label: id === 'contact' ? 'Contact en organisatie' : 'Weblog', intro: 'Uitleg van de sectie.' },
    fields: [
      {
        key: 'org_city',
        type: 'text',
        label: 'Plaats',
        help: '',
        required: false,
        min: null,
        max: 60,
        choices: [],
        value: city,
        is_set: null,
      },
    ],
  };
}

/** Vindbaarheid > Zoekmachines with the switch for search engines, which asks for the password when turned on. */
function indexingSection(on = false): SettingSection {
  return {
    group: { id: 'vindbaarheid', title: 'Vindbaarheid' },
    section: { id: 'zoekmachines', label: 'Zoekmachines', intro: '' },
    fields: [
      {
        key: 'seo_indexing',
        type: 'bool',
        label: 'Zoekmachines mogen de site opnemen (indexeren)',
        help: '',
        required: false,
        min: null,
        max: null,
        choices: [],
        value: on,
        is_set: null,
        confirm_on: true,
      },
    ],
  };
}

async function mountAt(path: string): Promise<{ wrapper: ReturnType<typeof mount>; router: Router }> {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/app/beheer/instellingen/:group?/:section?', name: 'settings', component: SettingsView }],
  });
  await router.push(path);
  await router.isReady();
  const wrapper = mount(SettingsView, { global: { plugins: [router] }, attachTo: document.body });
  await flushPromises();
  return { wrapper, router };
}

describe('SettingsView', () => {
  afterEach(() => {
    vi.resetAllMocks();
    document.body.innerHTML = '';
  });

  it('opens the first section when none is in the URL', async () => {
    getSettingGroups.mockResolvedValueOnce(GROUPS);
    getSettingSection.mockResolvedValue(section('contact'));

    const { wrapper, router } = await mountAt('/app/beheer/instellingen');
    await flushPromises();

    expect(router.currentRoute.value.fullPath).toBe('/app/beheer/instellingen/organisatie/contact');
    expect(getSettingSection).toHaveBeenCalledWith('organisatie', 'contact');
    expect(wrapper.text()).toContain('Organisatie: Contact en organisatie');
    expect(wrapper.text()).toContain('Uitleg van de sectie.');
    expect(wrapper.findAll('nav a')).toHaveLength(2);
  });

  it('loads another section when the URL changes', async () => {
    getSettingGroups.mockResolvedValueOnce(GROUPS);
    getSettingSection.mockResolvedValueOnce(section('contact')).mockResolvedValueOnce(section('weblog'));
    const { wrapper, router } = await mountAt('/app/beheer/instellingen/organisatie/contact');

    await router.push('/app/beheer/instellingen/organisatie/weblog');
    await flushPromises();

    expect(getSettingGroups).toHaveBeenCalledTimes(1);
    expect(wrapper.text()).toContain('Organisatie: Weblog');
  });

  it('ignores the answer of a section the user already left', async () => {
    getSettingGroups.mockResolvedValueOnce(GROUPS);
    let answerContact: (value: SettingSection) => void = () => undefined;
    getSettingSection
      .mockReturnValueOnce(new Promise<SettingSection>((resolve) => (answerContact = resolve)))
      .mockResolvedValueOnce(section('weblog'));
    const { wrapper, router } = await mountAt('/app/beheer/instellingen/organisatie/contact');

    await router.push('/app/beheer/instellingen/organisatie/weblog');
    await flushPromises();
    answerContact(section('contact'));
    await flushPromises();

    expect(wrapper.text()).toContain('Organisatie: Weblog');
  });

  it('keeps the new section when a save of the old one finishes later', async () => {
    getSettingGroups.mockResolvedValueOnce(GROUPS);
    getSettingSection.mockResolvedValueOnce(section('contact')).mockResolvedValueOnce(section('weblog'));
    let answerSave: (value: SettingSection) => void = () => undefined;
    let failSave: (reason: unknown) => void = () => undefined;
    saveSettingSection
      .mockReturnValueOnce(new Promise<SettingSection>((resolve) => (answerSave = resolve)))
      .mockReturnValueOnce(new Promise<SettingSection>((_resolve, reject) => (failSave = reject)));
    const { wrapper, router } = await mountAt('/app/beheer/instellingen/organisatie/contact');

    await wrapper.find('input').setValue('Middelburg');
    await wrapper.find('form').trigger('submit');
    await router.push('/app/beheer/instellingen/organisatie/weblog');
    await flushPromises();
    answerSave(section('contact', 'Middelburg'));
    await flushPromises();

    expect(showToast).toHaveBeenCalledWith('Instellingen opgeslagen.');
    expect(wrapper.text()).toContain('Organisatie: Weblog');

    getSettingSection.mockResolvedValueOnce(section('contact'));
    await router.push('/app/beheer/instellingen/organisatie/contact');
    await flushPromises();
    await wrapper.find('input').setValue('Vlissingen');
    await wrapper.find('form').trigger('submit');
    getSettingSection.mockResolvedValueOnce(section('weblog'));
    await router.push('/app/beheer/instellingen/organisatie/weblog');
    await flushPromises();
    failSave(new ApiValidationError('Controleer de velden.', { 'values.org_city': ['Fout.'] }));
    await flushPromises();

    expect(showToast).toHaveBeenCalledWith('Opslaan is niet gelukt.', 'error');
    expect(wrapper.text()).not.toContain('Controleer de gemarkeerde velden.');
  });

  it('saves the section and shows the stored values', async () => {
    getSettingGroups.mockResolvedValueOnce(GROUPS);
    getSettingSection.mockResolvedValueOnce(section('contact'));
    saveSettingSection.mockResolvedValueOnce(section('contact', 'Middelburg'));
    const { wrapper } = await mountAt('/app/beheer/instellingen/organisatie/contact');

    await wrapper.find('input').setValue('Middelburg');
    await wrapper.find('form').trigger('submit');
    await flushPromises();

    expect(saveSettingSection).toHaveBeenCalledWith(
      'organisatie',
      'contact',
      { org_city: 'Middelburg' },
      [],
      undefined,
    );
    expect(showToast).toHaveBeenCalledWith('Instellingen opgeslagen.');
    expect(wrapper.find<HTMLInputElement>('input').element.value).toBe('Middelburg');
  });

  it('shows field errors and the general message when saving fails', async () => {
    getSettingGroups.mockResolvedValueOnce(GROUPS);
    getSettingSection.mockResolvedValueOnce(section('contact'));
    saveSettingSection.mockRejectedValueOnce(
      new ApiValidationError('Controleer de velden.', { 'values.org_city': ['Plaats is te lang.'] }),
    );
    const { wrapper } = await mountAt('/app/beheer/instellingen/organisatie/contact');

    await wrapper.find('input').setValue('Heel lange plaats');
    await wrapper.find('form').trigger('submit');
    await flushPromises();

    expect(wrapper.text()).toContain('Controleer de gemarkeerde velden.');
    expect(wrapper.text()).toContain('Plaats is te lang.');
    expect(showToast).not.toHaveBeenCalled();
  });

  it('shows the message of another failure when saving', async () => {
    getSettingGroups.mockResolvedValueOnce(GROUPS);
    getSettingSection.mockResolvedValueOnce(section('contact'));
    saveSettingSection.mockRejectedValueOnce(new ApiError(429, 'Te veel verzoeken.'));
    const { wrapper } = await mountAt('/app/beheer/instellingen/organisatie/contact');

    await wrapper.find('form').trigger('submit');
    await flushPromises();

    expect(wrapper.text()).toContain('Te veel verzoeken.');
  });

  it('shows the error of a section that does not exist and can retry', async () => {
    getSettingGroups.mockResolvedValueOnce(GROUPS);
    getSettingSection
      .mockRejectedValueOnce(new ApiError(404, 'Niet gevonden.'))
      .mockResolvedValueOnce(section('contact'));
    const { wrapper } = await mountAt('/app/beheer/instellingen/organisatie/onbekend');

    expect(wrapper.text()).toContain('Niet gevonden.');
    await wrapper.find('button').trigger('click');
    await flushPromises();
    expect(wrapper.text()).toContain('Organisatie: Contact en organisatie');
  });

  it('shows an error when the groups cannot be loaded', async () => {
    getSettingGroups.mockRejectedValueOnce(new ApiError(403, 'Geen toegang.'));
    const { wrapper } = await mountAt('/app/beheer/instellingen');

    expect(wrapper.text()).toContain('Geen toegang.');
    expect(getSettingSection).not.toHaveBeenCalled();
  });

  it('asks for the password before letting search engines in, and again after a wrong one', async () => {
    getSettingGroups.mockResolvedValueOnce(GROUPS);
    getSettingSection.mockResolvedValueOnce(indexingSection());
    saveSettingSection
      .mockRejectedValueOnce(new ApiValidationError('Fout.', { password: ['Het huidige wachtwoord klopt niet.'] }))
      .mockResolvedValueOnce(indexingSection(true));
    const { wrapper } = await mountAt('/app/beheer/instellingen/vindbaarheid/zoekmachines');

    await wrapper.find('input[type="checkbox"]').setValue(true);
    await wrapper.find('form').trigger('submit');
    await flushPromises();
    expect(saveSettingSection).not.toHaveBeenCalled();
    const dialog = wrapper.find('dialog');
    expect(dialog.attributes('open')).toBeDefined();

    // Without a password the dialog stays open.
    await dialog.findAll('button')[1]?.trigger('click');
    expect(dialog.text()).toContain('Vul je wachtwoord in.');

    await dialog.find('input[type="password"]').setValue('fout');
    await dialog.findAll('button')[1]?.trigger('click');
    await flushPromises();
    expect(saveSettingSection).toHaveBeenLastCalledWith(
      'vindbaarheid',
      'zoekmachines',
      { seo_indexing: true },
      [],
      'fout',
    );
    expect(dialog.attributes('open')).toBeDefined();
    expect(dialog.text()).toContain('Het huidige wachtwoord klopt niet.');

    await dialog.find('input[type="password"]').setValue('goed');
    await dialog.findAll('button')[1]?.trigger('click');
    await flushPromises();
    expect(saveSettingSection).toHaveBeenLastCalledWith(
      'vindbaarheid',
      'zoekmachines',
      { seo_indexing: true },
      [],
      'goed',
    );
    expect(showToast).toHaveBeenCalledWith('Instellingen opgeslagen.');
    expect(dialog.attributes('open')).toBeUndefined();
  });

  it('can cancel the password question', async () => {
    getSettingGroups.mockResolvedValueOnce(GROUPS);
    getSettingSection.mockResolvedValueOnce(indexingSection());
    const { wrapper } = await mountAt('/app/beheer/instellingen/vindbaarheid/zoekmachines');

    await wrapper.find('input[type="checkbox"]').setValue(true);
    await wrapper.find('form').trigger('submit');
    await flushPromises();
    await wrapper.find('dialog').findAll('button')[0]?.trigger('click');
    await flushPromises();

    expect(wrapper.find('dialog').attributes('open')).toBeUndefined();
    expect(saveSettingSection).not.toHaveBeenCalled();
  });

  it('shows the captcha status below the captcha section', async () => {
    getSettingGroups.mockResolvedValueOnce([
      {
        id: 'toegang',
        title: 'Toegang en beveiliging',
        sections: [{ id: 'captcha', label: 'Captcha op formulieren' }],
      },
    ]);
    getSettingSection.mockResolvedValueOnce({
      ...section('captcha'),
      group: { id: 'toegang', title: 'Toegang en beveiliging' },
      section: { id: 'captcha', label: 'Captcha op formulieren', intro: '' },
    });
    getCaptchaStatus.mockResolvedValueOnce({ active: false, recent: [] });
    const { wrapper } = await mountAt('/app/beheer/instellingen/toegang/captcha');
    await flushPromises();

    expect(wrapper.text()).toContain('De captcha is niet actief');

    // Saved: the status under the form is loaded again.
    saveSettingSection.mockResolvedValueOnce({
      ...section('captcha', 'Zwolle'),
      group: { id: 'toegang', title: 'Toegang en beveiliging' },
      section: { id: 'captcha', label: 'Captcha op formulieren', intro: '' },
    });
    getCaptchaStatus.mockResolvedValueOnce({ active: true, recent: [] });
    await wrapper.find('.settings-form').trigger('submit');
    await flushPromises();
    expect(wrapper.text()).not.toContain('De captcha is niet actief');
  });
});
