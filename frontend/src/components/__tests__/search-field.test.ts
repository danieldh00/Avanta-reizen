import { flushPromises, mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import SearchField from '../SearchField.vue';

async function mountAt(
  path: string,
): Promise<{ wrapper: ReturnType<typeof mount>; router: ReturnType<typeof createRouter> }> {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/:p(.*)*', component: { template: '<i />' } }],
  });
  await router.push(path);
  const wrapper = mount(SearchField, { global: { plugins: [router] } });
  await flushPromises();
  return { wrapper, router };
}

describe('SearchField', () => {
  it('opens the results page with the trimmed term', async () => {
    const { wrapper, router } = await mountAt('/app');
    await wrapper.find('input').setValue('  noorwegen ');
    await wrapper.find('form').trigger('submit');
    await flushPromises();

    expect(router.currentRoute.value.fullPath).toBe('/app/zoeken?q=noorwegen');
  });

  it('starts with the term of the results page and follows it', async () => {
    const { wrapper, router } = await mountAt('/app/zoeken?q=anne');
    expect(wrapper.find('input').element.value).toBe('anne');

    await router.push('/app/zoeken?q=piet');
    await flushPromises();
    expect(wrapper.find('input').element.value).toBe('piet');
  });

  it('has a label for the screen reader', async () => {
    const { wrapper } = await mountAt('/app');
    expect(wrapper.find('label[for="crm-search"]').text()).toBe('Zoeken in het CRM');
  });
});
