import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import { ApiValidationError } from '@/api/errors';
import { expectNoAxeViolations } from '@/components/__tests__/axe';
import ForgotPasswordView from '../ForgotPasswordView.vue';

const requestPasswordReset = vi.hoisted(() => vi.fn());
vi.mock('@/api/account', () => ({ requestPasswordReset }));

async function mountView(): Promise<ReturnType<typeof mount>> {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/wachtwoord-vergeten', component: ForgotPasswordView },
      { path: '/inloggen', name: 'login', component: { template: '<p />' } },
    ],
  });
  await router.push('/wachtwoord-vergeten');
  await router.isReady();
  return mount({ template: '<RouterView />' }, { global: { plugins: [router] }, attachTo: document.body });
}

describe('ForgotPasswordView', () => {
  afterEach(() => {
    vi.resetAllMocks();
    document.body.innerHTML = '';
  });

  it('sends the address and shows the same answer for every address', async () => {
    requestPasswordReset.mockResolvedValueOnce('Als dit adres bij ons bekend is, ontvang je een e-mail.');
    const wrapper = await mountView();
    await expectNoAxeViolations(wrapper);

    await wrapper.get('input[type="email"]').setValue('kim@example.com');
    await wrapper.get('form').trigger('submit');
    await flushPromises();

    expect(requestPasswordReset).toHaveBeenCalledWith('kim@example.com');
    expect(wrapper.text()).toContain('Als dit adres bij ons bekend is');
    expect(wrapper.find('form').exists()).toBe(false);
    expect(wrapper.get('a').attributes('href')).toBe('/inloggen');
  });

  it('shows a field error and a general error', async () => {
    requestPasswordReset
      .mockRejectedValueOnce(new ApiValidationError('Ongeldig.', { email: ['E-mailadres is verplicht.'] }))
      .mockRejectedValueOnce(new Error('offline'));
    const wrapper = await mountView();

    await wrapper.get('form').trigger('submit');
    await flushPromises();
    expect(wrapper.text()).toContain('E-mailadres is verplicht.');

    await wrapper.get('form').trigger('submit');
    await flushPromises();
    expect(wrapper.text()).toContain('Er ging iets mis');
  });
});
