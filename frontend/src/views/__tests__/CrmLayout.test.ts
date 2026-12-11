import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { ref } from 'vue';
import { createMemoryHistory, createRouter, type Router } from 'vue-router';
import type { DomainNav } from '@/permissions';
import CrmLayout from '../CrmLayout.vue';

const logout = vi.hoisted(() => vi.fn());
const session = vi.hoisted((): { clearSession: ReturnType<typeof vi.fn>; user: unknown } => ({
  clearSession: vi.fn(),
  user: null,
}));
vi.mock('@/api/auth', () => ({ logout }));
vi.mock('@/session', () => ({ clearSession: session.clearSession, useSession: () => ({ user: session.user }) }));

const OFFICE = {
  id: 'x',
  name: 'Kim Kantoor',
  email: 'kim@example.com',
  role: 'kantoor',
  role_label: 'Kantoor',
  permissions: ['reizen'],
  trip_scoped: false,
  two_factor_enabled: false,
  two_factor_required: false,
};

const NAV: DomainNav[] = [
  {
    group: 'Reisaanbod',
    order: 10,
    items: [{ label: 'Reizen', to: '/app/reizen', icon: 'location', permission: 'reizen' }],
  },
  {
    group: 'Beheer',
    order: 90,
    items: [{ label: 'Instellingen', to: '/app/beheer', icon: 'settings', permission: 'systeem' }],
  },
];

async function mountLayout(path: string): Promise<{ wrapper: ReturnType<typeof mount>; router: Router }> {
  const screen = { template: '<p class="screen">Scherm</p>' };
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/inloggen', name: 'login', component: screen },
      {
        path: '/app',
        component: CrmLayout,
        props: { navParts: NAV },
        children: [
          { path: '', component: screen },
          { path: 'reizen', component: screen, meta: { title: 'Reizen' } },
          {
            path: 'reisleiders',
            component: { template: '<RouterView />' },
            meta: { title: 'Reisleiders' },
            children: [
              {
                path: ':id',
                name: 'tour-leader',
                component: { template: '<RouterView />' },
                meta: { title: 'Reisleider' },
                children: [{ path: 'reizen', component: screen, meta: { title: 'Reizen van reisleider' } }],
              },
            ],
          },
        ],
      },
    ],
  });
  await router.push(path);
  await router.isReady();
  const wrapper = mount({ template: '<RouterView />' }, { global: { plugins: [router] }, attachTo: document.body });
  await flushPromises();
  return { wrapper, router };
}

describe('CrmLayout', () => {
  afterEach(() => {
    vi.resetAllMocks();
    session.user = ref(null);
    document.body.innerHTML = '';
  });

  it('shows only the menu items the user has the right for, plus the overview', async () => {
    session.user = ref(OFFICE);
    const { wrapper } = await mountLayout('/app');

    const nav = wrapper.get('#app-nav').text();
    expect(nav).toContain('Overzicht');
    expect(nav).toContain('Reizen');
    expect(nav).not.toContain('Instellingen');
    expect(wrapper.text()).toContain('Kantoor');
    expect(wrapper.find('.screen').exists()).toBe(true);
  });

  it('builds the breadcrumb trail from meta.title', async () => {
    session.user = ref(OFFICE);
    const { wrapper } = await mountLayout('/app/reizen');

    const trail = wrapper.get('nav[aria-label="Kruimelpad"]');
    expect(trail.find('a[href="/app"]').text()).toBe('Overzicht');
    expect(trail.text()).toContain('Reizen');
    expect(trail.find('a[href="/app/reizen"]').exists()).toBe(false);
  });

  it('links breadcrumbs to the filled-in URL, not to the route pattern', async () => {
    session.user = ref(OFFICE);
    const { wrapper } = await mountLayout('/app/reisleiders/42/reizen');

    const trail = wrapper.get('nav[aria-label="Kruimelpad"]');
    expect(trail.find('a[href="/app/reisleiders/42"]').text()).toBe('Reisleider');
    expect(trail.html()).not.toContain(':id');
    expect(trail.text()).toContain('Reisleiders');
    expect(trail.text()).toContain('Reizen van reisleider');
  });

  it('names a user without role and renders nothing without a session', async () => {
    session.user = ref({ ...OFFICE, role: null, role_label: null, permissions: [] });
    const withoutRole = await mountLayout('/app');
    expect(withoutRole.wrapper.text()).toContain('Geen rol');
    expect(withoutRole.wrapper.get('#app-nav').text()).not.toContain('Reizen');
    withoutRole.wrapper.unmount();

    session.user = ref(null);
    const { wrapper } = await mountLayout('/app');
    expect(wrapper.find('#app-nav').exists()).toBe(false);
  });

  it('logs out and goes to the login screen', async () => {
    session.user = ref(OFFICE);
    logout.mockResolvedValueOnce(undefined);
    const { wrapper, router } = await mountLayout('/app');

    await wrapper.get('.app-header__user-menu button').trigger('click');
    await flushPromises();

    expect(session.clearSession).toHaveBeenCalled();
    expect(router.currentRoute.value.name).toBe('login');
  });

  it('shows an error when logging out fails', async () => {
    session.user = ref(OFFICE);
    logout.mockRejectedValueOnce(new Error('offline'));
    const { wrapper, router } = await mountLayout('/app');

    await wrapper.get('.app-header__user-menu button').trigger('click');
    await flushPromises();

    expect(wrapper.get('.app-header__user-menu [role="alert"]').text()).toContain('Er ging iets mis');
    expect(router.currentRoute.value.path).toBe('/app');
  });
});
