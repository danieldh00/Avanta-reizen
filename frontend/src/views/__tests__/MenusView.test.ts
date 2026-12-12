import { flushPromises } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { Menus } from '@/api/cms';
import { ApiError } from '@/api/errors';
import MenusView from '../cms/MenusView.vue';
import { button, confirmDelete, mountScreen } from './cms-helpers';

const getMenus = vi.hoisted(() => vi.fn());
const createMenuItem = vi.hoisted(() => vi.fn());
const updateMenuItem = vi.hoisted(() => vi.fn());
const deleteMenuItem = vi.hoisted(() => vi.fn());
const showToast = vi.hoisted(() => vi.fn());
vi.mock('@/api/cms', async (original) => ({
  ...(await original<object>()),
  getMenus,
  createMenuItem,
  updateMenuItem,
  deleteMenuItem,
}));
vi.mock('@/components/toast', async (original) => ({ ...(await original<object>()), showToast }));

const item = (id: string, label: string, overrides = {}) => ({
  id,
  menu: 'hoofd' as const,
  parent_id: null,
  label,
  href: `/${id}/`,
  sort_order: 10,
  ...overrides,
});
const MAIN_ITEMS: Menus['menus'][number]['items'] = [
  { ...item('reizen', 'Reizen'), children: [] },
  { ...item('over', 'Over Avanta'), children: [item('faq', 'Veelgestelde vragen', { parent_id: 'over' })] },
];
const FOOTER = {
  key: 'voet' as const,
  label: 'Menu in de voettekst',
  items: [{ ...item('contact', 'Contact', { menu: 'voet' }), children: [] }],
};
const MENUS: Menus = { menus: [{ key: 'hoofd', label: 'Hoofdmenu', items: MAIN_ITEMS }, FOOTER], max_items: 40 };

describe('MenusView', () => {
  beforeEach(() => {
    getMenus.mockResolvedValue(MENUS);
  });
  afterEach(() => {
    vi.clearAllMocks();
    document.body.innerHTML = '';
  });

  it('shows the main menu with its submenu, and the footer menu on request', async () => {
    const { wrapper } = await mountScreen(MenusView, '/app/menus/:id?', '/app/menus');
    expect(wrapper.text()).toContain('Veelgestelde vragen');
    expect(wrapper.find('.menu-label--child').exists()).toBe(true);
    expect(wrapper.text()).not.toContain('Contact');
    await button(wrapper, 'Menu in de voettekst 1').trigger('click');
    expect(wrapper.text()).toContain('Contact');
    expect(wrapper.text()).not.toContain('Reizen');
  });

  it('creates an item under a parent and opens it in its menu', async () => {
    createMenuItem.mockResolvedValue(item('nieuw-id', 'Visie', { parent_id: 'over' }));
    getMenus.mockResolvedValueOnce(MENUS).mockResolvedValueOnce({
      ...MENUS,
      menus: [
        { key: 'hoofd', label: 'Hoofdmenu', items: [...MAIN_ITEMS, { ...item('nieuw-id', 'Visie'), children: [] }] },
        FOOTER,
      ],
    });
    const { wrapper, router } = await mountScreen(MenusView, '/app/menus/:id?', '/app/menus/nieuw');
    const selects = wrapper.findAll('#menu-form select');
    expect(selects[1]?.findAll('option').map((option) => option.text())).toEqual([
      'Bovenaan (geen submenu)',
      'Reizen',
      'Over Avanta',
    ]);
    await selects[1]?.setValue('over');
    const inputs = wrapper.findAll('#menu-form input');
    await inputs[0]?.setValue(' Visie ');
    await inputs[1]?.setValue('/visie/');
    await wrapper.find('#menu-form').trigger('submit');
    await flushPromises();
    expect(createMenuItem).toHaveBeenCalledWith({
      menu: 'hoofd',
      parent_id: 'over',
      label: 'Visie',
      href: '/visie/',
      sort_order: 0,
    });
    expect(router.currentRoute.value.path).toBe('/app/menus/nieuw-id');
  });

  it('hides the parent choice in the footer menu and for an item with a submenu', async () => {
    const { wrapper, router } = await mountScreen(MenusView, '/app/menus/:id?', '/app/menus/over');
    expect(wrapper.findAll('#menu-form select')).toHaveLength(1);
    await router.push('/app/menus/reizen');
    await flushPromises();
    expect(wrapper.findAll('#menu-form select')).toHaveLength(2);
    await wrapper.findAll('#menu-form select')[1]?.setValue('over');
    await wrapper.find('#menu-form select').setValue('voet');
    await flushPromises();
    expect(wrapper.findAll('#menu-form select')).toHaveLength(1);
    updateMenuItem.mockResolvedValue(item('reizen', 'Reizen', { menu: 'voet' }));
    await wrapper.find('#menu-form').trigger('submit');
    await flushPromises();
    expect(updateMenuItem).toHaveBeenCalledWith('reizen', expect.objectContaining({ menu: 'voet', parent_id: null }));
  });

  it('deletes an item with its submenu after confirmation', async () => {
    deleteMenuItem.mockResolvedValue(undefined);
    const { wrapper, router } = await mountScreen(MenusView, '/app/menus/:id?', '/app/menus/over');
    expect(wrapper.text()).toContain('samen met 1 items in het submenu');
    await confirmDelete(wrapper);
    expect(deleteMenuItem).toHaveBeenCalledWith('over');
    expect(router.currentRoute.value.path).toBe('/app/menus');
  });

  it('shows a load error with a retry', async () => {
    getMenus.mockRejectedValueOnce(new ApiError(500, 'Kapot'));
    const { wrapper } = await mountScreen(MenusView, '/app/menus/:id?', '/app/menus');
    await button(wrapper, 'Opnieuw proberen').trigger('click');
    await flushPromises();
    expect(getMenus).toHaveBeenCalledTimes(2);
  });
});
