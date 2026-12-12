import type * as UsersApi from '@/api/users';
import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter, type Router } from 'vue-router';
import UsersView from '../UsersView.vue';

const api = vi.hoisted(() => ({
  listUsers: vi.fn(),
  inviteUser: vi.fn(),
  updateUser: vi.fn(),
  setBlocked: vi.fn(),
  resendInvite: vi.fn(),
}));
vi.mock('@/api/users', async (original) => ({ ...(await original<typeof UsersApi>()), ...api }));

const KIM = {
  id: '0b5e8f1c-3c3a-4f7e-9a51-2c9d6f0e4b11',
  name: 'Kim Kantoor',
  email: 'kim@example.com',
  role: 'kantoor',
  role_label: 'Kantoor',
  guide_id: null,
  blocked: false,
  invite_pending: false,
  two_factor_enabled: false,
  last_login_at: '2026-12-11T09:00:00+01:00',
  created_at: '2026-12-01T09:00:00+01:00',
};
const BERT = {
  ...KIM,
  id: '1c6f9e2d-4d4b-4a8f-8b62-3d0e7f1a5c22',
  name: 'Bert',
  email: 'bert@example.com',
  role: null,
  role_label: null,
  guide_id: null,
  blocked: true,
  invite_pending: true,
  two_factor_enabled: false,
  last_login_at: null,
};

async function mountUsers(path = '/app/gebruikers'): Promise<{ wrapper: ReturnType<typeof mount>; router: Router }> {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/app/gebruikers/:id?', name: 'users', component: UsersView }],
  });
  await router.push(path);
  await router.isReady();
  const wrapper = mount({ template: '<RouterView />' }, { global: { plugins: [router] }, attachTo: document.body });
  await flushPromises();
  return { wrapper, router };
}

describe('UsersView', () => {
  afterEach(() => {
    vi.resetAllMocks();
    document.body.innerHTML = '';
  });

  it('lists the users with role and status', async () => {
    api.listUsers.mockResolvedValueOnce([BERT, KIM]);
    const { wrapper } = await mountUsers();

    expect(wrapper.text()).toContain('2 gebruikers');
    expect(wrapper.text()).toContain('Kim Kantoor');
    expect(wrapper.text()).toContain('Geen rol');
    expect(wrapper.text()).toContain('Geblokkeerd');
    expect(wrapper.text()).toContain('Nooit');
  });

  it('filters on name and address', async () => {
    api.listUsers.mockResolvedValueOnce([BERT, KIM]);
    const { wrapper } = await mountUsers();

    await wrapper.get('input[type="search"]').setValue('kim@');
    expect(wrapper.text()).toContain('Kim Kantoor');
    expect(wrapper.text()).not.toContain('bert@example.com');
  });

  it('shows the load error and retries', async () => {
    api.listUsers.mockRejectedValueOnce(new Error('offline')).mockResolvedValueOnce([KIM]);
    const { wrapper } = await mountUsers();

    expect(wrapper.text()).toContain('Laden mislukt');
    await wrapper.get('[role="alert"] button').trigger('click');
    await flushPromises();
    expect(wrapper.text()).toContain('Kim Kantoor');
  });

  it('opens the panel from the URL and from the list', async () => {
    api.listUsers.mockResolvedValueOnce([KIM]);
    const { wrapper, router } = await mountUsers(`/app/gebruikers/${KIM.id}`);
    expect(wrapper.find('.side-panel, [role="dialog"], aside').exists()).toBe(true);

    await router.push('/app/gebruikers');
    await flushPromises();
    await wrapper.get('tbody button').trigger('click');
    await flushPromises();
    expect(router.currentRoute.value.params.id).toBe(KIM.id);
  });

  it('invites a user and adds them to the list', async () => {
    api.listUsers.mockResolvedValueOnce([KIM]);
    api.inviteUser.mockResolvedValueOnce(BERT);
    const { wrapper, router } = await mountUsers();

    await wrapper
      .findAll('button')
      .find((button) => button.text() === 'Gebruiker uitnodigen')
      ?.trigger('click');
    await flushPromises();
    expect(router.currentRoute.value.params.id).toBe('nieuw');
    await wrapper.get('input[autocomplete="off"]').setValue('Bert');
    await wrapper.get('input[type="email"]').setValue('bert@example.com');
    await wrapper
      .findAll('button')
      .find((button) => button.text() === 'Uitnodigen')
      ?.trigger('click');
    await flushPromises();

    expect(api.inviteUser).toHaveBeenCalledWith({ name: 'Bert', email: 'bert@example.com', role: '' });
    expect(router.currentRoute.value.params.id).toBe(BERT.id);
    expect(wrapper.text()).toContain('2 gebruikers');
  });

  it('closes the panel', async () => {
    api.listUsers.mockResolvedValueOnce([KIM]);
    const { wrapper, router } = await mountUsers(`/app/gebruikers/${KIM.id}`);

    await wrapper
      .findAll('button')
      // The panel's own button, not the one of the confirmation dialog.
      .find((button) => button.text() === 'Annuleren' && button.element.closest('dialog') === null)
      ?.trigger('click');
    await flushPromises();
    expect(router.currentRoute.value.params.id).toBeFalsy();
  });
});
