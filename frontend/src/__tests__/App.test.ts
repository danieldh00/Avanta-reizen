import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, describe, expect, it } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import { ApiError } from '@/api/errors';
import { activeToasts, dismissToast, showToast } from '@/components/toast';
import { expectNoAxeViolations } from '@/components/__tests__/axe';
import { firstNavigationFailed } from '@/router/navigation-failure';
import App from '../App.vue';

describe('App', () => {
  afterEach(() => {
    for (const toast of activeToasts.value) dismissToast(toast.id);
    document.body.innerHTML = '';
  });

  it('shows a page with a retry when the first page cannot be opened', async () => {
    let down = true;
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [{ path: '/app', component: { template: '<p>Overzicht</p>' } }],
    });
    router.beforeEach(() => {
      if (down) throw new ApiError(503, 'De server is even niet bereikbaar.');
    });
    router.onError((error: unknown, to) => firstNavigationFailed(router, error, to.fullPath));
    const wrapper = mount(App, { global: { plugins: [router] }, attachTo: document.body });
    await router.push('/app').catch(() => undefined);
    await flushPromises();
    expect(wrapper.text()).toContain('De server is even niet bereikbaar.');
    await expectNoAxeViolations(wrapper);

    await wrapper.get('button').trigger('click');
    await flushPromises();
    expect(wrapper.text()).toContain('De server is even niet bereikbaar.');
    down = false;
    await wrapper.get('button').trigger('click');
    await flushPromises();
    expect(wrapper.text()).toBe('Overzicht');
  });

  it('shows messages on every screen, also outside the CRM', async () => {
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [{ path: '/betalen/x', component: { template: '<p>Betalen</p>' } }],
    });
    await router.push('/betalen/x');
    const wrapper = mount(App, { global: { plugins: [router] } });
    showToast('Er ging iets mis.', 'error');
    await flushPromises();
    expect(wrapper.text()).toContain('Er ging iets mis.');
  });
});
