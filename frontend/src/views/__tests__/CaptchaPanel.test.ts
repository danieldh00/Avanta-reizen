import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { ApiError } from '@/api/errors';
import CaptchaPanel from '../settings/CaptchaPanel.vue';
import { expectNoAxeViolations } from '@/components/__tests__/axe';

const getCaptchaStatus = vi.hoisted(() => vi.fn());
const checkCaptchaSecret = vi.hoisted(() => vi.fn());
vi.mock('@/api/captcha', () => ({ getCaptchaStatus, checkCaptchaSecret }));

const STATUS = {
  active: true,
  recent: [
    {
      at: '2026-12-12T08:15:00+00:00',
      form: 'aanmelden',
      outcome: 'low_score',
      label: 'Geweigerd: score te laag',
      score: 0.3,
    },
    { at: '2026-12-12T08:10:00+00:00', form: 'iets', outcome: 'missing', label: 'Geweigerd: geen token', score: null },
  ],
};

describe('CaptchaPanel', () => {
  afterEach(() => {
    vi.resetAllMocks();
  });

  it('shows the status and the last outcomes without tokens', async () => {
    getCaptchaStatus.mockResolvedValueOnce(STATUS);
    const wrapper = mount(CaptchaPanel, { attachTo: document.body });
    await flushPromises();

    expect(wrapper.text()).toContain('De captcha is actief op de openbare formulieren.');
    const cells = wrapper
      .findAll('tbody tr')[0]
      ?.findAll('td')
      .map((cell) => cell.text());
    expect(cells?.slice(1)).toEqual(['Aanmelden', 'Geweigerd: score te laag', '0,3']);
    expect(wrapper.findAll('tbody tr')[1]?.text()).toContain('Onbekend');
    expect(wrapper.findAll('tbody tr')[1]?.text()).toContain('–');
    await expectNoAxeViolations(wrapper);
    wrapper.unmount();
  });

  it('checks the stored secret and shows the answer of Google', async () => {
    getCaptchaStatus.mockResolvedValueOnce({ active: false, recent: [] });
    checkCaptchaSecret
      .mockResolvedValueOnce({ result: 'invalid', message: 'Google kent deze geheime sleutel niet.' })
      .mockResolvedValueOnce({ result: 'ok', message: 'Google kent deze geheime sleutel.' })
      .mockRejectedValueOnce(new ApiError(429, 'Te veel verzoeken.'));
    const wrapper = mount(CaptchaPanel);
    await flushPromises();
    expect(wrapper.text()).toContain('Nog niets gecontroleerd');

    const button = () => wrapper.find('button');
    await button().trigger('click');
    await flushPromises();
    expect(wrapper.text()).toContain('Google kent deze geheime sleutel niet.');
    await button().trigger('click');
    await flushPromises();
    expect(wrapper.text()).toContain('Google kent deze geheime sleutel.');
    await button().trigger('click');
    await flushPromises();
    expect(wrapper.text()).toContain('Te veel verzoeken.');
  });

  it('shows an error when the status cannot be loaded and can retry', async () => {
    getCaptchaStatus.mockRejectedValueOnce(new ApiError(500, 'Serverfout.')).mockResolvedValueOnce(STATUS);
    const wrapper = mount(CaptchaPanel);
    await flushPromises();
    expect(wrapper.text()).toContain('Serverfout.');
    await wrapper.find('button').trigger('click');
    await flushPromises();
    expect(wrapper.text()).toContain('De captcha is actief');
  });
});
