import type * as UsersApi from '@/api/users';
import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { ApiError, ApiValidationError } from '@/api/errors';
import { expectNoAxeViolations } from '@/components/__tests__/axe';
import { activeToasts } from '@/components/toast';
import UserPanel from '../UserPanel.vue';

const api = vi.hoisted(() => ({
  inviteUser: vi.fn(),
  updateUser: vi.fn(),
  setBlocked: vi.fn(),
  resendInvite: vi.fn(),
  resetTwoFactor: vi.fn(),
  changeUserEmail: vi.fn(),
}));
vi.mock('@/api/users', async (original) => ({ ...(await original<typeof UsersApi>()), ...api }));
const guidesApi = vi.hoisted(() => ({ listGuides: vi.fn() }));
vi.mock('@/api/guides', () => guidesApi);

const KIM = {
  id: '0b5e8f1c-3c3a-4f7e-9a51-2c9d6f0e4b11',
  name: 'Kim Kantoor',
  email: 'kim@example.com',
  role: 'kantoor',
  role_label: 'Kantoor',
  guide_id: null,
  blocked: false,
  invite_pending: true,
  two_factor_enabled: false,
  last_login_at: null,
  created_at: '2026-12-01T09:00:00+01:00',
};

const button = (wrapper: ReturnType<typeof mount>, text: string) => {
  // Buttons of the panel itself, not those of the confirmation dialog.
  const found = wrapper
    .findAll('button')
    .find((candidate) => candidate.text() === text && candidate.element.closest('dialog') === null);
  if (!found) throw new Error(`no button ${text}`);
  return found;
};

describe('UserPanel', () => {
  afterEach(() => {
    vi.resetAllMocks();
    document.body.innerHTML = '';
  });

  it('shows the invite form without block actions and passes axe', async () => {
    const wrapper = mount(UserPanel, { props: { user: null }, attachTo: document.body });
    expect(wrapper.text()).toContain('Gebruiker uitnodigen');
    expect(wrapper.find('input[type="email"]').exists()).toBe(true);
    expect(wrapper.text()).not.toContain('Blokkeren');
    await expectNoAxeViolations(wrapper);
  });

  it('changes the login address in its own section', async () => {
    api.changeUserEmail
      .mockRejectedValueOnce(new ApiValidationError('Fout', { email: ['Dit adres is al in gebruik.'] }))
      .mockResolvedValueOnce({ email: 'nieuw@example.com', invite_pending: false });
    const wrapper = mount(UserPanel, { props: { user: { ...KIM, invite_pending: false } }, attachTo: document.body });
    await button(wrapper, 'E-mailadres wijzigen').trigger('click');
    await expectNoAxeViolations(wrapper);
    await wrapper.get('input[type="email"]').setValue('nieuw@example.com');
    await button(wrapper, 'E-mailadres opslaan').trigger('click');
    await flushPromises();
    expect(wrapper.text()).toContain('Dit adres is al in gebruik.');
    await button(wrapper, 'E-mailadres opslaan').trigger('click');
    await flushPromises();
    expect(api.changeUserEmail).toHaveBeenLastCalledWith(KIM.id, 'nieuw@example.com');
    expect(wrapper.emitted('saved')?.[0]).toEqual([{ ...KIM, email: 'nieuw@example.com', invite_pending: false }]);
  });

  it('does not promise an invitation for a blocked user', async () => {
    api.changeUserEmail.mockResolvedValueOnce({ email: 'nieuw@example.com', invite_pending: true });
    const user = { ...KIM, invite_pending: true, blocked: true };
    const wrapper = mount(UserPanel, { props: { user }, attachTo: document.body });

    await button(wrapper, 'E-mailadres wijzigen').trigger('click');
    expect(wrapper.text()).toContain('gaat er geen nieuwe weg');
    await wrapper.get('input[type="email"]').setValue('nieuw@example.com');
    await button(wrapper, 'E-mailadres opslaan').trigger('click');
    await flushPromises();

    expect(activeToasts.value.map((toast) => toast.message)).not.toContain(
      'Uitnodiging verstuurd naar nieuw@example.com',
    );
  });

  it('saves name and role of an existing user', async () => {
    api.updateUser.mockResolvedValueOnce({ ...KIM, role: 'redacteur' });
    const wrapper = mount(UserPanel, { props: { user: KIM }, attachTo: document.body });

    await wrapper.get('select').setValue('redacteur');
    await button(wrapper, 'Opslaan').trigger('click');
    await flushPromises();

    expect(api.updateUser).toHaveBeenCalledWith(KIM.id, {
      name: 'Kim Kantoor',
      email: 'kim@example.com',
      role: 'redacteur',
      guide: '',
    });
    expect(wrapper.emitted('saved')?.[0]).toEqual([{ ...KIM, role: 'redacteur' }]);
  });

  it('shows the refusal of the server under the role field', async () => {
    api.updateUser.mockRejectedValueOnce(
      new ApiValidationError('Je kunt je eigen rol niet wijzigen.', { role: ['Je kunt je eigen rol niet wijzigen.'] }),
    );
    const wrapper = mount(UserPanel, { props: { user: KIM }, attachTo: document.body });

    await button(wrapper, 'Opslaan').trigger('click');
    await flushPromises();

    expect(wrapper.text()).toContain('Je kunt je eigen rol niet wijzigen.');
    expect(wrapper.emitted('saved')).toBeUndefined();
  });

  it('asks before blocking and then blocks', async () => {
    api.setBlocked.mockResolvedValueOnce({ ...KIM, blocked: true });
    const wrapper = mount(UserPanel, { props: { user: KIM }, attachTo: document.body });

    await button(wrapper, 'Blokkeren').trigger('click');
    expect(api.setBlocked).not.toHaveBeenCalled();
    expect(wrapper.text()).toContain('wordt direct uitgelogd');
    await wrapper
      .findAll('dialog button')
      .find((candidate) => candidate.text() === 'Blokkeren')
      ?.trigger('click');
    await flushPromises();

    expect(api.setBlocked).toHaveBeenCalledWith(KIM.id, true);
    expect(wrapper.emitted('saved')?.[0]).toEqual([{ ...KIM, blocked: true }]);
  });

  it('unblocks without asking and shows a refusal', async () => {
    api.setBlocked.mockRejectedValueOnce(
      new ApiValidationError('Er moet minstens één actieve beheerder blijven.', {
        user: ['Er moet minstens één actieve beheerder blijven.'],
      }),
    );
    const wrapper = mount(UserPanel, { props: { user: { ...KIM, blocked: true } }, attachTo: document.body });

    await button(wrapper, 'Deblokkeren').trigger('click');
    await flushPromises();

    expect(api.setBlocked).toHaveBeenCalledWith(KIM.id, false);
    expect(wrapper.text()).toContain('Er moet minstens één actieve beheerder blijven.');
  });

  it('sends a new invitation and shows a general error', async () => {
    api.resendInvite.mockResolvedValueOnce(KIM).mockRejectedValueOnce(new Error('offline'));
    const wrapper = mount(UserPanel, { props: { user: KIM }, attachTo: document.body });

    await button(wrapper, 'Nieuwe uitnodiging').trigger('click');
    await flushPromises();
    expect(api.resendInvite).toHaveBeenCalledWith(KIM.id);

    await button(wrapper, 'Nieuwe uitnodiging').trigger('click');
    await flushPromises();
    expect(wrapper.text()).toContain('Er ging iets mis');
  });

  it('says that no invitation goes out without a mail server', async () => {
    api.resendInvite.mockResolvedValueOnce({ ...KIM, mail_sent: false });
    const wrapper = mount(UserPanel, { props: { user: KIM }, attachTo: document.body });
    await button(wrapper, 'Nieuwe uitnodiging').trigger('click');
    await flushPromises();
    expect(activeToasts.value.at(-1)).toMatchObject({
      tone: 'error',
      message: expect.stringContaining('geen uitnodiging verstuurd') as string,
    });
  });

  it('offers a new invitation only for an account that is not in use and not blocked', () => {
    const inUse = mount(UserPanel, { props: { user: { ...KIM, invite_pending: false } } });
    const blocked = mount(UserPanel, { props: { user: { ...KIM, blocked: true } } });

    expect(inUse.text()).not.toContain('Nieuwe uitnodiging');
    expect(blocked.text()).not.toContain('Nieuwe uitnodiging');
  });

  it('closes on Annuleren', async () => {
    const wrapper = mount(UserPanel, { props: { user: KIM }, attachTo: document.body });
    await button(wrapper, 'Annuleren').trigger('click');
    expect(wrapper.emitted('close')).toHaveLength(1);
  });

  it('switches off 2FA of a user after confirming', async () => {
    const withTwoFactor = { ...KIM, invite_pending: false, two_factor_enabled: true };
    api.resetTwoFactor.mockResolvedValueOnce({ ...withTwoFactor, two_factor_enabled: false });
    const wrapper = mount(UserPanel, { props: { user: withTwoFactor }, attachTo: document.body });

    await button(wrapper, 'Tweestapsverificatie uitzetten').trigger('click');
    expect(api.resetTwoFactor).not.toHaveBeenCalled();
    await wrapper
      .findAll('dialog button')
      .find((candidate) => candidate.text() === 'Uitzetten')
      ?.trigger('click');
    await flushPromises();

    expect(api.resetTwoFactor).toHaveBeenCalledWith(KIM.id);
    expect(wrapper.emitted('saved')?.[0]).toEqual([{ ...withTwoFactor, two_factor_enabled: false }]);
  });

  it('hides the 2FA reset when it is off', () => {
    const wrapper = mount(UserPanel, { props: { user: KIM }, attachTo: document.body });
    expect(wrapper.text()).not.toContain('Tweestapsverificatie staat aan');
  });

  it('links a trip leader to a guide profile', async () => {
    const guideId = '6f1d2c3b-4a5e-4f60-8a7b-9c0d1e2f3a4b';
    guidesApi.listGuides.mockResolvedValueOnce([{ id: guideId, name: 'Jan', surname: 'Voorbeeld' }]);
    api.updateUser.mockResolvedValueOnce({ ...KIM, role: 'reisleider', guide_id: guideId });
    const wrapper = mount(UserPanel, { props: { user: KIM }, attachTo: document.body });

    expect(wrapper.text()).not.toContain('Reisleidersprofiel');
    await wrapper.findAll('select')[0]?.setValue('reisleider');
    await flushPromises();
    expect(wrapper.text()).toContain('Reisleidersprofiel');
    await wrapper.findAll('select')[1]?.setValue(guideId);
    await button(wrapper, 'Opslaan').trigger('click');
    await flushPromises();

    expect(api.updateUser).toHaveBeenCalledWith(
      KIM.id,
      expect.objectContaining({ role: 'reisleider', guide: guideId }),
    );
    await expectNoAxeViolations(wrapper);
  });

  it('says so when the guides cannot be loaded', async () => {
    guidesApi.listGuides.mockRejectedValueOnce(new ApiError(403, 'Geen toegang'));
    const wrapper = mount(UserPanel, { props: { user: { ...KIM, role: 'reisleider' } }, attachTo: document.body });
    await flushPromises();
    expect(wrapper.text()).toContain('De reisleiders konden niet worden geladen');
  });
});
