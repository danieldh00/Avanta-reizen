import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import NoAccessView from '../NoAccessView.vue';
import { expectNoAxeViolations } from '@/components/__tests__/axe';

describe('NoAccessView', () => {
  it('explains the missing right and links to the start page', async () => {
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [{ path: '/', name: 'start', component: { template: '<div />' } }],
    });
    await router.push('/');
    const wrapper = mount(NoAccessView, { global: { plugins: [router] }, attachTo: document.body });

    expect(wrapper.get('h1').text()).toBe('Geen toegang');
    expect(wrapper.get('a').attributes('href')).toBe('/');
    await expectNoAxeViolations(wrapper);
    wrapper.unmount();
  });
});
