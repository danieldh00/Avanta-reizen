import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter, type Router } from 'vue-router';
import { ref } from 'vue';
import StartView from '../StartView.vue';

const getStatus = vi.hoisted(() => vi.fn());
const logout = vi.hoisted(() => vi.fn());
const session = vi.hoisted(() => {
  const user: { value: unknown } = { value: null };
  return { ensureSession: vi.fn(), clearSession: vi.fn(), user };
});
vi.mock('@/api/system', () => ({ getStatus }));
vi.mock('@/api/auth', () => ({ logout }));
vi.mock('@/session', () => ({
  ensureSession: session.ensureSession,
  clearSession: session.clearSession,
  useSession: () => ({ user: session.user }),
}));

async function mountStart(): Promise<{ wrapper: ReturnType<typeof mount>; router: Router }> {
  const empty = { template: '<div />' };
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', component: empty },
      { path: '/inloggen', name: 'login', component: empty },
    ],
  });
  await router.push('/');
  await router.isReady();
  const wrapper = mount(StartView, { global: { plugins: [router] } });
  await flushPromises();
  return { wrapper, router };
}

describe('StartView', () => {
  afterEach(() => {
    vi.resetAllMocks();
    session.user = ref(null);
  });

  it('shows the API version and a login link without a session', async () => {
    session.user = ref(null);
    getStatus.mockResolvedValueOnce({ name: 'Avanta Reizen', version: '1.2.3' });
    const { wrapper } = await mountStart();
    expect(wrapper.text()).toContain('Versie API: 1.2.3');
    expect(wrapper.find('a[href="/inloggen"]').exists()).toBe(true);
  });

  it('says the API is unreachable when the call fails', async () => {
    getStatus.mockRejectedValueOnce(new Error('offline'));
    const { wrapper } = await mountStart();
    expect(wrapper.text()).toContain('niet bereikbaar');
  });

  it('keeps the API version when loading the session fails', async () => {
    getStatus.mockResolvedValueOnce({ name: 'Avanta Reizen', version: '1.2.3' });
    session.ensureSession.mockRejectedValueOnce(new Error('500'));
    const { wrapper } = await mountStart();
    expect(wrapper.text()).toContain('Versie API: 1.2.3');
    expect(wrapper.text()).not.toContain('niet bereikbaar');
  });

  it('shows an error when logging out fails', async () => {
    session.user = ref({ id: 'x', name: 'Kantoor', email: 'kantoor@example.com' });
    getStatus.mockResolvedValueOnce({ name: 'Avanta Reizen', version: '1.2.3' });
    logout.mockRejectedValueOnce(new Error('offline'));
    const { wrapper, router } = await mountStart();

    await wrapper.find('button').trigger('click');
    await flushPromises();

    expect(wrapper.find('[role="alert"]').text()).toContain('Er ging iets mis');
    expect(router.currentRoute.value.path).toBe('/');
  });

  it('logs out and goes to the login screen', async () => {
    session.user = ref({ id: 'x', name: 'Kantoor', email: 'kantoor@example.com' });
    getStatus.mockResolvedValueOnce({ name: 'Avanta Reizen', version: '1.2.3' });
    logout.mockResolvedValueOnce(undefined);
    const { wrapper, router } = await mountStart();
    expect(wrapper.text()).toContain('Ingelogd als Kantoor.');

    await wrapper.find('button').trigger('click');
    await flushPromises();

    expect(logout).toHaveBeenCalled();
    expect(session.clearSession).toHaveBeenCalled();
    expect(router.currentRoute.value.name).toBe('login');
  });
});
