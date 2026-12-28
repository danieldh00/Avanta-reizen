import type * as SearchApi from '@/api/search';
import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import SearchView from '../SearchView.vue';

const api = vi.hoisted(() => ({ searchCrm: vi.fn() }));
vi.mock('@/api/search', async (original) => ({ ...(await original<typeof SearchApi>()), ...api }));

const EMPTY = { q: '', too_short: false, searchable: true, groups: [] };

async function mountAt(
  path: string,
  component: object,
): Promise<{ wrapper: ReturnType<typeof mount>; router: ReturnType<typeof createRouter> }> {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/:p(.*)*', component: { template: '<i />' } }],
  });
  await router.push(path);
  const wrapper = mount(component, { global: { plugins: [router] } });
  await flushPromises();
  return { wrapper, router };
}

describe('search', () => {
  afterEach(() => {
    vi.resetAllMocks();
  });

  it('shows the hits per source with a link', async () => {
    api.searchCrm.mockResolvedValue({
      q: 'anne',
      too_short: false,
      searchable: true,
      groups: [
        {
          key: 'deelnemers',
          title: 'Deelnemers',
          more: true,
          items: [{ id: 'a', label: 'de Vries, Anne', detail: 'Zwolle', href: '/app/deelnemers/a' }],
        },
      ],
    });
    const { wrapper } = await mountAt('/app/zoeken?q=anne', SearchView);

    expect(api.searchCrm).toHaveBeenCalledWith('anne');
    expect(wrapper.find('a[href="/app/deelnemers/a"]').text()).toBe('de Vries, Anne');
    expect(wrapper.text()).toContain('Zwolle');
    expect(wrapper.text()).toContain('Alleen de eerste 1');
  });

  it('ignores an answer that arrives after a newer search', async () => {
    let first: (answer: object) => void = () => undefined;
    api.searchCrm.mockImplementationOnce(() => new Promise((resolve) => (first = resolve)));
    api.searchCrm.mockResolvedValueOnce({ ...EMPTY, q: 'pieters' });
    const { wrapper, router } = await mountAt('/app/zoeken?q=jansen', SearchView);
    await router.push('/app/zoeken?q=pieters');
    await flushPromises();
    first({ ...EMPTY, q: 'jansen' });
    await flushPromises();
    expect(wrapper.text()).toContain('Zoeken: pieters');
  });

  it('says what to do for an empty, a short and a fruitless search', async () => {
    api.searchCrm.mockResolvedValueOnce(EMPTY);
    expect((await mountAt('/app/zoeken', SearchView)).wrapper.text()).toContain('Zoek op naam');

    api.searchCrm.mockResolvedValueOnce({ ...EMPTY, q: 'a', too_short: true });
    expect((await mountAt('/app/zoeken?q=a', SearchView)).wrapper.text()).toContain('Typ minstens 2 tekens');

    api.searchCrm.mockResolvedValueOnce({ ...EMPTY, q: 'xyz' });
    expect((await mountAt('/app/zoeken?q=xyz', SearchView)).wrapper.text()).toContain('Niets gevonden voor “xyz”');

    api.searchCrm.mockResolvedValueOnce({ ...EMPTY, searchable: false });
    expect((await mountAt('/app/zoeken', SearchView)).wrapper.text()).toContain('niets dat je kunt doorzoeken');
  });
});
