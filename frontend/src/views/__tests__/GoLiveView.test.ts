import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import { ApiError } from '@/api/errors';
import type { GoLiveResult } from '@/api/golive';
import { expectNoAxeViolations } from '@/components/__tests__/axe';
import GoLiveView from '../golive/GoLiveView.vue';

const getGoLiveCheck = vi.hoisted(() => vi.fn());
vi.mock('@/api/golive', () => ({ getGoLiveCheck }));

const RESULT: GoLiveResult = {
  open: 2,
  groups: [
    {
      title: 'Toegang en beveiliging',
      checks: [
        {
          label: 'Captcha op de formulieren',
          state: 'open',
          state_label: 'Open',
          detail: 'Uit.',
          href: '/app/beheer/instellingen/toegang/captcha',
        },
        {
          label: 'Venster',
          state: 'handmatig',
          state_label: 'Zelf controleren',
          detail: 'Controleer het.',
          href: null,
        },
      ],
    },
    {
      title: 'Vindbaarheid',
      checks: [{ label: 'HSTS', state: 'later', state_label: 'Later', detail: 'Na een tijd.', href: null }],
    },
  ],
};

async function mountView() {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/:any(.*)', component: { template: '<div />' } }],
  });
  await router.push('/app/beheer/livegang');
  const wrapper = mount(GoLiveView, { global: { plugins: [router] }, attachTo: document.body });
  await flushPromises();
  return wrapper;
}

describe('GoLiveView', () => {
  afterEach(() => {
    vi.resetAllMocks();
    document.body.innerHTML = '';
  });

  it('shows the groups, their states and links to where a step is arranged', async () => {
    getGoLiveCheck.mockResolvedValueOnce(RESULT);
    const wrapper = await mountView();

    expect(wrapper.text()).toContain('Er staan nog 2 stappen open voor de livegang.');
    expect(wrapper.findAll('h2').map((heading) => heading.text())).toEqual(['Toegang en beveiliging', 'Vindbaarheid']);
    expect(wrapper.find('tbody .status-badge').text()).toBe('Open');
    expect(wrapper.find('tbody a').attributes('href')).toBe('/app/beheer/instellingen/toegang/captcha');
    expect(wrapper.findAll('tbody a')).toHaveLength(1);
    await expectNoAxeViolations(wrapper);
  });

  it('says so when everything is ready, or one step is open', async () => {
    getGoLiveCheck.mockResolvedValueOnce({ open: 0, groups: [] }).mockResolvedValueOnce({ ...RESULT, open: 1 });
    expect((await mountView()).text()).toContain('Alles wat de app kan controleren is klaar voor de livegang.');
    expect((await mountView()).text()).toContain('Er staat nog 1 stap open voor de livegang.');
  });

  it('shows an error and can retry', async () => {
    getGoLiveCheck.mockRejectedValueOnce(new ApiError(500, 'Serverfout.')).mockResolvedValueOnce(RESULT);
    const wrapper = await mountView();
    expect(wrapper.text()).toContain('Serverfout.');
    await wrapper.find('button').trigger('click');
    await flushPromises();
    expect(wrapper.text()).toContain('Toegang en beveiliging');
  });
});
