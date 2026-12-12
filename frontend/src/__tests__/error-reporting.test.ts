import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createApp, h, nextTick, type VNode } from 'vue';
import { createMemoryHistory, createRouter, type Router } from 'vue-router';
import { ApiError, ApiContractError } from '../api/errors';
import { activeToasts, dismissToast } from '../components/toast';
import {
  UNCAUGHT_ERROR_MESSAGE,
  describeError,
  handleUncaughtError,
  installErrorReporting,
  resetErrorReporting,
} from '../error-reporting';

function makeRouter(): Router {
  const empty = (): VNode => h('div');
  return createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', name: 'home', component: empty },
      { path: '/app/deelnemers/:id', name: 'persons', component: empty },
    ],
  });
}

function sentReports(fetchMock: ReturnType<typeof vi.fn>): unknown[] {
  return fetchMock.mock.calls
    .filter((call) => call[0] === '/api/client-errors')
    .map((call) => JSON.parse((call[1] as RequestInit).body as string) as unknown);
}

describe('error reporting', () => {
  let fetchMock: ReturnType<typeof vi.fn<typeof fetch>>;

  beforeEach(() => {
    resetErrorReporting();
    for (const toast of activeToasts.value) dismissToast(toast.id);
    document.cookie = 'XSRF-TOKEN=token';
    fetchMock = vi.fn<typeof fetch>().mockResolvedValue(new Response(null, { status: 204 }));
    vi.stubGlobal('fetch', fetchMock);
  });

  afterEach(() => {
    vi.unstubAllGlobals();
  });

  it('reports the kind, message and route name, never the path', async () => {
    const router = makeRouter();
    await router.push('/app/deelnemers/0193-abc');

    handleUncaughtError(new TypeError('x is undefined'), 'vue', router);
    await vi.waitFor(() => {
      expect(sentReports(fetchMock)).toEqual([
        { name: 'TypeError', message: 'x is undefined', route: 'persons', source: 'vue' },
      ]);
    });
    expect(activeToasts.value.map((toast) => toast.message)).toEqual([UNCAUGHT_ERROR_MESSAGE]);
  });

  it('shows one toast at a time and stops reporting after five errors', async () => {
    const router = makeRouter();
    for (let i = 0; i < 8; i++) handleUncaughtError(new Error(`fout ${String(i)}`), 'promise', router);

    await vi.waitFor(() => {
      expect(sentReports(fetchMock)).toHaveLength(5);
    });
    expect(activeToasts.value).toHaveLength(1);
  });

  it('leaves API answers to the screen, but reports a broken contract', async () => {
    const router = makeRouter();
    handleUncaughtError(new ApiError(403, 'Geen toegang'), 'promise', router);
    handleUncaughtError(new ApiContractError('/api/user', []), 'promise', router);

    await vi.waitFor(() => {
      expect(sentReports(fetchMock)).toEqual([
        { name: 'ApiContractError', message: 'Onverwacht antwoord van /api/user', route: null, source: 'promise' },
      ]);
    });
  });

  it('drops a failing report without a new error', async () => {
    fetchMock.mockRejectedValue(new TypeError('offline'));
    const router = makeRouter();

    expect(() => {
      handleUncaughtError(new Error('stuk'), 'window', router);
    }).not.toThrow();
    await vi.waitFor(() => {
      expect(fetchMock).toHaveBeenCalled();
    });
  });

  it('describes odd values safely', () => {
    expect(describeError('kapot')).toEqual({ name: 'Error', message: 'kapot' });
    expect(describeError(undefined)).toEqual({ name: 'Error', message: 'undefined' });
    const odd = new Error('');
    odd.name = '<b>';
    expect(describeError(odd)).toEqual({ name: 'Error', message: 'Error' });
    expect(describeError(new Error('a'.repeat(600))).message).toHaveLength(500);
  });

  it('catches errors from components, window and promises once installed', async () => {
    const router = makeRouter();
    const broken = (): VNode => {
      throw new RangeError('stuk bij tekenen');
    };
    const app = createApp(broken);
    installErrorReporting(app, router);
    app.mount(document.createElement('div'));
    window.dispatchEvent(
      new ErrorEvent('error', { message: 'ResizeObserver loop completed with undelivered notifications.' }),
    );
    window.dispatchEvent(new ErrorEvent('error', { message: 'Script error.', error: null }));
    window.dispatchEvent(new ErrorEvent('error', { error: new SyntaxError('venster') }));
    const rejection = new Event('unhandledrejection') as Event & { reason: unknown };
    rejection.reason = new Error('belofte');
    window.dispatchEvent(rejection);
    await nextTick();

    await vi.waitFor(() => {
      expect(sentReports(fetchMock).map((report) => (report as { source: string }).source)).toEqual([
        'vue',
        'window',
        'promise',
      ]);
    });
    app.unmount();
  });
});
