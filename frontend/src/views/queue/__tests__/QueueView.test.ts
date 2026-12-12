import type * as QueueApi from '@/api/queue';
import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter, type Router } from 'vue-router';
import { expectNoAxeViolations } from '@/components/__tests__/axe';
import QueueView from '../QueueView.vue';

const api = vi.hoisted(() => ({ getQueue: vi.fn(), retryFailedJob: vi.fn(), forgetFailedJob: vi.fn() }));
vi.mock('@/api/queue', async (original) => ({ ...(await original<typeof QueueApi>()), ...api }));

const JOB = {
  id: '0b5e8f1c-3c3a-4f7e-9a51-2c9d6f0e4b11',
  job: 'Mail: uitnodiging',
  queue: 'default',
  failed_at: '2026-12-12T09:00:00+01:00',
  error: 'Connection could not be established',
};

async function mountQueue(
  path = '/app/beheer/wachtrij',
): Promise<{ wrapper: ReturnType<typeof mount>; router: Router }> {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/app/beheer/wachtrij/:id?', name: 'queue', component: QueueView }],
  });
  await router.push(path);
  await router.isReady();
  const wrapper = mount({ template: '<RouterView />' }, { global: { plugins: [router] }, attachTo: document.body });
  await flushPromises();
  return { wrapper, router };
}

function button(wrapper: ReturnType<typeof mount>, text: string): Promise<void> | undefined {
  return wrapper
    .findAll('button')
    .find((candidate) => candidate.text() === text && candidate.element.closest('dialog') === null)
    ?.trigger('click');
}

describe('QueueView', () => {
  afterEach(() => {
    vi.resetAllMocks();
    document.body.innerHTML = '';
  });

  it('shows the counts and the failed jobs', async () => {
    api.getQueue.mockResolvedValueOnce({ waiting: 2, failed: 1, failed_jobs: [JOB] });
    const { wrapper } = await mountQueue();

    expect(wrapper.text()).toContain('2 wachtend · 1 mislukt');
    expect(wrapper.text()).toContain('Mail: uitnodiging');
    expect(wrapper.text()).toContain('Connection could not be established');
    await expectNoAxeViolations(wrapper);
  });

  it('says when nothing failed', async () => {
    api.getQueue.mockResolvedValueOnce({ waiting: 0, failed: 0, failed_jobs: [] });
    const { wrapper } = await mountQueue();
    expect(wrapper.text()).toContain('Geen mislukte taken');
  });

  it('opens a failed job and tries it again', async () => {
    api.getQueue.mockResolvedValueOnce({ waiting: 0, failed: 1, failed_jobs: [JOB] });
    api.getQueue.mockResolvedValueOnce({ waiting: 1, failed: 0, failed_jobs: [] });
    api.retryFailedJob.mockResolvedValueOnce(undefined);
    const { wrapper, router } = await mountQueue();

    await wrapper.get('tbody button').trigger('click');
    await flushPromises();
    expect(router.currentRoute.value.fullPath).toBe(`/app/beheer/wachtrij/${JOB.id}`);

    await button(wrapper, 'Opnieuw proberen');
    await flushPromises();
    expect(api.retryFailedJob).toHaveBeenCalledWith(JOB.id);
    expect(router.currentRoute.value.fullPath).toBe('/app/beheer/wachtrij');
    expect(wrapper.text()).toContain('1 wachtend · 0 mislukt');
  });

  it('removes a failed job only after confirming', async () => {
    api.getQueue.mockResolvedValueOnce({ waiting: 0, failed: 1, failed_jobs: [JOB] });
    api.getQueue.mockResolvedValueOnce({ waiting: 0, failed: 0, failed_jobs: [] });
    api.forgetFailedJob.mockResolvedValueOnce(undefined);
    const { wrapper } = await mountQueue(`/app/beheer/wachtrij/${JOB.id}`);

    await button(wrapper, 'Verwijderen');
    await flushPromises();
    expect(api.forgetFailedJob).not.toHaveBeenCalled();
    const confirm = wrapper.findAll('dialog button').find((candidate) => candidate.text() === 'Verwijderen');
    await confirm?.trigger('click');
    await flushPromises();
    expect(api.forgetFailedJob).toHaveBeenCalledWith(JOB.id);
  });

  it('shows the error when retrying fails and reloads on request', async () => {
    api.getQueue.mockResolvedValue({ waiting: 0, failed: 1, failed_jobs: [JOB] });
    api.retryFailedJob.mockRejectedValueOnce(new Error('kapot'));
    const { wrapper } = await mountQueue(`/app/beheer/wachtrij/${JOB.id}`);

    await button(wrapper, 'Opnieuw proberen');
    await flushPromises();
    expect(wrapper.text()).toContain('Er ging iets mis');
    await button(wrapper, 'Vernieuwen');
    await flushPromises();
    expect(api.getQueue).toHaveBeenCalledTimes(2);
  });
});
