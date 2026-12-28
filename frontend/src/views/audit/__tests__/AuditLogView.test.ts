import type * as AuditApi from '@/api/audit';
import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { DateInput, INCOMPLETE_DATE } from '@/components';
import AuditLogView from '../AuditLogView.vue';

const api = vi.hoisted(() => ({ listAudit: vi.fn(), auditChoices: vi.fn() }));
vi.mock('@/api/audit', async (original) => ({ ...(await original<typeof AuditApi>()), ...api }));

const BLOCKED = {
  id: '0b5e8f1c-3c3a-4f7e-9a51-2c9d6f0e4b11',
  occurred_at: '2026-12-01T10:00:00+00:00',
  action: 'user.blocked',
  action_label: 'Gebruiker geblokkeerd',
  actor_id: '1c6f9e2d-4d4b-4a8f-8b62-3d0e7f1a5c22',
  actor_name: 'Anna Beheer',
  subject_type: 'App\\Domains\\Identity\\User',
  subject_label: 'Gebruiker',
  subject_id: '2d7a0f3e-5e5c-4b9a-9c73-4e1f8a2b6d33',
  ip: '192.168.1.0',
  details: 'reason: test',
};
const FAILED = {
  ...BLOCKED,
  id: '3e8b1a4f-6f6d-4cab-8d84-5f2a9b3c7e44',
  action: 'auth.failed',
  action_label: 'Inloggen mislukt',
  actor_id: null,
  actor_name: null,
  subject_type: null,
  subject_label: null,
  subject_id: null,
  ip: null,
  details: '',
};
const ERASED = { ...FAILED, id: '4f9c2b5a-7a7e-4dbc-9e95-6a3b0c4d8f55', actor_id: BLOCKED.subject_id };

const page = (items: unknown[], total = items.length) => ({ items, page: 1, pages: 1, page_size: 50, total });

async function mountView(): Promise<ReturnType<typeof mount>> {
  const wrapper = mount(AuditLogView, { attachTo: document.body });
  await flushPromises();
  return wrapper;
}

describe('AuditLogView', () => {
  beforeEach(() => {
    api.auditChoices.mockResolvedValue({
      users: [{ id: BLOCKED.actor_id, name: 'Anna Beheer' }],
      actions: [{ value: 'user.blocked', label: 'Gebruiker geblokkeerd' }],
      subjects: [{ value: BLOCKED.subject_type, label: 'Gebruiker' }],
    });
  });

  afterEach(() => {
    vi.useRealTimers();
    vi.resetAllMocks();
    document.body.innerHTML = '';
  });

  it('lists the entries with labels, names and a shortened record', async () => {
    api.listAudit.mockResolvedValueOnce(page([BLOCKED, FAILED, ERASED]));
    const wrapper = await mountView();

    expect(wrapper.text()).toContain('Gebruiker geblokkeerd');
    expect(wrapper.text()).toContain('reason: test');
    expect(wrapper.text()).toContain('Anna Beheer');
    expect(wrapper.text()).toContain('Systeem of onbekend');
    expect(wrapper.text()).toContain('Verwijderde gebruiker');
    expect(wrapper.text()).toContain('Gebruiker #2d7a0f3e…');
    expect(wrapper.find('a[download]').attributes('href')).toBe('/api/auditlog.xlsx');
  });

  it('filters on a choice from page one and updates the export link', async () => {
    api.listAudit.mockResolvedValue(page([BLOCKED]));
    const wrapper = await mountView();

    await wrapper.find('select').setValue('systeem');
    await flushPromises();

    expect(api.listAudit).toHaveBeenLastCalledWith(expect.objectContaining({ user: 'systeem' }), 1);
    expect(wrapper.find('a[download]').attributes('href')).toBe('/api/auditlog.xlsx?gebruiker=systeem');
    expect(wrapper.text()).toContain('Filters (1)');
  });

  it('does not filter on a date that is still being typed', async () => {
    api.listAudit.mockResolvedValue(page([BLOCKED]));
    const wrapper = await mountView();
    const from = wrapper.findComponent(DateInput);
    from.vm.$emit('update:modelValue', INCOMPLETE_DATE);
    await flushPromises();
    expect(api.listAudit).toHaveBeenCalledTimes(1);
    expect(wrapper.find('a[download]').attributes('href')).toBe('/api/auditlog.xlsx');

    from.vm.$emit('update:modelValue', '2026-12-01');
    await flushPromises();
    expect(api.listAudit).toHaveBeenLastCalledWith(expect.objectContaining({ from: '2026-12-01' }), 1);
    from.vm.$emit('update:modelValue', INCOMPLETE_DATE);
    await flushPromises();
    expect(api.listAudit).toHaveBeenLastCalledWith(expect.objectContaining({ from: '' }), 1);
    expect(wrapper.text()).not.toContain('Filters (1)');
  });

  it('searches after a short pause and clears all filters', async () => {
    vi.useFakeTimers();
    api.listAudit.mockResolvedValue(page([]));
    const wrapper = await mountView();

    await wrapper.find('input[type="search"]').setValue('blok');
    expect(api.listAudit).toHaveBeenCalledTimes(1);
    await vi.advanceTimersByTimeAsync(300);
    expect(api.listAudit).toHaveBeenLastCalledWith(expect.objectContaining({ search: 'blok' }), 1);
    expect(wrapper.text()).toContain('Geen regels bij deze filters');

    await wrapper
      .findAll('button')
      .find((button) => button.text() === 'Alles tonen')
      ?.trigger('click');
    await vi.advanceTimersByTimeAsync(300);
    expect(api.listAudit).toHaveBeenLastCalledWith(expect.objectContaining({ search: '' }), 1);
    expect(wrapper.text()).toContain('Nog geen regels');
  });

  it('pages through the entries', async () => {
    api.listAudit.mockResolvedValue({ ...page([BLOCKED], 120), pages: 3 });
    const wrapper = await mountView();

    await wrapper
      .findAll('.list-pagination button')
      .find((button) => button.text() === 'Pagina 2')
      ?.trigger('click');
    await flushPromises();

    expect(api.listAudit).toHaveBeenLastCalledWith(expect.anything(), 2);
  });

  it('opens the whole entry in the side panel', async () => {
    api.listAudit.mockResolvedValueOnce(page([BLOCKED]));
    const wrapper = await mountView();

    await wrapper.find('.data-list__open').trigger('click');

    const panel = wrapper.find('.side-panel');
    expect(panel.find('h2').text()).toBe('Gebruiker geblokkeerd');
    expect(panel.text()).toContain(BLOCKED.subject_id);
    expect(panel.text()).toContain('192.168.1.0');
    expect(panel.text()).toContain('user.blocked');
    await panel.find('.side-panel__close').trigger('click');
    expect(wrapper.find('.side-panel').exists()).toBe(false);
  });

  it('shows an error with a retry, and still works without the choices', async () => {
    api.auditChoices.mockReset();
    api.auditChoices.mockRejectedValueOnce(new Error('weg'));
    api.listAudit.mockRejectedValueOnce(new Error('kapot')).mockResolvedValueOnce(page([BLOCKED]));
    const wrapper = await mountView();

    const retry = wrapper.findAll('button').find((button) => button.text().includes('Opnieuw'));
    expect(retry).toBeDefined();
    await retry?.trigger('click');
    await flushPromises();
    expect(wrapper.text()).toContain('Gebruiker geblokkeerd');
  });
});
