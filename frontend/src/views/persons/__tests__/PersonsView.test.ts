import type * as PersonsApi from '@/api/persons';
import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter, type Router } from 'vue-router';
import { expectNoAxeViolations } from '@/components/__tests__/axe';
import PersonsView from '../PersonsView.vue';
import { ANNE_ID, ANNE_SUMMARY, anne } from './fixtures';

const api = vi.hoisted(() => ({ listPersons: vi.fn(), getPerson: vi.fn() }));
vi.mock('@/api/persons', async (original) => ({ ...(await original<typeof PersonsApi>()), ...api }));

const page = (items = [ANNE_SUMMARY], duplicates = 0) => ({
  items,
  page: 1,
  pages: 1,
  total: items.length,
  duplicates,
});

async function mountPersons(path = '/app/deelnemers'): Promise<{ wrapper: ReturnType<typeof mount>; router: Router }> {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/app/deelnemers/:id?', name: 'persons', component: PersonsView }],
  });
  await router.push(path);
  await router.isReady();
  const wrapper = mount({ template: '<RouterView />' }, { global: { plugins: [router] }, attachTo: document.body });
  await flushPromises();
  return { wrapper, router };
}

const buttonStartingWith = (wrapper: ReturnType<typeof mount>, text: string) =>
  wrapper.findAll('button').find((button) => button.text().startsWith(text));

describe('PersonsView', () => {
  afterEach(() => {
    vi.resetAllMocks();
    vi.useRealTimers();
    document.body.innerHTML = '';
  });

  it('lists the participants and passes axe', async () => {
    const duplicate = {
      ...ANNE_SUMMARY,
      id: '1c6f9e2d-4d4b-4a8f-8b62-3d0e7f1a5c22',
      duplicate_of: ANNE_ID,
      anonymized: true,
    };
    api.listPersons.mockResolvedValue(page([ANNE_SUMMARY, duplicate], 1));
    const { wrapper } = await mountPersons();

    expect(api.listPersons).toHaveBeenCalledWith({ search: '', duplicates: false, page: 1 });
    expect(wrapper.text()).toContain('Anne de Vries');
    expect(wrapper.text()).toContain('2 deelnemers');
    expect(wrapper.text()).toContain('Mogelijk dubbel');
    expect(wrapper.text()).toContain('Gewist');
    await expectNoAxeViolations(wrapper);
  });

  it('goes to the last page that still exists when a page is empty', async () => {
    api.listPersons
      .mockResolvedValueOnce({ ...page(), pages: 2, total: 51 })
      .mockResolvedValueOnce({ ...page([]), page: 2 })
      .mockResolvedValueOnce(page());
    const { wrapper } = await mountPersons();
    await wrapper
      .findAll('.list-pagination button')
      .find((button) => button.text().endsWith('2'))
      ?.trigger('click');
    await flushPromises();
    expect(api.listPersons.mock.calls.map(([query]: { page: number }[]) => query?.page)).toEqual([1, 2, 1]);
  });

  it('searches after a pause and filters on possible duplicates', async () => {
    vi.useFakeTimers();
    api.listPersons.mockResolvedValue(page());
    const { wrapper } = await mountPersons();

    await wrapper.get('input[type="search"]').setValue('  vries ');
    vi.advanceTimersByTime(350);
    await flushPromises();
    expect(api.listPersons).toHaveBeenLastCalledWith({ search: 'vries', duplicates: false, page: 1 });

    await buttonStartingWith(wrapper, 'Mogelijk dubbel')?.trigger('click');
    await flushPromises();
    expect(api.listPersons).toHaveBeenLastCalledWith({ search: 'vries', duplicates: true, page: 1 });
  });

  it('opens a participant in the side panel and closes it again', async () => {
    api.listPersons.mockResolvedValue(page());
    api.getPerson.mockResolvedValue(anne());
    const { wrapper, router } = await mountPersons();

    await wrapper.get('tbody tr').trigger('click');
    await flushPromises();
    expect(router.currentRoute.value.fullPath).toBe(`/app/deelnemers/${ANNE_ID}`);
    expect(api.getPerson).toHaveBeenCalledWith(ANNE_ID);
    expect(wrapper.get('.side-panel').text()).toContain('Anne de Vries');

    await buttonStartingWith(wrapper, 'Terug naar Deelnemers')?.trigger('click');
    await flushPromises();
    expect(router.currentRoute.value.fullPath).toBe('/app/deelnemers');
  });

  it('shows a load error with retry', async () => {
    api.listPersons.mockRejectedValueOnce(new Error('netwerk')).mockResolvedValueOnce(page());
    const { wrapper } = await mountPersons();
    const retry = wrapper.findAll('button').find((button) => button.text().toLowerCase().includes('opnieuw'));
    expect(retry).toBeDefined();
    await retry?.trigger('click');
    await flushPromises();
    expect(wrapper.text()).toContain('Anne de Vries');
  });
});
