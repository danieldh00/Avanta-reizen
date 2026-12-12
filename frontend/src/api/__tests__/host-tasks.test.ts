import { afterEach, describe, expect, it, vi } from 'vitest';
import { getHostTasks, markHostTask } from '../host-tasks';

const EMPTY = { command: 'x', checked_at: null, pending: 0, tasks: [] };

describe('host tasks API', () => {
  afterEach(() => {
    vi.unstubAllGlobals();
  });

  it('reads the list and ticks off with a PATCH', async () => {
    const fetchMock = vi
      .fn<typeof fetch>()
      .mockImplementation(() => Promise.resolve(new Response(JSON.stringify(EMPTY), { status: 200 })));
    vi.stubGlobal('fetch', fetchMock);

    await expect(getHostTasks()).resolves.toEqual(EMPTY);
    expect(fetchMock.mock.calls[0]?.[0]).toBe('/api/beheer/servertaken');
    await markHostTask('001-a', true);
    const call = fetchMock.mock.calls.at(-1);
    expect(call?.[0]).toBe('/api/beheer/servertaken/001-a');
    expect(call?.[1]?.method).toBe('PATCH');
    expect(call?.[1]?.body).toBe(JSON.stringify({ done: true }));
  });
});
