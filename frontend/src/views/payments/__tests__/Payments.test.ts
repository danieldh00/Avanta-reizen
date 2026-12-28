import type * as PaymentsApi from '@/api/payments';
import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter, type Router } from 'vue-router';
import { bookingPaymentsResponseSchema, paymentPageSchema, type BookingPayments } from '@/api/payments';
import { ApiError } from '@/api/errors';
import { expectNoAxeViolations } from '@/components/__tests__/axe';
import PaymentPanel from '../PaymentPanel.vue';
import PaymentsView from '../PaymentsView.vue';

const api = vi.hoisted(() => ({
  listPayments: vi.fn(),
  listPaymentTrips: vi.fn(() => Promise.resolve([])),
  getBookingPayments: vi.fn(),
  registerPayment: vi.fn(),
  addCharge: vi.fn(),
  removeCharge: vi.fn(),
  sendPaymentReminder: vi.fn(),
}));
vi.mock('@/api/payments', async (original) => ({ ...(await original<typeof PaymentsApi>()), ...api }));

const contracts = join(import.meta.dirname, '..', '..', '..', '..', '..', 'contracts');
const read = (name: string): unknown => JSON.parse(readFileSync(join(contracts, name), 'utf8')) as unknown;
const examplePage = paymentPageSchema.parse(read('payments.index.json'));
const example = bookingPaymentsResponseSchema.parse(read('payments.show.json')).data;
const detail = (overrides: Partial<BookingPayments> = {}): BookingPayments => ({
  ...structuredClone(example),
  ...overrides,
});
const BOOKING_ID = example.booking.id;

async function mountView(path = '/app/betalingen'): Promise<{ wrapper: ReturnType<typeof mount>; router: Router }> {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/app/betalingen/:id?', component: PaymentsView }],
  });
  await router.push(path);
  await router.isReady();
  const wrapper = mount({ template: '<RouterView />' }, { global: { plugins: [router] }, attachTo: document.body });
  await flushPromises();
  return { wrapper, router };
}

const mountPanel = async (): Promise<ReturnType<typeof mount>> => {
  const wrapper = mount(PaymentPanel, {
    props: { id: BOOKING_ID },
    global: {
      plugins: [
        createRouter({
          history: createMemoryHistory(),
          routes: [{ path: '/:p(.*)*', component: { template: '<i />' } }],
        }),
      ],
    },
    attachTo: document.body,
  });
  await flushPromises();
  return wrapper;
};

const button = (wrapper: ReturnType<typeof mount>, text: string) =>
  wrapper.findAll('button').find((candidate) => candidate.text().startsWith(text));

describe('PaymentsView', () => {
  afterEach(() => {
    vi.resetAllMocks();
    document.body.innerHTML = '';
  });

  it('shows what is still to pay, the Excel link and passes axe', async () => {
    api.listPayments.mockResolvedValue(examplePage);
    const { wrapper } = await mountView();

    expect(api.listPayments).toHaveBeenCalledWith({ view: 'open', trip: '', page: 1 });
    expect(wrapper.text()).toContain('Voorbeeld Deelnemer');
    expect(wrapper.text()).toContain('€ 1.045,00');
    expect(wrapper.find('a[href="/api/betalingen/overzicht.xlsx?weergave=open"]').exists()).toBe(true);
    await expectNoAxeViolations(wrapper);
  });

  it('switches the view and keeps the Excel link in step', async () => {
    api.listPayments.mockResolvedValue(examplePage);
    const { wrapper } = await mountView();
    await button(wrapper, 'Te laat')?.trigger('click');
    await flushPromises();
    expect(api.listPayments).toHaveBeenLastCalledWith({ view: 'te-laat', trip: '', page: 1 });
    expect(wrapper.find('a[href="/api/betalingen/overzicht.xlsx?weergave=te-laat"]').exists()).toBe(true);
  });

  it('warns when the list was cut and shows late bookings', async () => {
    const late = structuredClone(examplePage);
    late.truncated = true;
    const first = late.items[0];
    if (first) first.summary.overdue = 'aanbetaling';
    api.listPayments.mockResolvedValue(late);
    const { wrapper } = await mountView();
    expect(wrapper.text()).toContain('Er zijn meer aanmeldingen dan hier staan');
    expect(wrapper.text()).toContain('aanbetaling te laat');
  });

  it('opens the payments of a booking in the panel and comes back', async () => {
    api.listPayments.mockResolvedValue(examplePage);
    api.getBookingPayments.mockResolvedValue(detail());
    const { wrapper, router } = await mountView();
    await wrapper.findAll('tbody tr')[0]?.trigger('click');
    await flushPromises();
    expect(router.currentRoute.value.path).toBe(`/app/betalingen/${BOOKING_ID}`);
    expect(wrapper.text()).toContain('Ontvangen betalingen');

    wrapper.findComponent(PaymentPanel).vm.$emit('close');
    await flushPromises();
    expect(router.currentRoute.value.path).toBe('/app/betalingen');
  });
});

describe('PaymentPanel', () => {
  afterEach(() => {
    vi.resetAllMocks();
    document.body.innerHTML = '';
  });

  it('shows the pay link and the online attempts, and hides the section when online paying never was used', async () => {
    api.getBookingPayments.mockResolvedValue(detail());
    const on = await mountPanel();
    expect(on.text()).toContain('Online betalen');
    expect(on.find('.payment-online__link a').attributes('href')).toBe(example.online.pay_link);
    expect(on.text()).toContain('Betaald');
    await expectNoAxeViolations(on);
    on.unmount();

    api.getBookingPayments.mockResolvedValue(detail({ online: { enabled: false, pay_link: '', payments: [] } }));
    const off = await mountPanel();
    expect(off.text()).not.toContain('Online betalen');
  });

  it('says there is no link when online paying was switched off but attempts exist', async () => {
    api.getBookingPayments.mockResolvedValue(detail({ online: { ...example.online, enabled: false, pay_link: '' } }));
    const wrapper = await mountPanel();
    expect(wrapper.text()).toContain('Online betalen staat uit');
  });

  it('sends a reminder and shows the new history; without a mail server the button is off', async () => {
    api.getBookingPayments.mockResolvedValue(detail());
    api.sendPaymentReminder.mockResolvedValue(
      detail({
        reminders: {
          can_send: true,
          items: example.reminders.items.map((item) => ({ ...item, trigger: 'automatisch' as const })),
        },
      }),
    );
    const wrapper = await mountPanel();
    expect(wrapper.text()).toContain('Herinneringen');
    expect(wrapper.text()).toContain('door Marit Boekhouding');
    await button(wrapper, 'Herinnering sturen')?.trigger('click');
    await flushPromises();
    expect(api.sendPaymentReminder).toHaveBeenCalledWith(BOOKING_ID);
    expect(wrapper.text()).toContain('automatisch');
    await expectNoAxeViolations(wrapper);
    wrapper.unmount();

    api.getBookingPayments.mockResolvedValue(detail({ reminders: { can_send: false, items: [] } }));
    const off = await mountPanel();
    expect(off.text()).toContain('Er is geen mailserver ingesteld');
    expect(button(off, 'Herinnering sturen')?.attributes('disabled')).toBeDefined();
  });

  it('shows the position, the amounts and the payments and passes axe', async () => {
    api.getBookingPayments.mockResolvedValue(
      detail({ status_warning: 'De aanmelding staat op betaald, maar er staat nog een bedrag open.' }),
    );
    const wrapper = await mountPanel();
    expect(wrapper.text()).toContain('€ 1.315,00');
    expect(wrapper.text()).toContain('Eerste termijn');
    expect(wrapper.text()).toContain('Weggehaalde bedragen (1)');
    expect(wrapper.text()).toContain('staat op betaald');
    await expectNoAxeViolations(wrapper);
  });

  it('registers a payment with the version on screen', async () => {
    api.getBookingPayments.mockResolvedValue(detail());
    api.registerPayment.mockResolvedValue(detail({ version: 'nieuw' }));
    const wrapper = await mountPanel();

    const form = wrapper.find('form[aria-label="Betaling registreren"]');
    const amount = form.find('input[inputmode="decimal"]');
    await amount.setValue('270,00');
    await amount.trigger('blur');
    await form.trigger('submit');
    await flushPromises();
    expect(api.registerPayment).toHaveBeenCalledWith(
      BOOKING_ID,
      expect.objectContaining({ amount_cents: 27000, method: 'bank' }),
      example.version,
    );
    expect(wrapper.emitted('changed')).toHaveLength(1);
  });

  it('does not send a payment without an amount', async () => {
    api.getBookingPayments.mockResolvedValue(detail());
    const wrapper = await mountPanel();
    await wrapper.find('form[aria-label="Betaling registreren"]').trigger('submit');
    await flushPromises();
    expect(api.registerPayment).not.toHaveBeenCalled();
    expect(wrapper.text()).toContain('Vul een bedrag in');
  });

  it('clears the message of one form when another action starts', async () => {
    api.getBookingPayments.mockResolvedValue(detail());
    api.sendPaymentReminder.mockResolvedValue(detail());
    const wrapper = await mountPanel();
    await wrapper.find('form[aria-label="Betaling registreren"]').trigger('submit');
    await flushPromises();
    expect(wrapper.text()).toContain('Vul een bedrag in');
    await wrapper.find('form[aria-label="Bedrag toevoegen"]').trigger('submit');
    await flushPromises();
    expect(wrapper.text()).toContain('bijvoorbeeld 50,00');
    expect(wrapper.text()).not.toContain('bijvoorbeeld 250,00');
  });

  it('tells an unknown trip price apart from a trip without a deposit', async () => {
    const unknown = { ...example.summary, priced: false, deposit_required_cents: 0, deposit_open_cents: 0 };
    api.getBookingPayments.mockResolvedValueOnce(detail({ summary: unknown }));
    const first = await mountPanel();
    expect(first.text()).toContain('met de omschrijving Reissom');
    expect(first.text()).not.toContain('Restant uiterlijk');
    api.getBookingPayments.mockResolvedValueOnce(detail({ summary: { ...unknown, priced: true } }));
    expect((await mountPanel()).text()).toContain('Geen aanbetaling; de betaalpagina vraagt');

    // Cancelled, and office took the price away: nothing to add again.
    const booking = { ...example.booking, status: 'geannuleerd' as const };
    api.getBookingPayments.mockResolvedValueOnce(detail({ booking, summary: unknown }));
    const cancelled = (await mountPanel()).text();
    expect(cancelled).not.toContain('omschrijving Reissom');
    expect(cancelled).not.toContain('Aanbetaling');

    // Cancelled with only the cancellation costs left: the pay page asks nothing, so the panel does not say it does.
    api.getBookingPayments.mockResolvedValueOnce(detail({ booking, summary: { ...unknown, priced: true } }));
    const withCosts = (await mountPanel()).text();
    expect(withCosts).not.toContain('de betaalpagina vraagt');
    expect(withCosts).not.toContain('Restant uiterlijk');
  });

  it('loads the new position after a conflict', async () => {
    api.getBookingPayments.mockResolvedValueOnce(detail()).mockResolvedValueOnce(detail({ version: 'nieuw' }));
    api.registerPayment.mockRejectedValue(
      new ApiError(409, 'De betalingen van deze aanmelding zijn intussen gewijzigd.'),
    );
    const wrapper = await mountPanel();
    const form = wrapper.find('form[aria-label="Betaling registreren"]');
    const amount = form.find('input[inputmode="decimal"]');
    await amount.setValue('10');
    await amount.trigger('blur');
    await form.trigger('submit');
    await flushPromises();
    expect(wrapper.text()).toContain('intussen gewijzigd');
    expect(api.getBookingPayments).toHaveBeenCalledTimes(2);
    expect(wrapper.emitted('changed')).toBeUndefined();
  });

  it('adds an amount and removes one after confirming', async () => {
    api.getBookingPayments.mockResolvedValue(detail());
    api.addCharge.mockResolvedValue(detail());
    api.removeCharge.mockResolvedValue(detail());
    const wrapper = await mountPanel();

    const form = wrapper.find('form[aria-label="Bedrag toevoegen"]');
    const amount = form.find('input[inputmode="decimal"]');
    await amount.setValue('50');
    await amount.trigger('blur');
    await form.trigger('submit');
    await flushPromises();
    expect(api.addCharge).toHaveBeenCalledWith(
      BOOKING_ID,
      { kind: 'korting', amount_cents: 5000, description: '' },
      example.version,
    );

    await button(wrapper, 'Weghalen')?.trigger('click');
    await flushPromises();
    const confirm = wrapper.findAll('dialog button').find((candidate) => candidate.text() === 'Weghalen');
    await confirm?.trigger('click');
    await flushPromises();
    const first = example.charges[0];
    expect(api.removeCharge).toHaveBeenCalledWith(BOOKING_ID, first?.id, example.version);
  });

  it('shows an error when the booking cannot be loaded', async () => {
    api.getBookingPayments.mockRejectedValueOnce(new ApiError(404, 'Niet gevonden')).mockResolvedValueOnce(detail());
    const wrapper = await mountPanel();
    expect(wrapper.text()).toContain('Niet gevonden');
    await button(wrapper, 'Opnieuw')?.trigger('click');
    await flushPromises();
    expect(wrapper.text()).toContain('Voorbeeld Deelnemer');
  });
});
