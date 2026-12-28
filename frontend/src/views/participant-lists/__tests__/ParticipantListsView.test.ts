import type * as ParticipantListsApi from '@/api/participant-lists';
import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';
import ParticipantListsView from '../ParticipantListsView.vue';

const api = vi.hoisted(() => ({ listParticipantLists: vi.fn() }));
vi.mock('@/api/participant-lists', async (original) => ({ ...(await original<typeof ParticipantListsApi>()), ...api }));

const TRIP = {
  id: '01a26938-0000-7000-8000-000000000002',
  title: 'Noorwegen',
  code: 'NO27',
  departure_date: '2027-07-01',
  participant_count: 12,
  in_window: true,
  categories: ['identiteit', 'gezondheid'],
};
const categories = [
  { slug: 'identiteit', label: 'Identiteitsgegevens' },
  { slug: 'gezondheid', label: 'Medische bijzonderheden' },
  { slug: 'religie', label: 'Kerkgenootschap' },
];

describe('ParticipantListsView', () => {
  afterEach(() => {
    vi.resetAllMocks();
  });

  it('links to the file of the trip with the ticked categories only', async () => {
    api.listParticipantLists.mockResolvedValue({ items: [TRIP], limited: false, window: null, categories });
    const wrapper = mount(ParticipantListsView);
    await flushPromises();

    const link = () => wrapper.findAll('a.export-button').map((anchor) => anchor.attributes('href'));
    expect(link()).toContain(`/api/deelnemerslijsten/${TRIP.id}.xlsx`);
    expect(wrapper.text()).toContain('Noorwegen (NO27)');
    expect(wrapper.text()).not.toContain('Kerkgenootschap');

    await wrapper.find('input[type="checkbox"]').setValue(true);
    expect(link()).toContain(`/api/deelnemerslijsten/${TRIP.id}.xlsx?identiteit=1`);
  });

  it('shows the earlier trips on request, for office only', async () => {
    const lists = { items: [TRIP], earlier: false, limited: false, window: null, categories };
    api.listParticipantLists.mockResolvedValueOnce(lists);
    api.listParticipantLists.mockResolvedValueOnce({ ...lists, earlier: true, items: [] });
    const wrapper = mount(ParticipantListsView);
    await flushPromises();
    const chip = wrapper.findAll('button').find((candidate) => candidate.text() === 'Eerdere reizen');
    await chip?.trigger('click');
    await flushPromises();

    expect(api.listParticipantLists).toHaveBeenLastCalledWith(true);
    expect(wrapper.text()).toContain('Geen eerdere reizen met aanmeldingen.');
  });

  it('tells a trip leader about the window and shows an empty text', async () => {
    api.listParticipantLists.mockResolvedValue({
      items: [],
      limited: true,
      window: 'vanaf 14 dagen vóór vertrek tot en met de terugkomstdag',
      categories,
    });
    const wrapper = mount(ParticipantListsView);
    await flushPromises();

    expect(wrapper.text()).toContain('vanaf 14 dagen vóór vertrek');
    expect(wrapper.text()).toContain('reisleidersprofiel');
    expect(wrapper.text()).not.toContain('Eerdere reizen');
  });
});
