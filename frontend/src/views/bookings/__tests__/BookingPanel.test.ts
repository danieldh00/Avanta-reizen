import type * as BookingsApi from '@/api/bookings';
import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import { ref } from 'vue';
import { ApiError } from '@/api/errors';
import { expectNoAxeViolations } from '@/components/__tests__/axe';
import BookingPanel from '../BookingPanel.vue';
import { BOOKING_ID, booking } from './fixtures';

const api = vi.hoisted(() => ({ getBooking: vi.fn(), changeBookingStatus: vi.fn(), addBookingNote: vi.fn() }));
vi.mock('@/api/bookings', async (original) => ({ ...(await original<typeof BookingsApi>()), ...api }));

const session = vi.hoisted((): { user: unknown } => ({ user: null }));
vi.mock('@/session', () => ({ useSession: () => ({ user: ref(session.user) }) }));

async function mountPanel() {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/:any(.*)', component: { template: '<p />' } }],
  });
  const wrapper = mount(BookingPanel, {
    props: { id: BOOKING_ID },
    global: { plugins: [router] },
    attachTo: document.body,
  });
  await flushPromises();
  return wrapper;
}

const button = (wrapper: ReturnType<typeof mount>, text: string) =>
  wrapper.findAll('button').find((candidate) => candidate.text().startsWith(text));

describe('BookingPanel', () => {
  afterEach(() => {
    vi.resetAllMocks();
    document.body.innerHTML = '';
  });

  it('shows the booking with its costs and passes axe', async () => {
    session.user = { permissions: ['deelnemers'], trip_scoped: false };
    api.getBooking.mockResolvedValue(booking());
    const wrapper = await mountPanel();

    expect(wrapper.text()).toContain('Voorbeeld Deelnemer');
    expect(wrapper.text()).toContain('Telefonisch');
    expect(wrapper.text()).toContain('Reissom');
    // 1295,00 + 5,00 + 15,00
    expect(wrapper.text()).toMatch(/Totaal\s*€\s*1\.315,00/);
    expect(wrapper.find('a').attributes('href')).toContain('/app/deelnemers/');
    await expectNoAxeViolations(wrapper);
  });

  it('opens a booking on a trip without a price or deposit', async () => {
    api.getBooking.mockResolvedValue(booking({ price_cents: null, deposit_cents: null, deposit_required_cents: null }));
    const wrapper = await mountPanel();
    expect(wrapper.text()).toContain('Voorbeeld Deelnemer');
    expect(wrapper.text()).not.toContain('NaN');
  });

  it('shows a tour leader the name without a link: the participants screen is closed for them', async () => {
    session.user = { permissions: ['deelnemers'], trip_scoped: true };
    api.getBooking.mockResolvedValue(booking());
    const wrapper = await mountPanel();
    expect(wrapper.text()).toContain('Voorbeeld Deelnemer');
    expect(wrapper.find('a').exists()).toBe(false);
  });

  it('changes the status and asks a reason for cancelling', async () => {
    api.getBooking.mockResolvedValue(booking());
    const confirmed = booking({ status: 'bevestigd', status_label: 'Bevestigd', next_statuses: [] });
    api.changeBookingStatus.mockResolvedValue(confirmed);
    const wrapper = await mountPanel();

    await wrapper.find('select').setValue('geannuleerd');
    expect(wrapper.text()).toContain('Reden van annuleren');
    await wrapper.find('select').setValue('bevestigd');
    await wrapper.find('textarea').setValue('Na telefoontje');
    await wrapper.find('form').trigger('submit');
    await flushPromises();

    expect(api.changeBookingStatus).toHaveBeenCalledWith(BOOKING_ID, {
      from: 'nieuw',
      to: 'bevestigd',
      note: 'Na telefoontje',
    });
    expect(wrapper.emitted('changed')).toHaveLength(1);
    expect(wrapper.find('select').exists()).toBe(false);
  });

  it('shows the message when someone else changed the status first', async () => {
    api.getBooking.mockResolvedValue(booking());
    api.changeBookingStatus.mockRejectedValue(new ApiError(409, 'De status is intussen gewijzigd.'));
    const wrapper = await mountPanel();

    await wrapper.find('select').setValue('bevestigd');
    await wrapper.find('form').trigger('submit');
    await flushPromises();
    expect(wrapper.text()).toContain('De status is intussen gewijzigd.');
  });

  it('shows the history and adds a note', async () => {
    api.getBooking.mockResolvedValue(booking());
    const withNote = booking({
      events: [
        ...booking().events,
        {
          id: crypto.randomUUID(),
          from_status: 'nieuw',
          to_status: 'nieuw',
          note: 'Belt terug',
          actor_name: null,
          created_at: '2026-12-12T09:00:00+01:00',
        },
      ],
    });
    api.addBookingNote.mockResolvedValue(withNote);
    const wrapper = await mountPanel();

    await button(wrapper, 'Historie')?.trigger('click');
    expect(wrapper.text()).toContain('Aangemeld');
    expect(wrapper.text()).toContain('Medewerker Kantoor');
    await wrapper.find('textarea').setValue('Belt terug');
    await wrapper.find('form').trigger('submit');
    await flushPromises();

    expect(api.addBookingNote).toHaveBeenCalledWith(BOOKING_ID, 'Belt terug');
    expect(wrapper.text()).toContain('Notitie');
    expect(wrapper.find('textarea').element.value).toBe('');
    await expectNoAxeViolations(wrapper);
  });

  it('is read only for a trip leader and shows a load error', async () => {
    api.getBooking.mockResolvedValueOnce(booking({ can_edit: false, next_statuses: [] }));
    const wrapper = await mountPanel();
    expect(wrapper.find('select').exists()).toBe(false);
    await button(wrapper, 'Historie')?.trigger('click');
    expect(wrapper.find('textarea').exists()).toBe(false);

    // Without office data: no history tab, no costs, no payment choice.
    api.getBooking.mockResolvedValueOnce(
      booking({ internal: false, can_edit: false, next_statuses: [], events: [], charges: [], payment_choice: '' }),
    );
    const leader = await mountPanel();
    expect(button(leader, 'Historie')).toBeUndefined();
    expect(leader.text()).not.toContain('Kosten');
    expect(leader.text()).not.toContain('Betaalkeuze');
    expect(leader.text()).toContain('Voorbeeldreis');

    api.getBooking.mockRejectedValue(new Error('weg'));
    const failing = await mountPanel();
    expect(failing.text()).toContain('Opnieuw');
  });
});
