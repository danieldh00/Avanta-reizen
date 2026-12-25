import type * as SessionModule from '@/session';
import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { ref } from 'vue';
import { ApiValidationError } from '@/api/errors';
import { expectNoAxeViolations } from '@/components/__tests__/axe';
import MyAccountView from '../MyAccountView.vue';

const api = vi.hoisted(() => ({
  updateAccountName: vi.fn(),
  changePassword: vi.fn(),
  logoutEverywhere: vi.fn(),
}));
vi.mock('@/api/account', () => api);

const push = vi.hoisted(() => vi.fn());
vi.mock('vue-router', () => ({ useRouter: () => ({ push }) }));

interface SessionState {
  user: unknown;
  clearSession: ReturnType<typeof vi.fn>;
  renameSessionUser: ReturnType<typeof vi.fn>;
}
const sessionState = vi.hoisted((): SessionState => ({
  user: null,
  clearSession: vi.fn(),
  renameSessionUser: vi.fn(),
}));
vi.mock('@/session', async (original) => ({
  ...(await original<typeof SessionModule>()),
  useSession: () => ({ user: sessionState.user }),
  clearSession: sessionState.clearSession,
  renameSessionUser: sessionState.renameSessionUser,
}));

const KIM = {
  id: '0b5e8f1c-3c3a-4f7e-9a51-2c9d6f0e4b11',
  name: 'Kim',
  email: 'kim@example.com',
  role: 'kantoor',
  role_label: 'Kantoor',
  permissions: [],
  trip_scoped: false,
  two_factor_enabled: false,
  two_factor_required: false,
};

const button = (wrapper: ReturnType<typeof mount>, text: string) => {
  const found = wrapper
    .findAll('button')
    .find((candidate) => candidate.text() === text && candidate.element.closest('dialog') === null);
  if (!found) throw new Error(`no button ${text}`);
  return found;
};

describe('MyAccountView', () => {
  beforeEach(() => {
    sessionState.user = ref(KIM);
  });
  afterEach(() => {
    vi.resetAllMocks();
    document.body.innerHTML = '';
  });

  it('shows the details and saves the name', async () => {
    api.updateAccountName.mockResolvedValueOnce('Kim de Vries');
    const wrapper = mount(MyAccountView, { attachTo: document.body });
    await expectNoAxeViolations(wrapper);
    expect(wrapper.text()).toContain('kim@example.com');
    expect(wrapper.text()).toContain('Kantoor');

    await wrapper.findAll('form')[0]?.trigger('submit');
    await flushPromises();

    expect(api.updateAccountName).toHaveBeenCalledWith('Kim');
    expect(sessionState.renameSessionUser).toHaveBeenCalledWith('Kim de Vries');
  });

  it('shows "Geen rol" and a name error', async () => {
    sessionState.user = ref({ ...KIM, role: null, role_label: null });
    api.updateAccountName.mockRejectedValueOnce(new ApiValidationError('Ongeldig.', { name: ['Naam is verplicht.'] }));
    const wrapper = mount(MyAccountView);
    expect(wrapper.text()).toContain('Geen rol');

    await wrapper.findAll('form')[0]?.trigger('submit');
    await flushPromises();
    expect(wrapper.text()).toContain('Naam is verplicht.');
  });

  it('changes the password and clears the fields, also after an error', async () => {
    api.changePassword
      .mockResolvedValueOnce('Je wachtwoord is gewijzigd.')
      .mockRejectedValueOnce(
        new ApiValidationError('Fout.', { current_password: ['Het huidige wachtwoord klopt niet.'] }),
      )
      .mockRejectedValueOnce(new Error('offline'));
    const wrapper = mount(MyAccountView);
    const fields = wrapper.findAll('input[type="password"]');
    await fields[0]?.setValue('oud');
    await fields[1]?.setValue('nieuw');
    await fields[2]?.setValue('nieuw');

    await wrapper.findAll('form')[1]?.trigger('submit');
    await flushPromises();
    expect(api.changePassword).toHaveBeenCalledWith({ current: 'oud', password: 'nieuw', confirmation: 'nieuw' });
    expect((fields[0]?.element as HTMLInputElement).value).toBe('');

    await wrapper.findAll('form')[1]?.trigger('submit');
    await flushPromises();
    expect(wrapper.text()).toContain('Het huidige wachtwoord klopt niet.');

    await wrapper.findAll('form')[1]?.trigger('submit');
    await flushPromises();
    expect(wrapper.text()).toContain('Er ging iets mis');
  });

  it('logs out everywhere after confirming and goes to the login screen', async () => {
    api.logoutEverywhere.mockResolvedValueOnce(undefined);
    const wrapper = mount(MyAccountView, { attachTo: document.body });

    await button(wrapper, 'Overal uitloggen').trigger('click');
    const confirm = wrapper
      .findAll('button')
      .find((candidate) => candidate.text() === 'Overal uitloggen' && candidate.element.closest('dialog') !== null);
    await confirm?.trigger('click');
    await flushPromises();

    expect(api.logoutEverywhere).toHaveBeenCalled();
    expect(sessionState.clearSession).toHaveBeenCalled();
    expect(push).toHaveBeenCalledWith({ name: 'login' });
  });

  it('closes the question and shows the error when logging out everywhere fails', async () => {
    api.logoutEverywhere.mockRejectedValueOnce(new Error('offline'));
    const wrapper = mount(MyAccountView, { attachTo: document.body });
    await button(wrapper, 'Overal uitloggen').trigger('click');
    await flushPromises();
    await wrapper
      .findAll('button')
      .find((candidate) => candidate.text() === 'Overal uitloggen' && candidate.element.closest('dialog') !== null)
      ?.trigger('click');
    await flushPromises();
    expect(wrapper.findAll('dialog[open]')).toHaveLength(0);
    expect(wrapper.text()).toContain('Er ging iets mis');
  });

  it('cancels logging out everywhere', async () => {
    const wrapper = mount(MyAccountView, { attachTo: document.body });
    await button(wrapper, 'Overal uitloggen').trigger('click');
    const cancel = wrapper
      .findAll('button')
      .find((candidate) => candidate.text() === 'Annuleren' && candidate.element.closest('dialog') !== null);
    await cancel?.trigger('click');
    expect(api.logoutEverywhere).not.toHaveBeenCalled();
  });
});
