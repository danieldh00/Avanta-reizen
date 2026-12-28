import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter, type Router } from 'vue-router';
import { ApiError, ApiValidationError } from '@/api/errors';
import LoginView from '../LoginView.vue';

const login = vi.hoisted(() => vi.fn());
const ensureSession = vi.hoisted(() => vi.fn());
const clearSession = vi.hoisted(() => vi.fn());
const completeLogin = vi.hoisted(() => vi.fn());
const logout = vi.hoisted(() => vi.fn());
vi.mock('@/api/auth', () => ({ login, logout }));
vi.mock('@/api/two-factor', () => ({ completeLogin }));
const readSession = vi.hoisted(() => vi.fn());
vi.mock('@/session', () => ({ ensureSession, clearSession, readSession }));

async function mountAt(path: string): Promise<{ wrapper: ReturnType<typeof mount>; router: Router }> {
  const empty = { template: '<div />' };
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', component: empty },
      { path: '/app', component: empty },
      { path: '/inloggen', component: LoginView },
      { path: '/reizen', component: empty },
    ],
  });
  await router.push(path);
  await router.isReady();
  const wrapper = mount(LoginView, { global: { plugins: [router] }, attachTo: document.body });
  return { wrapper, router };
}

async function fillAndSubmit(wrapper: ReturnType<typeof mount>, remember = false): Promise<void> {
  await wrapper.find('input[type="email"]').setValue('kantoor@example.com');
  await wrapper.find('input[type="password"]').setValue('geheim-wachtwoord');
  if (remember) await wrapper.find('input[type="checkbox"]').setValue(true);
  await wrapper.find('form').trigger('submit');
  await flushPromises();
}

describe('LoginView', () => {
  afterEach(() => {
    vi.resetAllMocks();
    document.body.innerHTML = '';
  });

  it('logs in, reloads the session and goes back to the requested page', async () => {
    login.mockResolvedValueOnce(undefined);
    ensureSession.mockResolvedValueOnce({ id: 'x', name: 'Kantoor', email: 'kantoor@example.com' });
    const { wrapper, router } = await mountAt('/inloggen?terug=/reizen');

    await fillAndSubmit(wrapper, true);

    expect(login).toHaveBeenCalledWith({ email: 'kantoor@example.com', password: '', remember: true });
    expect(clearSession).toHaveBeenCalled();
    expect(ensureSession).toHaveBeenCalled();
    expect(router.currentRoute.value.fullPath).toBe('/reizen');
  });

  it('goes on when the same user is logged in already in another tab', async () => {
    login.mockRejectedValueOnce(new ApiError(409, 'Je bent al ingelogd.'));
    readSession.mockResolvedValue({ id: 'x', name: 'Kantoor', email: 'kantoor@example.com' });
    const { wrapper, router } = await mountAt('/inloggen?terug=/reizen');
    await fillAndSubmit(wrapper);
    expect(router.currentRoute.value.fullPath).toBe('/reizen');
  });

  it('asks to log out first when someone else is logged in', async () => {
    login.mockRejectedValueOnce(new ApiError(409, 'Je bent al ingelogd.'));
    readSession.mockResolvedValue({ id: 'y', name: 'Anna Beheer', email: 'anna@example.com' });
    const { wrapper, router } = await mountAt('/inloggen');
    await fillAndSubmit(wrapper);
    expect(router.currentRoute.value.fullPath).toBe('/inloggen');
    expect(wrapper.text()).toContain('al ingelogd als Anna Beheer');

    await wrapper
      .findAll('button')
      .find((candidate) => candidate.text() === 'Uitloggen')
      ?.trigger('click');
    await flushPromises();
    expect(logout).toHaveBeenCalled();
    expect(wrapper.text()).not.toContain('Anna Beheer');
  });

  it('never follows a return path to another site', async () => {
    login.mockResolvedValueOnce(undefined);
    const { wrapper, router } = await mountAt('/inloggen?terug=//evil.example/x');

    await fillAndSubmit(wrapper);

    expect(router.currentRoute.value.fullPath).toBe('/app');
  });

  it('goes to the CRM overview without a return path', async () => {
    login.mockResolvedValueOnce(undefined);
    const { wrapper, router } = await mountAt('/inloggen');

    await fillAndSubmit(wrapper);

    expect(router.currentRoute.value.fullPath).toBe('/app');
  });

  it('shows wrong credentials under the e-mail field and clears the password', async () => {
    login.mockRejectedValueOnce(
      new ApiValidationError('Het e-mailadres of het wachtwoord klopt niet.', {
        email: ['Het e-mailadres of het wachtwoord klopt niet.'],
      }),
    );
    const { wrapper, router } = await mountAt('/inloggen');

    await fillAndSubmit(wrapper);

    const email = wrapper.find('input[type="email"]');
    expect(email.attributes('aria-invalid')).toBe('true');
    expect(wrapper.text()).toContain('Het e-mailadres of het wachtwoord klopt niet.');
    expect(wrapper.find('[role="alert"]').exists()).toBe(false);
    expect((wrapper.find('input[type="password"]').element as HTMLInputElement).value).toBe('');
    expect(router.currentRoute.value.fullPath).toBe('/inloggen');
  });

  it('shows other errors, such as too many attempts, above the form', async () => {
    login.mockRejectedValueOnce(new ApiError(429, 'Te veel pogingen. Wacht een minuut en probeer het opnieuw.'));
    const { wrapper } = await mountAt('/inloggen');

    await fillAndSubmit(wrapper);

    expect(wrapper.find('[role="alert"]').text()).toContain('Te veel pogingen');
  });

  it('asks the code from the app after the password when 2FA is on', async () => {
    login.mockResolvedValueOnce(true);
    completeLogin
      .mockRejectedValueOnce(new ApiValidationError('De code klopt niet.', { code: ['De code klopt niet.'] }))
      .mockResolvedValueOnce(undefined);
    ensureSession.mockResolvedValueOnce({ id: 'x' });
    const { wrapper, router } = await mountAt('/inloggen?terug=/reizen');

    await fillAndSubmit(wrapper);
    expect(ensureSession).not.toHaveBeenCalled();
    expect(wrapper.find('h1').text()).toBe('Tweestapsverificatie');

    await wrapper.find('input').setValue('123 456');
    await wrapper.find('form').trigger('submit');
    await flushPromises();
    expect(completeLogin).toHaveBeenLastCalledWith({ code: '123 456' });
    expect(wrapper.text()).toContain('De code klopt niet.');

    await wrapper.find('input').setValue('654321');
    await wrapper.find('form').trigger('submit');
    await flushPromises();
    expect(router.currentRoute.value.fullPath).toBe('/reizen');
  });

  it('accepts a recovery code instead', async () => {
    login.mockResolvedValueOnce(true);
    completeLogin.mockResolvedValueOnce(undefined);
    ensureSession.mockResolvedValueOnce({ id: 'x' });
    const { wrapper } = await mountAt('/inloggen');

    await fillAndSubmit(wrapper);
    await wrapper
      .findAll('button')
      .find((button) => button.text() === 'Herstelcode gebruiken')
      ?.trigger('click');
    expect(wrapper.text()).toContain('Vul een van je herstelcodes in.');
    await wrapper.find('input').setValue('abcde-fghij');
    await wrapper.find('form').trigger('submit');
    await flushPromises();

    expect(completeLogin).toHaveBeenCalledWith({ recoveryCode: 'abcde-fghij' });
    await wrapper
      .findAll('button')
      .find((button) => button.text() === 'Code uit de app gebruiken')
      ?.trigger('click');
    expect(wrapper.text()).toContain('Vul de code van zes cijfers');
  });
});
