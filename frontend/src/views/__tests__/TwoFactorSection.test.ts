import type * as TwoFactorApi from '@/api/two-factor';
import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { ref } from 'vue';
import { ApiError, ApiValidationError } from '@/api/errors';
import TwoFactorSection from '../TwoFactorSection.vue';

const api = vi.hoisted(() => ({
  passwordRecentlyConfirmed: vi.fn(),
  confirmPassword: vi.fn(),
  startTwoFactor: vi.fn(),
  twoFactorSetup: vi.fn(),
  confirmTwoFactor: vi.fn(),
  recoveryCodes: vi.fn(),
  regenerateRecoveryCodes: vi.fn(),
  disableTwoFactor: vi.fn(),
}));
vi.mock('@/api/two-factor', async (original) => ({ ...(await original<typeof TwoFactorApi>()), ...api }));

const session = vi.hoisted((): { user: unknown; setSessionTwoFactor: ReturnType<typeof vi.fn> } => ({
  user: null,
  setSessionTwoFactor: vi.fn(),
}));
vi.mock('@/session', () => ({
  useSession: () => ({ user: session.user }),
  setSessionTwoFactor: session.setSessionTwoFactor,
}));

function mountWith(state: { enabled: boolean; required?: boolean }): ReturnType<typeof mount> {
  const user = ref({ two_factor_enabled: state.enabled, two_factor_required: state.required ?? false });
  session.user = user;
  session.setSessionTwoFactor.mockImplementation((enabled: boolean) => {
    user.value = { ...user.value, two_factor_enabled: enabled };
  });
  return mount(TwoFactorSection, { attachTo: document.body });
}

const button = (wrapper: ReturnType<typeof mount>, text: string) =>
  wrapper.findAll('button').find((candidate) => candidate.text() === text);

describe('TwoFactorSection', () => {
  afterEach(() => {
    vi.resetAllMocks();
    document.body.innerHTML = '';
  });

  it('asks the password again when it expired during the setup and keeps the QR code', async () => {
    api.passwordRecentlyConfirmed.mockResolvedValueOnce(true);
    api.twoFactorSetup.mockResolvedValueOnce({ svg: '<svg/>', secret: 'GEHEIM' });
    api.confirmTwoFactor.mockRejectedValueOnce(new ApiError(423, 'Bevestig je wachtwoord.'));
    api.confirmPassword.mockResolvedValueOnce(undefined);
    const wrapper = mountWith({ enabled: false });
    await button(wrapper, 'Tweestapsverificatie aanzetten')?.trigger('click');
    await flushPromises();
    await wrapper.get('form').trigger('submit');
    await flushPromises();
    await wrapper.get('input[type="password"]').setValue('goed');
    await wrapper.get('form').trigger('submit');
    await flushPromises();
    expect(wrapper.text()).toContain('GEHEIM');
    expect(api.startTwoFactor).toHaveBeenCalledTimes(1);
  });

  it('shows an error of the first code that belongs to no field', async () => {
    api.passwordRecentlyConfirmed.mockResolvedValueOnce(true);
    api.twoFactorSetup.mockResolvedValueOnce({ svg: '<svg/>', secret: 'GEHEIM' });
    api.confirmTwoFactor.mockRejectedValueOnce(new ApiError(503, 'Geen verbinding.'));
    const wrapper = mountWith({ enabled: false });
    await button(wrapper, 'Tweestapsverificatie aanzetten')?.trigger('click');
    await flushPromises();
    await wrapper.get('form').trigger('submit');
    await flushPromises();
    expect(wrapper.text()).toContain('Geen verbinding.');
  });

  it('switches on after the password, the QR code and a first code, then shows the recovery codes', async () => {
    api.passwordRecentlyConfirmed.mockResolvedValueOnce(false);
    api.confirmPassword
      .mockRejectedValueOnce(new ApiValidationError('Fout', { password: ['Het wachtwoord klopt niet.'] }))
      .mockResolvedValueOnce(undefined);
    api.twoFactorSetup.mockResolvedValueOnce({ svg: '<svg/>', secret: 'GEHEIM' });
    api.confirmTwoFactor.mockResolvedValueOnce(undefined);
    api.recoveryCodes.mockResolvedValueOnce(['code-een', 'code-twee']);
    const wrapper = mountWith({ enabled: false, required: true });
    expect(wrapper.text()).toContain('Tweestapsverificatie is verplicht');

    await button(wrapper, 'Tweestapsverificatie aanzetten')?.trigger('click');
    await flushPromises();
    await wrapper.find('input[type="password"]').setValue('fout');
    await wrapper.find('form').trigger('submit');
    await flushPromises();
    expect(wrapper.text()).toContain('Het wachtwoord klopt niet.');
    await wrapper.find('input[type="password"]').setValue('goed');
    await wrapper.find('form').trigger('submit');
    await flushPromises();

    expect(api.startTwoFactor).toHaveBeenCalled();
    expect(wrapper.find('img').attributes('src')).toMatch(/^data:image\/svg\+xml;base64,/);
    expect(wrapper.text()).toContain('GEHEIM');
    await wrapper.find('input').setValue('123456');
    await wrapper.find('form').trigger('submit');
    await flushPromises();

    expect(session.setSessionTwoFactor).toHaveBeenCalledWith(true);
    expect(wrapper.text()).toContain('code-een');
    await button(wrapper, 'Ik heb ze bewaard')?.trigger('click');
    expect(wrapper.text()).toContain('Tweestapsverificatie staat aan.');
    expect(wrapper.find('.two-factor__buttons--start').text()).not.toContain('Uitzetten');
  });

  it('cancels the setup', async () => {
    api.passwordRecentlyConfirmed.mockResolvedValueOnce(true);
    api.twoFactorSetup.mockResolvedValueOnce({ svg: '<svg/>', secret: 'GEHEIM' });
    const wrapper = mountWith({ enabled: false });

    await button(wrapper, 'Tweestapsverificatie aanzetten')?.trigger('click');
    await flushPromises();
    await button(wrapper, 'Annuleren')?.trigger('click');

    expect(wrapper.find('img').exists()).toBe(false);
    expect(button(wrapper, 'Tweestapsverificatie aanzetten')).toBeDefined();
  });

  it('shows and renews the recovery codes when the password is still fresh', async () => {
    api.passwordRecentlyConfirmed.mockResolvedValue(true);
    api.recoveryCodes.mockResolvedValueOnce(['oud']);
    api.regenerateRecoveryCodes.mockResolvedValueOnce(['nieuw']);
    const wrapper = mountWith({ enabled: true });

    await button(wrapper, 'Herstelcodes tonen')?.trigger('click');
    await flushPromises();
    expect(wrapper.text()).toContain('oud');
    await button(wrapper, 'Ik heb ze bewaard')?.trigger('click');
    await button(wrapper, 'Nieuwe herstelcodes')?.trigger('click');
    await flushPromises();
    expect(wrapper.text()).toContain('nieuw');
  });

  it('switches off after confirming', async () => {
    api.passwordRecentlyConfirmed.mockResolvedValueOnce(true);
    api.disableTwoFactor.mockResolvedValueOnce(undefined);
    const wrapper = mountWith({ enabled: true });

    await button(wrapper, 'Uitzetten')?.trigger('click');
    const confirm = [...document.querySelectorAll('button')].find(
      (candidate) => candidate.textContent.trim() === 'Uitzetten' && candidate.closest('dialog') !== null,
    );
    confirm?.click();
    await flushPromises();

    expect(api.disableTwoFactor).toHaveBeenCalled();
    expect(session.setSessionTwoFactor).toHaveBeenCalledWith(false);
    expect(button(wrapper, 'Tweestapsverificatie aanzetten')).toBeDefined();
  });
});
