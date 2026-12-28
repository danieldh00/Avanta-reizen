import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';
import AppIcon from '../AppIcon.vue';
import AppShell from '../AppShell.vue';
import ModalDialog from '../ModalDialog.vue';
import ToastHost from '../ToastHost.vue';
import type { NavGroup } from '../navigation';
import { activeToasts, dismissToast, showToast } from '../toast';
import { expectNoAxeViolations } from './axe';
import { testRouter } from './router';

const GROUPS: NavGroup[] = [
  { items: [{ label: 'Overzicht', to: '/', icon: 'home' }] },
  {
    title: 'Boekingen',
    items: [
      { label: 'Berichten', to: '/berichten', icon: 'mail', count: 120 },
      { label: 'Deelnemers', to: '/deelnemers', icon: 'users', count: 3 },
    ],
  },
  { title: 'Reisaanbod', items: [{ label: 'Reizen', to: '/reizen', icon: 'location' }] },
];

async function mountShell() {
  const router = await testRouter('/reizen');
  const wrapper = mount(AppShell, {
    props: {
      groups: GROUPS,
      footer: [{ label: 'Beheer', to: '/beheer', icon: 'settings' }],
      crumbs: [{ label: 'Reisaanbod', to: '/' }, { label: 'Reizen' }],
      user: { name: 'Daniël den Hollander', role: 'Beheerder' },
      siteHref: '/',
    },
    slots: { default: '<h1>Reizen</h1>', 'user-menu': '<a href="/uitloggen">Uitloggen</a>' },
    global: { plugins: [router] },
    attachTo: document.body,
  });
  return { router, wrapper };
}

afterEach(() => {
  localStorage.clear();
  document.body.innerHTML = '';
});

describe('AppShell', () => {
  it('renders menu, header, crumbs and content, and passes axe', async () => {
    const { wrapper } = await mountShell();
    expect(wrapper.find('nav[aria-label="Hoofdmenu"]').exists()).toBe(true);
    expect(wrapper.find('.router-link-active').text()).toContain('Reizen');
    expect(wrapper.find('[aria-current="page"]').text()).toBe('Reizen');
    expect(wrapper.find('.app-nav__count').text()).toContain('99+');
    expect(wrapper.find('.app-header__avatar').text()).toBe('DD');
    expect(wrapper.find('main h1').text()).toBe('Reizen');
    expect(wrapper.text()).toContain('Uitloggen');
    await expectNoAxeViolations(wrapper);
  });

  it('remembers the compact menu in this browser', async () => {
    const { wrapper } = await mountShell();
    await wrapper.find('.app-nav__collapse').trigger('click');
    expect(wrapper.find('.app-shell').classes()).toContain('app-shell--compact');
    expect(localStorage.getItem('avanta.nav.compact')).toBe('1');
    await wrapper.find('.app-nav__collapse').trigger('click');
    expect(localStorage.getItem('avanta.nav.compact')).toBe('0');
  });

  it('opens the phone drawer and closes it by backdrop, close button, Escape and navigation', async () => {
    const { router, wrapper } = await mountShell();
    const toggle = wrapper.find('.app-header__menu');
    await toggle.trigger('click');
    expect(toggle.attributes('aria-expanded')).toBe('true');
    expect(wrapper.find('.app-nav').classes()).toContain('app-nav--open');
    await wrapper.find('.app-shell__backdrop').trigger('click');
    expect(wrapper.find('.app-shell__backdrop').exists()).toBe(false);
    await toggle.trigger('click');
    await wrapper.find('.app-nav__close').trigger('click');
    expect(toggle.attributes('aria-expanded')).toBe('false');
    await toggle.trigger('click');
    await wrapper.find('.app-shell').trigger('keydown', { key: 'Escape' });
    expect(toggle.attributes('aria-expanded')).toBe('false');
    await toggle.trigger('click');
    await router.push('/deelnemers');
    await flushPromises();
    expect(toggle.attributes('aria-expanded')).toBe('false');
  });
});

describe('toasts', () => {
  it('shows a success toast that disappears and an error toast that stays', async () => {
    vi.useFakeTimers();
    const wrapper = mount(ToastHost);
    showToast('Reis opgeslagen');
    const errorId = showToast('Opslaan mislukt', 'error');
    await flushPromises();
    expect(wrapper.findAll('.toast-host__toast')).toHaveLength(2);
    vi.advanceTimersByTime(5000);
    await flushPromises();
    expect(activeToasts.value.map((toast) => toast.message)).toEqual(['Opslaan mislukt']);
    await wrapper.find('.toast-host__close').trigger('click');
    expect(activeToasts.value).toHaveLength(0);
    dismissToast(errorId);
    vi.useRealTimers();
  });
});

describe('ModalDialog', () => {
  it('opens with its title, tells when it is there and closes on request', async () => {
    const wrapper = mount(ModalDialog, {
      props: { open: false, title: 'Je sessie is verlopen' },
      slots: { default: '<p>Tekst</p>' },
      attachTo: document.body,
    });
    await flushPromises();
    expect(wrapper.find('dialog[open]').exists()).toBe(false);
    await wrapper.setProps({ open: true });
    await flushPromises();
    expect(wrapper.emitted('opened')).toHaveLength(1);
    await expectNoAxeViolations(wrapper);
    await wrapper.find('dialog').trigger('cancel');
    expect(wrapper.emitted('cancel')).toHaveLength(1);
    await wrapper.setProps({ open: false });
    await flushPromises();
    expect(wrapper.find('dialog[open]').exists()).toBe(false);
    wrapper.unmount();
  });
});

describe('AppIcon', () => {
  it('is hidden from screen readers', () => {
    const wrapper = mount(AppIcon, { props: { name: 'users' } });
    expect(wrapper.attributes('aria-hidden')).toBe('true');
    expect(wrapper.findAll('path').length).toBeGreaterThan(1);
  });
});
