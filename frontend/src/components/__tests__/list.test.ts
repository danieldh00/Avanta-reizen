import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import { ApiError } from '@/api/errors';
import DataList from '../DataList.vue';
import type { DataColumn } from '../types';
import FilterBar from '../FilterBar.vue';
import FilterChips from '../FilterChips.vue';
import ListPagination from '../ListPagination.vue';
import { expectNoAxeViolations } from './axe';

interface Trip {
  id: string;
  title: string;
  guide: string;
  priceCents: number;
}

const TRIPS: Trip[] = [
  { id: 'a', title: 'Kamperen in Noorwegen', guide: 'Anne', priceCents: 124500 },
  { id: 'b', title: 'Rondreis Jordanië', guide: 'Esther', priceCents: 189000 },
];
const COLUMNS: DataColumn<Trip>[] = [
  { key: 'title', label: 'Reis', sortable: true, value: (trip) => trip.title },
  { key: 'guide', label: 'Reisleider', priority: 'low', value: (trip) => trip.guide },
  { key: 'price', label: 'Prijs', align: 'end', value: (trip) => trip.priceCents },
];

function mountList(props: Record<string, unknown> = {}, slots: Record<string, string> = {}) {
  return mount(DataList<Trip>, {
    props: { columns: COLUMNS, rows: TRIPS, rowKey: (trip: Trip) => trip.id, caption: 'Reizen', ...props },
    slots,
  });
}

describe('DataList', () => {
  it('renders a table and cards, marks the selected row and passes axe', async () => {
    const wrapper = mountList(
      { selectedKey: 'b' },
      { 'cell-price': '<template #cell-price="{ row }">€ {{ row.priceCents / 100 }}</template>' },
    );
    expect(wrapper.findAll('th').map((th) => th.text())).toEqual(['Reis', 'Reisleider', 'Prijs']);
    expect(wrapper.findAll('tbody tr')[1]?.attributes('aria-current')).toBe('true');
    expect(wrapper.find('tbody td.data-list__end').text()).toBe('€ 1245');
    expect(wrapper.findAll('.data-list__cards li')).toHaveLength(2);
    await expectNoAxeViolations(wrapper);
  });

  it('emits select from the row, its button and the card', async () => {
    const wrapper = mountList({}, { card: '<template #card="{ row }">{{ row.title }} kaart</template>' });
    await wrapper.findAll('tbody tr')[0]?.trigger('click');
    await wrapper.find('.data-list__open').trigger('click');
    await wrapper.findAll('.data-list__card')[1]?.trigger('click');
    expect(wrapper.emitted('select')?.map(([row]) => (row as Trip).id)).toEqual(['a', 'a', 'b']);
    expect(wrapper.find('.data-list__card').text()).toBe('Kamperen in Noorwegen kaart');
  });

  it('is an overview without buttons when readonly; its cards show every column', async () => {
    const wrapper = mountList({ readonly: true });
    expect(wrapper.find('.data-list__open').exists()).toBe(false);
    expect(wrapper.find('button.data-list__card').exists()).toBe(false);
    await wrapper.findAll('tbody tr')[0]?.trigger('click');
    await wrapper.find('.data-list__card').trigger('click');
    expect(wrapper.emitted('select')).toBeUndefined();
    expect(wrapper.find('.data-list__card dl').text()).toBe('ReisKamperen in NoorwegenReisleiderAnnePrijs124500');
    await expectNoAxeViolations(wrapper);
  });

  it('lets a wrap column break long text, and only that column', () => {
    const wrapper = mountList({
      columns: [
        { key: 'title', label: 'Reis', wrap: true, value: (trip: Trip) => trip.title },
        { key: 'guide', label: 'Reisleider', value: (trip: Trip) => trip.guide },
      ],
    });
    expect(wrapper.findAll('th.data-list__wrap')).toHaveLength(1);
    expect(wrapper.findAll('td.data-list__wrap')).toHaveLength(TRIPS.length);
    expect(wrapper.find('th.data-list__wrap').text()).toBe('Reis');
  });

  it('hides low-priority columns when compact', () => {
    expect(
      mountList({ compact: true })
        .findAll('th')
        .map((th) => th.text()),
    ).toEqual(['Reis', 'Prijs']);
  });

  it('sorts: aria-sort follows the sort and a click asks for the other direction', async () => {
    const wrapper = mountList({ sort: { key: 'title', direction: 'asc' } });
    expect(wrapper.find('th').attributes('aria-sort')).toBe('ascending');
    await wrapper.find('.data-list__sort').trigger('click');
    expect(wrapper.emitted('sort')?.[0]).toEqual([{ key: 'title', direction: 'desc' }]);
    await wrapper.setProps({ sort: { key: 'title', direction: 'desc' } });
    expect(wrapper.find('th').attributes('aria-sort')).toBe('descending');
    await wrapper.find('.data-list__sort').trigger('click');
    expect(wrapper.emitted('sort')?.[1]).toEqual([{ key: 'title', direction: 'asc' }]);
  });

  it('shows loading, error and empty states', async () => {
    expect(mountList({ loading: true }).text()).toContain('Laden…');
    const failed = mountList({ error: new ApiError(500, 'Server stuk') });
    expect(failed.text()).toContain('Server stuk');
    await failed.find('button').trigger('click');
    expect(failed.emitted('retry')).toHaveLength(1);
    expect(mountList({ rows: [], emptyText: 'Geen reizen' }).text()).toContain('Geen reizen');
    expect(mountList({ rows: [] }, { empty: '<p>Leeg hier</p>' }).text()).toContain('Leeg hier');
  });

  it('shows summary and footer slots', () => {
    const wrapper = mountList({}, { summary: '2 reizen', footer: '<p class="voet">voet</p>' });
    expect(wrapper.find('.data-list__summary').text()).toBe('2 reizen');
    expect(wrapper.find('.voet').exists()).toBe(true);
  });
});

describe('FilterChips', () => {
  it('marks the active chip and switches on click', async () => {
    const wrapper = mount(FilterChips, {
      props: {
        label: 'Status',
        modelValue: 'komend',
        chips: [
          { value: 'komend', label: 'Komend', count: 36 },
          { value: 'concept', label: 'Concept' },
        ],
      },
    });
    const chips = wrapper.findAll('button');
    expect(chips[0]?.attributes('aria-pressed')).toBe('true');
    expect(chips[0]?.text()).toContain('36');
    await chips[1]?.trigger('click');
    expect(wrapper.emitted('update:modelValue')?.[0]).toEqual(['concept']);
    await expectNoAxeViolations(wrapper);
  });
});

describe('FilterBar', () => {
  it('binds the search and shows chips and more filters', async () => {
    const wrapper = mount(FilterBar, {
      props: { search: '', searchLabel: 'Zoek op reis', activeCount: 2 },
      slots: { default: '<span class="chips">chips</span>', more: '<span class="more">meer</span>' },
    });
    await wrapper.find('input').setValue('noor');
    expect(wrapper.emitted('update:search')?.[0]).toEqual(['noor']);
    expect(wrapper.find('.chips').exists()).toBe(true);
    const toggle = wrapper.find('.filter-bar__toggle');
    expect(toggle.text()).toContain('Filters (2)');
    expect(toggle.attributes('aria-expanded')).toBe('false');
    await toggle.trigger('click');
    expect(toggle.attributes('aria-expanded')).toBe('true');
    expect(wrapper.find('.filter-bar__more').classes()).toContain('filter-bar__more--open');
    await expectNoAxeViolations(wrapper);
  });

  it('has no toggle without extra filters and collapses on request', () => {
    const plain = mount(FilterBar);
    expect(plain.find('.filter-bar__toggle').exists()).toBe(false);
    const collapsed = mount(FilterBar, { props: { collapsed: true }, slots: { more: 'x' } });
    expect(collapsed.classes()).toContain('filter-bar--collapsed');
    expect(collapsed.find('.filter-bar__toggle').text()).toBe('Filters');
  });
});

describe('ListPagination', () => {
  it('shows the range and moves between pages', async () => {
    const wrapper = mount(ListPagination, { props: { page: 1, total: 36, pageSize: 10 } });
    expect(wrapper.text()).toContain('1–10 van 36');
    const buttons = wrapper.findAll('button');
    expect(buttons[0]?.attributes('disabled')).toBeDefined();
    expect(buttons[1]?.attributes('aria-current')).toBe('page');
    await buttons[2]?.trigger('click');
    await buttons.at(-1)?.trigger('click');
    expect(wrapper.emitted('update:page')).toEqual([[2], [3]]);
    await expectNoAxeViolations(wrapper);
  });

  it('windows the page numbers and handles the last page and no rows', async () => {
    const wrapper = mount(ListPagination, { props: { page: 10, total: 100, pageSize: 10 } });
    expect(
      wrapper
        .findAll('button')
        .slice(1, -1)
        .map((button) => button.text()),
    ).toEqual(['Pagina 6', 'Pagina 7', 'Pagina 8', 'Pagina 9', 'Pagina 10']);
    expect(wrapper.findAll('button').at(-1)?.attributes('disabled')).toBeDefined();
    await wrapper.findAll('button')[0]?.trigger('click');
    expect(wrapper.emitted('update:page')?.[0]).toEqual([9]);
    const empty = mount(ListPagination, { props: { page: 1, total: 0, pageSize: 10 } });
    expect(empty.text()).toContain('0–0 van 0');
    expect(empty.find('button').exists()).toBe(false);
  });
});
