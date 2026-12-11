import { flushPromises, mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import StartView from '../StartView.vue';

const getStatus = vi.hoisted(() => vi.fn());
vi.mock('@/api/system', () => ({ getStatus }));

describe('StartView', () => {
  it('shows the API version', async () => {
    getStatus.mockResolvedValueOnce({ name: 'Avanta Reizen', version: '1.2.3' });
    const wrapper = mount(StartView);
    await flushPromises();
    expect(wrapper.text()).toContain('Versie API: 1.2.3');
  });

  it('says the API is unreachable when the call fails', async () => {
    getStatus.mockRejectedValueOnce(new Error('offline'));
    const wrapper = mount(StartView);
    await flushPromises();
    expect(wrapper.text()).toContain('niet bereikbaar');
  });
});
