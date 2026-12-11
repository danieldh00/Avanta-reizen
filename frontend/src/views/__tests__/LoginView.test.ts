import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter, type Router } from 'vue-router';
import { ApiError, ApiValidationError } from '@/api/errors';
import LoginView from '../LoginView.vue';

const login = vi.hoisted(() => vi.fn());
const ensureSession = vi.hoisted(() => vi.fn());
const clearSession = vi.hoisted(() => vi.fn());
vi.mock('@/api/auth', () => ({ login }));
vi.mock('@/session', () => ({ ensureSession, clearSession }));

async function mountAt(path: string): Promise<{ wrapper: ReturnType<typeof mount>; router: Router }> {
  const empty = { template: '<div />' };
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', component: empty },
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

  it('never follows a return path to another site', async () => {
    login.mockResolvedValueOnce(undefined);
    const { wrapper, router } = await mountAt('/inloggen?terug=//evil.example/x');

    await fillAndSubmit(wrapper);

    expect(router.currentRoute.value.fullPath).toBe('/');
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
});
