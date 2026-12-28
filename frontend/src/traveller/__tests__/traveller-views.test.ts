import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import { expectNoAxeViolations } from '@/components/__tests__/axe';
import { ApiError, ApiValidationError } from '@/api/errors';
import { travellerRoutes } from '../routes';
import { clearTraveller, takeTokenFromHash, useTraveller } from '../session';

const api = vi.hoisted(() => ({
  getTravellerMe: vi.fn(),
  registerTraveller: vi.fn(),
  confirmTraveller: vi.fn(),
  loginTraveller: vi.fn(),
  logoutTraveller: vi.fn(),
  forgotTravellerPassword: vi.fn(),
  resetTravellerPassword: vi.fn(),
  requestTravellerCode: vi.fn(),
  checkTravellerCode: vi.fn(),
  changeTravellerPassword: vi.fn(),
  listTravellerTrips: vi.fn(),
  onTravellerUnauthorized: vi.fn(),
  travellerExportUrl: '/api/reiziger/gegevens.xlsx',
}));
vi.mock('@/api/traveller', () => api);

const me = { email: 'kim@example.com', created_at: '2026-12-01T10:00:00Z', step_up_until: null };

async function open(path: string): Promise<ReturnType<typeof mount>> {
  const router = createRouter({ history: createMemoryHistory(), routes: travellerRoutes });
  await router.push(path);
  await router.isReady();
  return mount({ template: '<RouterView />' }, { global: { plugins: [router] }, attachTo: document.body });
}

describe('traveller account screens', () => {
  beforeEach(() => {
    clearTraveller();
    api.getTravellerMe.mockResolvedValue(null);
  });
  afterEach(() => {
    vi.resetAllMocks();
    document.body.innerHTML = '';
    window.history.replaceState(null, '', '/');
  });

  it('sends a visitor without session from a private screen to the login screen', async () => {
    const wrapper = await open('/account/reizen');
    expect(wrapper.text()).toContain('Inloggen');
    await expectNoAxeViolations(wrapper);
  });

  it('logs in and lands on Mijn reizen', async () => {
    api.loginTraveller.mockResolvedValueOnce('ok');
    api.listTravellerTrips.mockResolvedValue({ items: [] });
    const wrapper = await open('/account/inloggen');
    api.getTravellerMe.mockResolvedValue(me);
    await wrapper.get('input[type="email"]').setValue('kim@example.com');
    await wrapper.get('input[type="password"]').setValue('een-lang-wachtwoord');
    await wrapper.get('form').trigger('submit');
    await flushPromises();
    expect(api.loginTraveller).toHaveBeenCalledWith({ email: 'kim@example.com', password: 'een-lang-wachtwoord' });
    await vi.waitFor(() => {
      expect(wrapper.text()).toContain('geen aanmeldingen');
    });
  });

  it('shows a field error on a wrong login', async () => {
    api.loginTraveller.mockRejectedValueOnce(new ApiValidationError('Fout', { email: ['Onjuiste gegevens.'] }));
    const wrapper = await open('/account/inloggen');
    await wrapper.get('form').trigger('submit');
    await flushPromises();
    expect(wrapper.text()).toContain('Onjuiste gegevens.');
  });

  it('registers and shows the same answer', async () => {
    api.registerTraveller.mockResolvedValueOnce('Controleer je e-mail.');
    const wrapper = await open('/account/registreren');
    await expectNoAxeViolations(wrapper);
    await wrapper.get('input[type="email"]').setValue('kim@example.com');
    const passwords = wrapper.findAll('input[type="password"]');
    await passwords.at(0)?.setValue('een-lang-wachtwoord');
    await passwords.at(1)?.setValue('een-lang-wachtwoord');
    await wrapper.get('form').trigger('submit');
    await flushPromises();
    expect(wrapper.text()).toContain('Controleer je e-mail.');
    expect(wrapper.find('form').exists()).toBe(false);
  });

  it('takes the confirm token from the address and strips it', () => {
    window.history.replaceState(null, '', '/account/bevestigen#abc123');
    expect(takeTokenFromHash()).toBe('abc123');
    expect(window.location.hash).toBe('');
    expect(takeTokenFromHash()).toBe('');
  });

  it('confirms with the token and the password', async () => {
    api.confirmTraveller.mockResolvedValueOnce('ok');
    api.listTravellerTrips.mockResolvedValue({ items: [] });
    window.history.replaceState(null, '', '/account/bevestigen#tok');
    const wrapper = await open('/account/bevestigen');
    api.getTravellerMe.mockResolvedValue(me);
    await wrapper.get('input[type="password"]').setValue('een-lang-wachtwoord');
    await wrapper.get('form').trigger('submit');
    await flushPromises();
    expect(api.confirmTraveller).toHaveBeenCalledWith({ token: 'tok', password: 'een-lang-wachtwoord' });
    expect(wrapper.text()).toContain('Mijn reizen');
  });

  it('warns when the confirm link has no token', async () => {
    const wrapper = await open('/account/bevestigen');
    expect(wrapper.text()).toContain('niet volledig');
  });

  it('asks for a reset link', async () => {
    api.forgotTravellerPassword.mockResolvedValueOnce('Als dit adres bekend is…');
    const wrapper = await open('/account/wachtwoord-vergeten');
    await wrapper.get('input[type="email"]').setValue('kim@example.com');
    await wrapper.get('form').trigger('submit');
    await flushPromises();
    expect(api.forgotTravellerPassword).toHaveBeenCalledWith('kim@example.com');
    expect(wrapper.text()).toContain('Als dit adres bekend is');
  });

  it('resets the password with the token', async () => {
    api.resetTravellerPassword.mockResolvedValueOnce('Wachtwoord opgeslagen.');
    window.history.replaceState(null, '', '/account/wachtwoord-herstellen#tok');
    const wrapper = await open('/account/wachtwoord-herstellen');
    const passwords = wrapper.findAll('input[type="password"]');
    await passwords.at(0)?.setValue('een-lang-wachtwoord');
    await passwords.at(1)?.setValue('een-lang-wachtwoord');
    await wrapper.get('form').trigger('submit');
    await flushPromises();
    expect(api.resetTravellerPassword).toHaveBeenCalledWith({
      token: 'tok',
      password: 'een-lang-wachtwoord',
      password_confirmation: 'een-lang-wachtwoord',
    });
    expect(wrapper.text()).toContain('Wachtwoord opgeslagen.');
  });

  it('lists the trips of the traveller', async () => {
    api.getTravellerMe.mockResolvedValue(me);
    api.listTravellerTrips.mockResolvedValue({
      items: [
        {
          reference: 'AV-1',
          trip_title: 'Noorwegen',
          trip_code: null,
          trip_path: '/reis/noorwegen/',
          departure_date: '2027-07-01',
          status: 'bevestigd',
          status_label: 'Bevestigd',
          payment: 'Betaald',
          payment_choice: 'volledig',
          price_cents: 85000,
          total_cents: 90000,
          paid_cents: 20000,
          balance_cents: 70000,
          booked_at: '2026-12-01T10:00:00Z',
        },
      ],
    });
    const wrapper = await open('/account/reizen');
    await flushPromises();
    expect(wrapper.text()).toContain('Noorwegen');
    expect(wrapper.text()).toContain('AV-1');
    expect(wrapper.text().replace(/\s+/g, ' ')).toMatch(/Totaal € 900,00 · betaald € 200,00 · nog te betalen € 700,00/);
    expect(wrapper.find('a[href="/reis/noorwegen/"]').exists()).toBe(true);
    await expectNoAxeViolations(wrapper);
  });

  it('shows an error with retry when the trips fail', async () => {
    api.getTravellerMe.mockResolvedValue(me);
    api.listTravellerTrips.mockRejectedValueOnce(new Error('offline'));
    const wrapper = await open('/account/reizen');
    await flushPromises();
    expect(wrapper.text()).toContain('Opnieuw proberen');
  });

  it('opens sensitive actions with the code and then offers export and password change', async () => {
    api.getTravellerMe.mockResolvedValue(me);
    api.requestTravellerCode.mockResolvedValueOnce('Code verstuurd.');
    api.checkTravellerCode.mockResolvedValueOnce('later');
    const wrapper = await open('/account/gegevens');
    await flushPromises();
    expect(wrapper.text()).toContain('kim@example.com');
    expect(wrapper.find('a[download]').exists()).toBe(false);
    await wrapper.get('main button').trigger('click');
    await flushPromises();
    expect(wrapper.text()).toContain('Code verstuurd.');
    api.getTravellerMe.mockResolvedValue({ ...me, step_up_until: new Date(Date.now() + 600000).toISOString() });
    await wrapper.get('input').setValue('123456');
    await wrapper.get('form').trigger('submit');
    await flushPromises();
    expect(api.checkTravellerCode).toHaveBeenCalledWith('123456');
    expect(wrapper.get('a[download]').attributes('href')).toBe('/api/reiziger/gegevens.xlsx');
    expect(wrapper.text()).toContain('Wachtwoord wijzigen');
  });

  it('changes the password when the sensitive actions are open', async () => {
    api.getTravellerMe.mockResolvedValue({ ...me, step_up_until: new Date(Date.now() + 600000).toISOString() });
    api.changeTravellerPassword.mockResolvedValueOnce('Gewijzigd.');
    const wrapper = await open('/account/gegevens');
    await flushPromises();
    const inputs = wrapper.findAll('input[type="password"]');
    const current = 'o'.repeat(14);
    const next = 'n'.repeat(14);
    await inputs.at(0)?.setValue(current);
    await inputs.at(1)?.setValue(next);
    await inputs.at(2)?.setValue(next);
    await wrapper.get('form').trigger('submit');
    await flushPromises();
    expect(api.changeTravellerPassword).toHaveBeenCalledWith({
      current_password: current,
      password: next,
      password_confirmation: next,
    });
    expect(wrapper.text()).toContain('Gewijzigd.');
  });

  it('asks a new code when the time is up and keeps what was typed', async () => {
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout', 'Date'] });
    try {
      api.getTravellerMe.mockResolvedValue({ ...me, step_up_until: new Date(Date.now() + 60000).toISOString() });
      const wrapper = await open('/account/gegevens');
      await flushPromises();
      expect(wrapper.find('a[download]').exists()).toBe(true);
      await vi.advanceTimersByTimeAsync(60001);
      expect(wrapper.find('a[download]').exists()).toBe(false);
      expect(wrapper.text()).toContain('De tijd is verlopen');
    } finally {
      vi.useRealTimers();
    }
  });

  it('goes back to the code when the server closed the actions, without losing the form', async () => {
    const later = new Date(Date.now() + 600000).toISOString();
    api.getTravellerMe.mockResolvedValueOnce({ ...me, step_up_until: later }).mockResolvedValueOnce(me);
    api.changeTravellerPassword.mockRejectedValueOnce(new ApiError(403, 'Bevestig eerst met de code.'));
    api.requestTravellerCode.mockResolvedValueOnce('Code verstuurd.');
    api.checkTravellerCode.mockResolvedValueOnce(later);
    const wrapper = await open('/account/gegevens');
    await flushPromises();
    await wrapper.findAll('input[type="password"]').at(0)?.setValue('o'.repeat(14));
    await wrapper.get('form').trigger('submit');
    await flushPromises();
    expect(wrapper.text()).toContain('De tijd is verlopen');

    await wrapper.get('main button').trigger('click');
    await flushPromises();
    api.getTravellerMe.mockResolvedValue({ ...me, step_up_until: later });
    await wrapper.get('form').trigger('submit');
    await flushPromises();
    expect(wrapper.findAll<HTMLInputElement>('input[type="password"]').at(0)?.element.value).toBe('o'.repeat(14));
  });

  it('goes to the login screen when the session ended and back to the page after it', async () => {
    api.getTravellerMe.mockResolvedValue(me);
    api.loginTraveller.mockResolvedValueOnce('ok');
    const wrapper = await open('/account/gegevens');
    await flushPromises();
    const ended = api.onTravellerUnauthorized.mock.calls[0]?.[0] as () => void;
    api.getTravellerMe.mockResolvedValue(null);
    ended();
    await vi.waitFor(() => {
      expect(wrapper.text()).toContain('Je sessie is verlopen');
    });
    api.getTravellerMe.mockResolvedValue(me);
    await wrapper.get('form').trigger('submit');
    await vi.waitFor(() => {
      expect(wrapper.text()).toContain('Gevoelige acties openen');
    });
  });

  it('logs out and returns to the login screen', async () => {
    api.getTravellerMe.mockResolvedValue(me);
    api.listTravellerTrips.mockResolvedValue({ items: [] });
    api.logoutTraveller.mockImplementationOnce(() => {
      api.getTravellerMe.mockResolvedValue(null);
      return Promise.resolve('ok');
    });
    const wrapper = await open('/account/reizen');
    await flushPromises();
    expect(useTraveller().value?.email).toBe('kim@example.com');
    await wrapper.get('nav button').trigger('click');
    await flushPromises();
    expect(api.logoutTraveller).toHaveBeenCalled();
    expect(useTraveller().value).toBeNull();
    expect(wrapper.text()).toContain('Inloggen');
  });
});
