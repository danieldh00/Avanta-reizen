import type * as MonitoringApi from '@/api/monitoring';
import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { ApiError } from '@/api/errors';
import { expectNoAxeViolations } from '@/components/__tests__/axe';
import SystemView from '../SystemView.vue';

const api = vi.hoisted(() => ({ getSystem: vi.fn(), runChecks: vi.fn(), sendTestAlert: vi.fn() }));
vi.mock('@/api/monitoring', async (original) => ({ ...(await original<typeof MonitoringApi>()), ...api }));

const ROUND = {
  checked_at: '2026-12-12T09:00:00+01:00',
  outdated: false,
  checks: [
    { key: 'queue', label: 'Wachtrij', state: 'ok', message: 'Geen mislukte taken.' },
    { key: 'mail', label: 'E-mail', state: 'error', message: 'Geen mailserver ingesteld.' },
    { key: 'disk', label: 'Schijfruimte', state: 'warn', message: 'Nog 12% vrij.' },
    { key: 'retention', label: 'Bewaartermijnen', state: 'uit', message: 'Opschonen staat uit.' },
  ],
};
const OPEN = {
  id: '0b5e8f1c-3c3a-4f7e-9a51-2c9d6f0e4b11',
  check: 'E-mail',
  severity: 'error',
  message: 'Geen mailserver ingesteld.',
  opened_at: '2026-12-12T08:00:00+01:00',
  closed_at: null,
};
const CLOSED = {
  ...OPEN,
  id: '1c6f9e2d-4d4b-4a8f-8b62-3d0e7f1a5c22',
  check: 'Schijfruimte',
  severity: 'warn',
  message: 'Nog 8% vrij.',
  closed_at: '2026-12-12T08:30:00+01:00',
};
const SYSTEM = {
  version: '1.0.0',
  environment: 'testing',
  php: '8.5.0',
  laravel: '13.0.0',
  database: '17.2',
  last_migration: '0017_create_app_logs_and_monitor_incidents_tables',
  monitoring: ROUND,
  incidents: { open: [OPEN], closed: [CLOSED] },
};

async function mountView(): Promise<ReturnType<typeof mount>> {
  const wrapper = mount(SystemView, { attachTo: document.body });
  await flushPromises();
  return wrapper;
}

function button(wrapper: ReturnType<typeof mount>, text: string): Promise<void> | undefined {
  return wrapper
    .findAll('button')
    .find((candidate) => candidate.text() === text)
    ?.trigger('click');
}

describe('SystemView', () => {
  afterEach(() => {
    vi.resetAllMocks();
    document.body.innerHTML = '';
  });

  it('shows the checks with their state, the incidents and the software', async () => {
    api.getSystem.mockResolvedValueOnce(SYSTEM);
    const wrapper = await mountView();

    expect(wrapper.text()).toContain('Laatste controle');
    for (const state of ['In orde', 'Probleem', 'Waarschuwing', 'Uit', 'Opgelost']) {
      expect(wrapper.text()).toContain(state);
    }
    expect(wrapper.text()).toContain('Geen mailserver ingesteld.');
    expect(wrapper.text()).toContain('Sinds');
    expect(wrapper.text()).toContain('Nog 8% vrij.');
    expect(wrapper.text()).toContain('0017_create_app_logs_and_monitor_incidents_tables');
    await expectNoAxeViolations(wrapper);
  });

  it('warns that the monitoring stands still and links to the screens of the old app', async () => {
    api.getSystem.mockResolvedValueOnce({ ...SYSTEM, monitoring: { ...ROUND, outdated: true } });
    const wrapper = await mountView();

    expect(wrapper.find('[role="alert"]').text()).toContain('De bewaking staat stil');
    expect(wrapper.find('a[href="/app/beheer/updates/"]').exists()).toBe(true);
    await expectNoAxeViolations(wrapper);
  });

  it('sends a test alert and shows the outcome per channel or why it failed', async () => {
    api.getSystem.mockResolvedValueOnce(SYSTEM);
    api.sendTestAlert
      .mockResolvedValueOnce('Testmelding: mail gelukt, webhook niet ingesteld, heartbeat niet ingesteld.')
      .mockRejectedValueOnce(new ApiError(422, 'Testmelding: mail mislukt.'));
    const wrapper = await mountView();
    expect(wrapper.text()).not.toContain('De bewaking staat stil');

    await button(wrapper, 'Testmelding');
    await flushPromises();
    expect(wrapper.text()).toContain('mail gelukt');

    await button(wrapper, 'Testmelding');
    await flushPromises();
    expect(wrapper.find('[role="alert"]').text()).toBe('Testmelding: mail mislukt.');
    expect(wrapper.text()).not.toContain('mail gelukt');
  });

  it('says when nothing was checked yet and nothing is open', async () => {
    api.getSystem.mockResolvedValueOnce({
      ...SYSTEM,
      version: null,
      database: null,
      last_migration: null,
      monitoring: null,
      incidents: { open: [], closed: [] },
    });
    const wrapper = await mountView();

    expect(wrapper.text()).toContain('Nog niet gecontroleerd');
    expect(wrapper.text()).toContain('Nog geen controle gedaan');
    expect(wrapper.text()).toContain('Geen open meldingen.');
    expect(wrapper.text()).toContain('Nog geen opgeloste meldingen.');
  });

  it('runs a round now and shows the new result', async () => {
    api.getSystem.mockResolvedValueOnce(SYSTEM);
    api.runChecks.mockResolvedValueOnce({
      monitoring: {
        ...ROUND,
        checks: [{ key: 'mail', label: 'E-mail', state: 'ok', message: 'Mailserver ingesteld.' }],
      },
      incidents: { open: [], closed: [CLOSED] },
    });
    const wrapper = await mountView();

    await button(wrapper, 'Nu controleren');
    await flushPromises();

    expect(api.runChecks).toHaveBeenCalledOnce();
    expect(wrapper.text()).toContain('Mailserver ingesteld.');
    expect(wrapper.text()).toContain('Geen open meldingen.');
  });

  it('shows a failed round and a load error with a retry', async () => {
    api.getSystem.mockRejectedValueOnce(new Error('kapot')).mockResolvedValueOnce(SYSTEM);
    api.runChecks.mockRejectedValueOnce(new Error('te vaak'));
    const wrapper = await mountView();

    await wrapper
      .findAll('button')
      .find((candidate) => candidate.text().includes('Opnieuw'))
      ?.trigger('click');
    await flushPromises();
    expect(wrapper.text()).toContain('Software');

    await button(wrapper, 'Nu controleren');
    await flushPromises();
    expect(wrapper.find('.notice--error, [role="alert"]').exists()).toBe(true);
  });
});
