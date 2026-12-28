import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import { ApiValidationError } from '@/api/errors';
import { expectNoAxeViolations } from '@/components/__tests__/axe';
import SetPasswordView from '../SetPasswordView.vue';

const acceptInvite = vi.hoisted(() => vi.fn());
const resetPassword = vi.hoisted(() => vi.fn());
const ensureSession = vi.hoisted(() => vi.fn());
const logout = vi.hoisted(() => vi.fn());
vi.mock('@/session', () => ({ ensureSession, clearSession: vi.fn() }));
vi.mock('@/api/auth', () => ({ logout }));
vi.mock('@/api/account', () => ({ resetPassword }));
// A made-up passphrase, no real secret.
const phrase = 'zomer-tent-kompas-42';
vi.mock('@/api/users', () => ({ acceptInvite }));

async function mountAt(path: string): Promise<ReturnType<typeof mount>> {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/wachtwoord-instellen', component: SetPasswordView },
      { path: '/wachtwoord-herstellen', component: SetPasswordView, props: { purpose: 'reset' } },
      { path: '/wachtwoord-vergeten', name: 'forgot-password', component: { template: '<p />' } },
      { path: '/inloggen', name: 'login', component: { template: '<p />' } },
    ],
  });
  await router.push(path);
  await router.isReady();
  return mount({ template: '<RouterView />' }, { global: { plugins: [router] }, attachTo: document.body });
}

const LINK = '/wachtwoord-instellen#token=abc&email=kim%40example.com';

describe('SetPasswordView', () => {
  beforeEach(() => {
    ensureSession.mockResolvedValue(null);
  });
  afterEach(() => {
    vi.resetAllMocks();
    document.body.innerHTML = '';
  });

  it('says so when the link is incomplete', async () => {
    const wrapper = await mountAt('/wachtwoord-instellen#token=abc');
    expect(wrapper.text()).toContain('Deze link is onvolledig');
    expect(wrapper.find('form').exists()).toBe(false);
  });

  it('takes the token out of the address bar', async () => {
    window.history.replaceState({ current: LINK, position: 1 }, '', LINK);
    await mountAt(LINK);
    expect(window.location.hash).toBe('');
    expect(window.location.pathname).toBe('/wachtwoord-instellen');
    expect(window.history.state).toEqual({ current: '/wachtwoord-instellen', position: 1 });
  });

  it('offers to log out when someone else is logged in in this browser', async () => {
    acceptInvite.mockResolvedValueOnce('Je wachtwoord is ingesteld.');
    ensureSession.mockResolvedValue({ name: 'Anna Beheer' });
    const wrapper = await mountAt(LINK);
    await wrapper.get('form').trigger('submit');
    await flushPromises();
    expect(wrapper.text()).toContain('Anna Beheer nog ingelogd');
    await wrapper.get('button').trigger('click');
    await flushPromises();
    expect(logout).toHaveBeenCalled();
    expect(wrapper.text()).not.toContain('Anna Beheer');
  });

  it('sets the password and links to the login screen', async () => {
    acceptInvite.mockResolvedValueOnce('Je wachtwoord is ingesteld. Je kunt nu inloggen.');
    const wrapper = await mountAt(LINK);
    await expectNoAxeViolations(wrapper);

    const [password, confirmation] = wrapper.findAll('input[type="password"]');
    await password?.setValue(phrase);
    await confirmation?.setValue(phrase);
    await wrapper.get('form').trigger('submit');
    await flushPromises();

    expect(acceptInvite).toHaveBeenCalledWith({
      email: 'kim@example.com',
      token: 'abc',
      password: phrase,
      confirmation: phrase,
    });
    expect(wrapper.text()).toContain('Je wachtwoord is ingesteld.');
    expect(wrapper.get('a').attributes('href')).toBe('/inloggen');
  });

  it('shows an expired link and password errors, and clears the fields', async () => {
    const wrapper = await mountAt(LINK);
    acceptInvite.mockRejectedValueOnce(
      new ApiValidationError('Deze link is ongeldig of verlopen.', { email: ['Deze link is ongeldig of verlopen.'] }),
    );
    await wrapper.findAll('input[type="password"]')[0]?.setValue('iets');
    await wrapper.get('form').trigger('submit');
    await flushPromises();
    expect(wrapper.text()).toContain('Deze link is ongeldig of verlopen.');
    expect((wrapper.findAll('input[type="password"]')[0]?.element as HTMLInputElement).value).toBe('');

    acceptInvite.mockRejectedValueOnce(
      new ApiValidationError('Te kort.', { password: ['Het wachtwoord moet minimaal 12 tekens zijn.'] }),
    );
    await wrapper.get('form').trigger('submit');
    await flushPromises();
    expect(wrapper.text()).toContain('minimaal 12 tekens');
  });

  it('shows a general error', async () => {
    const wrapper = await mountAt(LINK);
    acceptInvite.mockRejectedValueOnce(new Error('offline'));
    await wrapper.get('form').trigger('submit');
    await flushPromises();
    expect(wrapper.text()).toContain('Er ging iets mis');
  });

  it('sets a new password after a forgotten one, and links to a new link when it expired', async () => {
    resetPassword
      .mockResolvedValueOnce('Je nieuwe wachtwoord is ingesteld. Je kunt nu inloggen.')
      .mockRejectedValueOnce(new ApiValidationError('Verlopen.', { email: ['Deze link is ongeldig of verlopen.'] }));
    const wrapper = await mountAt('/wachtwoord-herstellen#token=abc&email=kim%40example.com');
    expect(wrapper.get('h1').text()).toBe('Nieuw wachtwoord kiezen');

    await wrapper.get('form').trigger('submit');
    await flushPromises();
    expect(resetPassword).toHaveBeenCalledWith({
      email: 'kim@example.com',
      token: 'abc',
      password: '',
      confirmation: '',
    });
    expect(acceptInvite).not.toHaveBeenCalled();
    expect(wrapper.text()).toContain('Je nieuwe wachtwoord is ingesteld.');

    // A mail from before the token moved behind the #.
    const expired = await mountAt('/wachtwoord-herstellen?token=oud&email=kim%40example.com');
    await expired.get('form').trigger('submit');
    await flushPromises();
    expect(expired.text()).toContain('Deze link is ongeldig of verlopen.');
    expect(expired.find('a[href="/wachtwoord-vergeten"]').exists()).toBe(true);
  });

  it('says so when a reset link is incomplete', async () => {
    const wrapper = await mountAt('/wachtwoord-herstellen#email=kim%40example.com');
    expect(wrapper.text()).toContain('vraag een nieuwe link aan');
  });
});
