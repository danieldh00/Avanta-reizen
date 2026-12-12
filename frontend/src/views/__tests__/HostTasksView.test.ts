import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { ApiError } from '@/api/errors';
import type { HostTasks } from '@/api/host-tasks';
import { expectNoAxeViolations } from '@/components/__tests__/axe';
import HostTasksView from '../host-tasks/HostTasksView.vue';

const getHostTasks = vi.hoisted(() => vi.fn());
const markHostTask = vi.hoisted(() => vi.fn());
const showToast = vi.hoisted(() => vi.fn());
vi.mock('@/api/host-tasks', () => ({ getHostTasks, markHostTask }));
vi.mock('@/components/toast', async (original) => ({ ...(await original<object>()), showToast }));

function task(id: string, doneBy: 'server' | 'handmatig' | null, doneAt: string | null = null) {
  return {
    id,
    title: `Taak ${id}`,
    description: 'Wat de taak doet.',
    added_at: '2026-11-20',
    done: doneBy !== null,
    done_by: doneBy,
    done_at: doneAt,
  };
}

const LIST: HostTasks = {
  command: 'bash servertaken.sh openstaand',
  checked_at: '2026-12-12T08:05:00Z',
  pending: 1,
  tasks: [task('001-a', 'server', '2026-12-12T08:00:00Z'), task('002-b', null), task('003-c', 'handmatig')],
};

async function mountView() {
  const wrapper = mount(HostTasksView, { attachTo: document.body });
  await flushPromises();
  return wrapper;
}

describe('HostTasksView', () => {
  afterEach(() => {
    vi.resetAllMocks();
    document.body.innerHTML = '';
  });

  it('shows the command and the tasks; a task the server did has no button', async () => {
    getHostTasks.mockResolvedValueOnce(LIST);
    const wrapper = await mountView();

    expect(wrapper.text()).toContain('Er staat 1 taak open.');
    expect(wrapper.find('pre').text()).toBe('bash servertaken.sh openstaand');
    const rows = wrapper.findAll('tbody tr');
    expect(rows[0]?.text()).toContain('Gedaan door de server (');
    expect(rows[0]?.find('button').exists()).toBe(false);
    expect(rows[1]?.find('button').text()).toContain('Afvinken');
    expect(rows[2]?.find('button').text()).toContain('Weer openzetten');
    expect(rows[2]?.text()).toContain('Met de hand afgevinkt');
    await expectNoAxeViolations(wrapper);
  });

  it('ticks a task off and opens it again', async () => {
    getHostTasks.mockResolvedValueOnce(LIST);
    markHostTask
      .mockResolvedValueOnce({ ...LIST, pending: 0, tasks: [LIST.tasks[0], task('002-b', 'handmatig'), LIST.tasks[2]] })
      .mockResolvedValueOnce(LIST);
    const wrapper = await mountView();

    await wrapper.findAll('tbody tr')[1]?.find('button').trigger('click');
    await flushPromises();
    expect(markHostTask).toHaveBeenCalledWith('002-b', true);
    expect(showToast).toHaveBeenCalledWith('Taak afgevinkt.');
    expect(wrapper.text()).toContain('Alle servertaken zijn gedaan.');

    await wrapper.findAll('tbody tr')[1]?.find('button').trigger('click');
    await flushPromises();
    expect(markHostTask).toHaveBeenLastCalledWith('002-b', false);
    expect(showToast).toHaveBeenLastCalledWith('Taak weer opengezet.');
  });

  it('shows a failed change as a message and keeps the list', async () => {
    getHostTasks.mockResolvedValueOnce({ ...LIST, pending: 3, checked_at: null, tasks: [task('002-b', null)] });
    markHostTask.mockRejectedValueOnce(new ApiError(429, 'Te veel verzoeken.'));
    const wrapper = await mountView();
    expect(wrapper.text()).toContain('Er staan 3 taken open.');
    expect(wrapper.text()).toContain('Laatste melding van de server: nog geen.');

    await wrapper.find('tbody button').trigger('click');
    await flushPromises();
    expect(showToast).toHaveBeenCalledWith('Te veel verzoeken.', 'error');
    expect(wrapper.text()).toContain('Taak 002-b');
  });

  it('shows an error and can retry; a task without time still reads well', async () => {
    getHostTasks
      .mockRejectedValueOnce(new ApiError(500, 'Serverfout.'))
      .mockResolvedValueOnce({ ...LIST, pending: 0, tasks: [task('001-a', 'server')] });
    const wrapper = await mountView();
    expect(wrapper.text()).toContain('Serverfout.');
    await wrapper.find('button').trigger('click');
    await flushPromises();
    expect(wrapper.find('tbody tr').text()).toContain('Gedaan door de server');
    expect(wrapper.text()).toContain('Alle servertaken zijn gedaan.');
  });
});
