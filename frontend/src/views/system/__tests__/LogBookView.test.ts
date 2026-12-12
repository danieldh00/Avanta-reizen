import type * as MonitoringApi from '@/api/monitoring';
import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { expectNoAxeViolations } from '@/components/__tests__/axe';
import LogBookView from '../LogBookView.vue';

const api = vi.hoisted(() => ({ getLogBook: vi.fn() }));
vi.mock('@/api/monitoring', async (original) => ({ ...(await original<typeof MonitoringApi>()), ...api }));

const WARNING = {
  id: '0b5e8f1c-3c3a-4f7e-9a51-2c9d6f0e4b11',
  logged_at: '2026-12-12T09:00:00+01:00',
  level: 'warning',
  message: 'Mail niet verstuurd: geen mailserver ingesteld',
  exception: null,
  location: null,
};
const ERROR = {
  ...WARNING,
  id: '1c6f9e2d-4d4b-4a8f-8b62-3d0e7f1a5c22',
  level: 'critical',
  message: 'Verbinding met de database verbroken',
  exception: 'PDOException',
  location: 'app/Domains/Mail/SettingsTransport.php:42',
};

const page = (data: unknown[], total = data.length) => ({ data, meta: { page: 1, per_page: 50, total } });

async function mountView(): Promise<ReturnType<typeof mount>> {
  const wrapper = mount(LogBookView, { attachTo: document.body });
  await flushPromises();
  return wrapper;
}

describe('LogBookView', () => {
  afterEach(() => {
    vi.useRealTimers();
    vi.resetAllMocks();
    document.body.innerHTML = '';
  });

  it('lists warnings and errors with their level', async () => {
    api.getLogBook.mockResolvedValueOnce(page([WARNING, ERROR]));
    const wrapper = await mountView();

    expect(api.getLogBook).toHaveBeenCalledWith({ level: 'waarschuwing', search: '' }, 1);
    expect(wrapper.text()).toContain('Mail niet verstuurd');
    expect(wrapper.text()).toContain('Waarschuwing');
    expect(wrapper.text()).toContain('Fout');
    await expectNoAxeViolations(wrapper);
  });

  it('filters on errors only and searches after a short pause', async () => {
    vi.useFakeTimers();
    api.getLogBook.mockResolvedValue(page([]));
    const wrapper = await mountView();

    await wrapper.find('select').setValue('fout');
    await flushPromises();
    expect(api.getLogBook).toHaveBeenLastCalledWith(expect.objectContaining({ level: 'fout' }), 1);
    expect(wrapper.text()).toContain('Filters (1)');

    await wrapper.find('input[type="search"]').setValue('mail');
    await vi.advanceTimersByTimeAsync(300);
    expect(api.getLogBook).toHaveBeenLastCalledWith({ level: 'fout', search: 'mail' }, 1);
    expect(wrapper.text()).toContain('Geen regels bij dit filter');
  });

  it('says when the log book is empty', async () => {
    api.getLogBook.mockResolvedValueOnce(page([]));
    const wrapper = await mountView();
    expect(wrapper.text()).toContain('Geen waarschuwingen of fouten');
  });

  it('pages through the lines', async () => {
    api.getLogBook.mockResolvedValue(page([WARNING], 120));
    const wrapper = await mountView();

    await wrapper
      .findAll('.list-pagination button')
      .find((button) => button.text() === 'Pagina 2')
      ?.trigger('click');
    await flushPromises();

    expect(api.getLogBook).toHaveBeenLastCalledWith(expect.anything(), 2);
  });

  it('opens a line in full in the side panel', async () => {
    api.getLogBook.mockResolvedValueOnce(page([ERROR]));
    const wrapper = await mountView();

    await wrapper.find('.data-list__open').trigger('click');

    const panel = wrapper.find('.side-panel');
    expect(panel.text()).toContain('PDOException');
    expect(panel.text()).toContain('SettingsTransport.php:42');
    await panel.find('.side-panel__close').trigger('click');
    expect(wrapper.find('.side-panel').exists()).toBe(false);
  });

  it('shows a load error with a retry', async () => {
    api.getLogBook.mockRejectedValueOnce(new Error('kapot')).mockResolvedValueOnce(page([WARNING]));
    const wrapper = await mountView();

    await wrapper
      .findAll('button')
      .find((button) => button.text().includes('Opnieuw'))
      ?.trigger('click');
    await flushPromises();

    expect(wrapper.text()).toContain('Mail niet verstuurd');
  });
});
