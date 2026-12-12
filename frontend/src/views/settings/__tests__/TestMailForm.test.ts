import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { ApiValidationError } from '@/api/errors';
import { expectNoAxeViolations } from '@/components/__tests__/axe';
import TestMailForm from '../TestMailForm.vue';

const sendTestMail = vi.hoisted(() => vi.fn());
vi.mock('@/api/mail', () => ({ sendTestMail }));

describe('TestMailForm', () => {
  afterEach(() => {
    vi.resetAllMocks();
    document.body.innerHTML = '';
  });

  it('sends to the typed address and shows the answer', async () => {
    sendTestMail.mockResolvedValueOnce('Testmail verstuurd naar kim@example.com.');
    const wrapper = mount(TestMailForm, { attachTo: document.body });
    await wrapper.find('input[type="email"]').setValue('kim@example.com');
    await wrapper.find('button').trigger('click');
    await flushPromises();

    expect(sendTestMail).toHaveBeenCalledWith('kim@example.com');
    expect(wrapper.text()).toContain('Testmail verstuurd naar kim@example.com.');
    await expectNoAxeViolations(wrapper);
  });

  it('shows the advice when the server refuses', async () => {
    sendTestMail.mockRejectedValueOnce(new ApiValidationError('De mailserver is niet bereikbaar.', {}));
    const wrapper = mount(TestMailForm, { attachTo: document.body });
    await wrapper.find('button').trigger('click');
    await flushPromises();

    expect(sendTestMail).toHaveBeenCalledWith('');
    expect(wrapper.text()).toContain('De mailserver is niet bereikbaar.');
  });

  it('shows an invalid address next to the field', async () => {
    sendTestMail.mockRejectedValueOnce(new ApiValidationError('Ongeldig adres.', { to: ['Ongeldig adres.'] }));
    const wrapper = mount(TestMailForm, { attachTo: document.body });
    await wrapper.find('button').trigger('click');
    await flushPromises();

    expect(wrapper.find('input[type="email"]').attributes('aria-invalid')).toBe('true');
    expect(wrapper.text().split('Ongeldig adres.')).toHaveLength(2);
  });
});
