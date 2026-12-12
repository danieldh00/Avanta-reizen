import { flushPromises } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { ApiError, ApiValidationError } from '@/api/errors';
import type { NotFoundEntry, Redirect } from '@/api/redirects';
import RedirectsView from '../redirects/RedirectsView.vue';
import { button, confirmDelete, mountScreen } from './cms-helpers';

const listRedirects = vi.hoisted(() => vi.fn());
const listNotFound = vi.hoisted(() => vi.fn());
const getRedirect = vi.hoisted(() => vi.fn());
const createRedirect = vi.hoisted(() => vi.fn());
const updateRedirect = vi.hoisted(() => vi.fn());
const deleteRedirect = vi.hoisted(() => vi.fn());
const ignoreNotFound = vi.hoisted(() => vi.fn());
const showToast = vi.hoisted(() => vi.fn());
vi.mock('@/api/redirects', async (original) => ({
  ...(await original<object>()),
  listRedirects,
  listNotFound,
  getRedirect,
  createRedirect,
  updateRedirect,
  deleteRedirect,
  ignoreNotFound,
}));
vi.mock('@/components/toast', async (original) => ({ ...(await original<object>()), showToast }));

const R1 = 'a1000000-0000-4000-8000-000000000001';
const redirect: Redirect = {
  id: R1,
  from_path: '/oude-reis/',
  to_url: '/reis/nieuw/',
  status: 301,
  note: '',
  hits: 4,
  last_hit_at: '2026-12-12T08:00:00+01:00',
  updated_at: '2026-12-12T08:00:00+01:00',
};
const entry: NotFoundEntry = {
  id: 'n1',
  path: '/weg/',
  hits: 7,
  referrer_host: 'www.google.com',
  first_seen_at: '2026-12-01T08:00:00+01:00',
  last_seen_at: '2026-12-12T08:00:00+01:00',
};
const PATTERN = '/app/doorverwijzingen/:id?';
const BASE = '/app/doorverwijzingen';

describe('RedirectsView', () => {
  beforeEach(() => {
    listRedirects.mockResolvedValue({ data: [redirect], total: 1 });
    listNotFound.mockResolvedValue({ data: [entry] });
    getRedirect.mockResolvedValue(redirect);
  });
  afterEach(() => {
    vi.clearAllMocks();
    document.body.innerHTML = '';
  });

  it('lists redirects, switches to the 404 log and searches', async () => {
    const { wrapper } = await mountScreen(RedirectsView, PATTERN, BASE);
    expect(wrapper.text()).toContain('/oude-reis/');
    await button(wrapper, 'Niet gevonden 1').trigger('click');
    expect(wrapper.text()).toContain('/weg/');
    expect(wrapper.text()).not.toContain('/oude-reis/');
    await wrapper.find('input[type="search"]').setValue('niets');
    expect(wrapper.text()).toContain('Geen adressen gevonden die ontbreken');
  });

  it('shows a load error with a retry', async () => {
    listRedirects.mockRejectedValueOnce(new ApiError(500, 'Kapot'));
    const { wrapper } = await mountScreen(RedirectsView, PATTERN, BASE);
    await button(wrapper, 'Opnieuw proberen').trigger('click');
    await flushPromises();
    expect(listRedirects).toHaveBeenCalledTimes(2);
  });

  it('creates a redirect and shows the field errors of the server', async () => {
    createRedirect.mockRejectedValueOnce(new ApiValidationError('Ongeldig', { to_url: ['Dit zou een lus maken.'] }));
    const { wrapper, router } = await mountScreen(RedirectsView, PATTERN, `${BASE}/nieuw`);
    expect(getRedirect).not.toHaveBeenCalled();
    const inputs = wrapper.findAll('#redirect-form input');
    await inputs[0]?.setValue(' /a/ ');
    await inputs[1]?.setValue('/b/');
    await wrapper.find('#redirect-form select').setValue('302');
    await wrapper.find('#redirect-form').trigger('submit');
    await flushPromises();
    expect(createRedirect).toHaveBeenCalledWith({ from_path: '/a/', to_url: '/b/', status: 302, note: '' });
    expect(wrapper.text()).toContain('Dit zou een lus maken.');

    createRedirect.mockResolvedValueOnce({ ...redirect, id: 'new-id' });
    await wrapper.find('#redirect-form').trigger('submit');
    await flushPromises();
    expect(router.currentRoute.value.path).toBe(`${BASE}/new-id`);
    expect(showToast).toHaveBeenCalledWith('Doorverwijzing aangemaakt.');
  });

  it('sends only changed fields and nothing when nothing changed', async () => {
    const { wrapper } = await mountScreen(RedirectsView, PATTERN, `${BASE}/${R1}`);
    expect(wrapper.text()).toContain('4 keer gebruikt');
    await wrapper.find('#redirect-form').trigger('submit');
    await flushPromises();
    expect(updateRedirect).not.toHaveBeenCalled();

    updateRedirect.mockResolvedValueOnce({ ...redirect, to_url: '/ander/' });
    await wrapper.findAll('#redirect-form input')[1]?.setValue('/ander/');
    await wrapper.find('#redirect-form').trigger('submit');
    await flushPromises();
    expect(updateRedirect).toHaveBeenCalledWith(R1, { to_url: '/ander/' });
  });

  it('deletes a redirect after confirmation', async () => {
    deleteRedirect.mockResolvedValue(undefined);
    const { wrapper, router } = await mountScreen(RedirectsView, PATTERN, `${BASE}/${R1}`);
    await confirmDelete(wrapper);
    expect(deleteRedirect).toHaveBeenCalledWith(R1);
    expect(router.currentRoute.value.path).toBe(BASE);
  });

  it('shows a load error of one redirect', async () => {
    getRedirect.mockRejectedValueOnce(new ApiError(404, 'Weg'));
    const { wrapper } = await mountScreen(RedirectsView, PATTERN, `${BASE}/${R1}`);
    expect(wrapper.text()).toContain('Opnieuw');
  });

  it('turns an address of the 404 log into a redirect', async () => {
    const { wrapper, router } = await mountScreen(RedirectsView, PATTERN, BASE);
    await button(wrapper, 'Niet gevonden 1').trigger('click');
    const row = wrapper.findAll('button').find((candidate) => candidate.text().includes('/weg/'));
    await row?.trigger('click');
    await flushPromises();
    expect(wrapper.text()).toContain('7');
    expect(wrapper.text()).toContain('www.google.com');

    await button(wrapper, 'Doorverwijzing maken').trigger('click');
    await flushPromises();
    const inputs = wrapper.findAll('#redirect-form input');
    expect((inputs[0]?.element as HTMLInputElement).value).toBe('/weg/');
    await inputs[1]?.setValue('/nieuw/');
    createRedirect.mockResolvedValueOnce({ ...redirect, id: 'from-log', from_path: '/weg/' });
    await wrapper.find('#redirect-form').trigger('submit');
    await flushPromises();
    expect(createRedirect).toHaveBeenCalledWith({ from_path: '/weg/', to_url: '/nieuw/', status: 301, note: '' });
    expect(router.currentRoute.value.path).toBe(`${BASE}/from-log`);
  });

  it('ignores an address of the 404 log', async () => {
    ignoreNotFound.mockResolvedValue(undefined);
    const { wrapper } = await mountScreen(RedirectsView, PATTERN, BASE);
    await button(wrapper, 'Niet gevonden 1').trigger('click');
    const row = wrapper.findAll('button').find((candidate) => candidate.text().includes('/weg/'));
    await row?.trigger('click');
    await flushPromises();
    await button(wrapper, 'Negeren').trigger('click');
    await flushPromises();
    expect(ignoreNotFound).toHaveBeenCalledWith('n1');
    expect(listNotFound).toHaveBeenCalledTimes(2);
  });
});
