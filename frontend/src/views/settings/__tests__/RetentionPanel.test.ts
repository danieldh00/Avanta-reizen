import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { ApiError } from '@/api/errors';
import { expectNoAxeViolations } from '@/components/__tests__/axe';
import RetentionPanel from '../RetentionPanel.vue';

const getRetention = vi.hoisted(() => vi.fn());
const runRetention = vi.hoisted(() => vi.fn());
vi.mock('@/api/retention', () => ({ getRetention, runRetention }));

const RUN = {
  id: '0b5e8f1c-3c3a-4f7e-9a51-2c9d6f0e4b11',
  trigger: 'schedule' as const,
  started_at: '2026-12-12T03:15:00+01:00',
  finished_at: '2026-12-12T03:15:02+01:00',
  failed: true,
  total: 3,
  counts: [
    { key: 'sessions', label: 'Verlopen sessies', count: 3 },
    { key: 'audit_log', label: 'Auditlog', count: 0 },
  ],
};

const OVERVIEW = {
  enabled: false,
  rules: [{ key: 'sessions', label: 'Verlopen sessies', count: 7 }],
  runs: [RUN],
};

function button(wrapper: ReturnType<typeof mount>, text: string): Promise<void> | undefined {
  return wrapper
    .findAll('button')
    .find((candidate) => candidate.text() === text)
    ?.trigger('click');
}

describe('RetentionPanel', () => {
  afterEach(() => {
    vi.resetAllMocks();
    document.body.innerHTML = '';
  });

  it('shows the preview, the switch warning and the last rounds', async () => {
    getRetention.mockResolvedValueOnce(OVERVIEW);
    const wrapper = mount(RetentionPanel, { attachTo: document.body });
    await flushPromises();

    expect(wrapper.text()).toContain('Opschonen van persoonsgegevens staat uit');
    expect(wrapper.text()).toContain('Verlopen sessies');
    expect(wrapper.text()).toContain('7');
    expect(wrapper.text()).toContain('Elke nacht');
    expect(wrapper.text()).toContain('Deels mislukt');
    expect(wrapper.text()).toContain('Verlopen sessies: 3');
    expect(wrapper.text()).not.toContain('Auditlog: 0');
    await expectNoAxeViolations(wrapper);
  });

  it('runs a round only after confirming and reloads', async () => {
    getRetention.mockResolvedValueOnce({ ...OVERVIEW, enabled: true, runs: [] });
    // Someone shortened a period meanwhile: the question names the count of this moment.
    const more = [{ key: 'bookings', label: 'Aanmeldingen', count: 137 }];
    getRetention.mockResolvedValue({ ...OVERVIEW, enabled: true, runs: [], rules: more });
    runRetention.mockResolvedValueOnce({ ...RUN, trigger: 'manual', failed: false });
    const wrapper = mount(RetentionPanel, { attachTo: document.body });
    await flushPromises();
    expect(wrapper.text()).toContain('Nog geen rondes');

    await button(wrapper, 'Nu opschonen');
    await flushPromises();
    expect(runRetention).not.toHaveBeenCalled();
    expect(wrapper.get('dialog').text()).toContain('Deze ronde ruimt 137 records op.');
    await wrapper
      .findAll('dialog button')
      .find((candidate) => candidate.text() === 'Opschonen')
      ?.trigger('click');
    await flushPromises();
    expect(runRetention).toHaveBeenCalledOnce();
    expect(getRetention).toHaveBeenCalledTimes(3);
    expect(wrapper.text()).toContain('Nog niet alles is opgeschoond');
  });

  it.each([
    { name: 'a failed round', failed: true, left: 2, shown: 'niet gelukt' },
    { name: 'nothing left', failed: false, left: 0, shown: null },
  ])('tells how a round ended: $name', async ({ failed, left, shown }) => {
    // When the panel opens, for the question, and after the round.
    getRetention.mockResolvedValueOnce({ ...OVERVIEW, enabled: true, runs: [] });
    getRetention.mockResolvedValueOnce({ ...OVERVIEW, enabled: true, runs: [] });
    getRetention.mockResolvedValueOnce({
      ...OVERVIEW,
      enabled: true,
      runs: [],
      rules: [{ key: 'sessions', label: 'Verlopen sessies', count: left }],
    });
    runRetention.mockResolvedValueOnce({ ...RUN, trigger: 'manual', failed });
    const wrapper = mount(RetentionPanel, { attachTo: document.body });
    await flushPromises();
    await button(wrapper, 'Nu opschonen');
    await wrapper
      .findAll('dialog button')
      .find((candidate) => candidate.text() === 'Opschonen')
      ?.trigger('click');
    await flushPromises();
    if (shown !== null) expect(wrapper.text()).toContain(shown);
    expect(wrapper.text()).not.toContain('Nog niet alles is opgeschoond');
  });

  it('does not warn about an earlier complete round when new records are waiting', async () => {
    const waiting = (count: number) => ({
      ...OVERVIEW,
      enabled: true,
      runs: [],
      rules: [{ key: 'sessions', label: 'Verlopen sessies', count }],
    });
    for (const count of [2, 2, 0, 5]) getRetention.mockResolvedValueOnce(waiting(count));
    runRetention.mockResolvedValueOnce({ ...RUN, trigger: 'manual', failed: false });
    const wrapper = mount(RetentionPanel, { attachTo: document.body });
    await flushPromises();
    await button(wrapper, 'Nu opschonen');
    await wrapper
      .findAll('dialog button')
      .find((candidate) => candidate.text() === 'Opschonen')
      ?.trigger('click');
    await flushPromises();
    await button(wrapper, 'Nu opschonen');
    await flushPromises();
    expect(wrapper.text()).toContain('Deze ronde ruimt 5 records op');
    expect(wrapper.text()).not.toContain('Nog niet alles is opgeschoond');
  });

  it('shows why a round could not run', async () => {
    getRetention.mockResolvedValue({ ...OVERVIEW, enabled: true });
    runRetention.mockRejectedValueOnce(new ApiError(409, 'Er loopt al een opschoonronde.'));
    const wrapper = mount(RetentionPanel, { attachTo: document.body });
    await flushPromises();
    await button(wrapper, 'Nu opschonen');
    await flushPromises();
    await wrapper
      .findAll('dialog button')
      .find((candidate) => candidate.text() === 'Opschonen')
      ?.trigger('click');
    await flushPromises();
    expect(wrapper.text()).toContain('Er loopt al een opschoonronde.');
  });

  it('offers to retry when loading fails', async () => {
    getRetention.mockRejectedValueOnce(new Error('weg'));
    getRetention.mockResolvedValueOnce(OVERVIEW);
    const wrapper = mount(RetentionPanel, { attachTo: document.body });
    await flushPromises();
    await wrapper.get('[role="alert"] button').trigger('click');
    await flushPromises();
    expect(wrapper.text()).toContain('Verlopen sessies');
  });
});
