import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import { ApiError } from '@/api/errors';
import type { PayPage } from '@/api/pay';
import { expectNoAxeViolations } from '@/components/__tests__/axe';
import PayView from '../PayView.vue';

const getPayPage = vi.hoisted(() => vi.fn());
const getPayStatus = vi.hoisted(() => vi.fn());
const startOnlinePayment = vi.hoisted(() => vi.fn());
vi.mock('@/api/pay', () => ({ getPayPage, getPayStatus, startOnlinePayment }));

const page: PayPage = {
  reference: 'AV-1234',
  trip_title: 'Noorwegen',
  departure_date: '2027-07-10',
  kind: 'aanbetaling',
  kind_label: 'aanbetaling',
  amount_cents: 25000,
  due_on: '2027-01-15',
  can_pay: true,
  message: '',
};

async function mountView(path: string): Promise<ReturnType<typeof mount>> {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/betalen/:link', component: PayView },
      { path: '/betalen/:link/klaar', component: PayView, props: { returned: true } },
    ],
  });
  await router.push(path);
  await router.isReady();
  const wrapper = mount({ template: '<RouterView />' }, { global: { plugins: [router] }, attachTo: document.body });
  await flushPromises();
  return wrapper;
}

describe('PayView', () => {
  afterEach(() => {
    vi.resetAllMocks();
    document.body.innerHTML = '';
  });

  it('shows the open term and starts the payment at the checkout address', async () => {
    getPayPage.mockResolvedValueOnce(page);
    startOnlinePayment.mockResolvedValueOnce('https://www.mollie.com/checkout/x');
    const assign = vi.fn();
    vi.stubGlobal('location', { assign });
    const wrapper = await mountView('/betalen/abc.def');
    await expectNoAxeViolations(wrapper);

    expect(getPayPage).toHaveBeenCalledWith('abc.def');
    expect(wrapper.text()).toContain('AV-1234');
    expect(wrapper.text()).toContain('€ 250,00');
    await wrapper.get('button').trigger('click');
    await flushPromises();

    expect(startOnlinePayment).toHaveBeenCalledWith('abc.def');
    expect(assign).toHaveBeenCalledWith('https://www.mollie.com/checkout/x');
    vi.unstubAllGlobals();
  });

  it('shows the reason instead of a button when paying is not possible', async () => {
    getPayPage.mockResolvedValueOnce({ ...page, kind: '', can_pay: false, message: 'Er staat niets meer open.' });
    const wrapper = await mountView('/betalen/abc.def');

    expect(wrapper.text()).toContain('Er staat niets meer open.');
    expect(wrapper.find('button').exists()).toBe(false);
  });

  it('shows the message of a wrong link', async () => {
    getPayPage.mockRejectedValueOnce(new ApiError(404, 'Deze betaallink klopt niet.'));
    const wrapper = await mountView('/betalen/fout');

    expect(wrapper.text()).toContain('Deze betaallink klopt niet.');
    expect(wrapper.find('button').exists()).toBe(false);
  });

  it('does not promise a payment that never started', async () => {
    getPayPage.mockResolvedValue(page);
    getPayStatus.mockResolvedValue({ state: 'open', label: 'Open', retry: true });
    const wrapper = await mountView('/betalen/abc.def/klaar');

    expect(wrapper.text()).not.toContain('je betaling is ontvangen');
    expect(wrapper.get('button').text()).toContain('Betalen met iDEAL');
  });

  it('thanks the visitor after a paid return and offers a retry after a failed one', async () => {
    getPayPage.mockResolvedValue({ ...page, can_pay: false });
    getPayStatus.mockResolvedValueOnce({ state: 'paid', label: 'Betaald', retry: false });
    const paidWrapper = await mountView('/betalen/abc.def/klaar');
    expect(paidWrapper.text()).toContain('je betaling is ontvangen');
    expect(paidWrapper.find('button').exists()).toBe(false);
    document.body.innerHTML = '';

    getPayPage.mockResolvedValue(page);
    getPayStatus.mockResolvedValueOnce({ state: 'canceled', label: 'Afgebroken', retry: true });
    const retryWrapper = await mountView('/betalen/abc.def/klaar');
    expect(retryWrapper.text()).toContain('niet gelukt (Afgebroken)');
    expect(retryWrapper.get('button').text()).toContain('Betalen met iDEAL');
  });
});
