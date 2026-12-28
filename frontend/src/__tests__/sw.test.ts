// @vitest-environment node
import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { runInNewContext } from 'node:vm';
import { beforeEach, describe, expect, it, vi } from 'vitest';

// The service worker itself (public/sw.js), run in a sandbox with fake caches, fetch and listeners.
const SOURCE = readFileSync(join(import.meta.dirname, '../../public/sw.js'), 'utf8');
const ORIGIN = 'https://crm.example.test';
const shellOf = (release: string): string =>
  `<!doctype html><html><head><meta name="avanta-spa" content="1" /><link rel="stylesheet" href="/spa-assets/${release}.css" /><script type="module" src="/spa-assets/${release}.js"></script></head></html>`;
const SHELL = shellOf('a');
const HEADERS = {
  'Content-Type': 'text/html',
  'Content-Encoding': 'gzip',
  'Content-Security-Policy': "default-src 'self'",
  'X-Frame-Options': 'DENY',
};

type Listener = (event: unknown) => void;

class FakeCache {
  readonly entries = new Map<string, Response>();
  match(request: Request | string): Promise<Response | undefined> {
    const response = this.entries.get(new URL(typeof request === 'string' ? request : request.url, ORIGIN).pathname);
    return Promise.resolve(response?.clone());
  }
  put(request: Request | string, response: Response): Promise<void> {
    this.entries.set(new URL(typeof request === 'string' ? request : request.url, ORIGIN).pathname, response);
    return Promise.resolve();
  }
  keys(): Promise<Request[]> {
    return Promise.resolve([...this.entries.keys()].map((path) => new Request(ORIGIN + path)));
  }
  delete(request: Request): Promise<boolean> {
    return Promise.resolve(this.entries.delete(new URL(request.url).pathname));
  }
}

function loadWorker(fetchImpl: (input: Request | string) => Promise<Response>) {
  const listeners = new Map<string, Listener>();
  const stores = new Map<string, FakeCache>();
  const caches = {
    open: (name: string) => {
      if (!stores.has(name)) stores.set(name, new FakeCache());
      return Promise.resolve(stores.get(name));
    },
    keys: () => Promise.resolve([...stores.keys()]),
    delete: (name: string) => Promise.resolve(stores.delete(name)),
  };
  const fetchMock = vi.fn(fetchImpl);
  const self = {
    location: new URL(ORIGIN),
    addEventListener: (type: string, listener: Listener) => listeners.set(type, listener),
    skipWaiting: vi.fn(),
    clients: { claim: vi.fn(() => Promise.resolve()) },
  };
  runInNewContext(SOURCE, {
    self,
    caches,
    fetch: fetchMock,
    Response,
    Request,
    Headers,
    URL,
    Set,
    JSON,
    Promise,
    Math,
    setTimeout,
  });

  /** Dispatch an event and wait for everything it hands to waitUntil/respondWith. */
  async function dispatch(type: string, event: Record<string, unknown>) {
    const waits: Promise<unknown>[] = [];
    let response: Promise<Response> | undefined;
    listeners.get(type)?.({
      ...event,
      waitUntil: (promise: Promise<unknown>) => waits.push(promise),
      respondWith: (promise: Promise<Response>) => {
        response = promise;
      },
    });
    const answer = response === undefined ? undefined : await response;
    await Promise.all(waits);
    return answer;
  }
  return { dispatch, stores, fetchMock };
}

function navigation(path: string): Request {
  return { method: 'GET', mode: 'navigate', url: ORIGIN + path } as unknown as Request;
}

describe('service worker (public/sw.js)', () => {
  let worker: ReturnType<typeof loadWorker>;

  beforeEach(() => {
    worker = loadWorker((input) => {
      const path = new URL(typeof input === 'string' ? input : input.url, ORIGIN).pathname;
      if (path.startsWith('/spa-assets/')) return Promise.resolve(new Response('asset'));
      return Promise.resolve(
        new Response(path.startsWith('/app') ? SHELL : '<html>bestaande app</html>', { headers: HEADERS }),
      );
    });
  });

  it('stores the shell on refresh-shell and then answers on the port', async () => {
    const port = { postMessage: vi.fn() };
    await worker.dispatch('message', { data: { type: 'refresh-shell' }, ports: [port] });

    expect(worker.fetchMock).toHaveBeenCalledWith('/app', { credentials: 'same-origin', cache: 'no-store' });
    expect(await (await worker.stores.get('avanta-shell-v2')?.match('/__avanta-shell'))?.text()).toBe(SHELL);
    expect(port.postMessage).toHaveBeenCalledWith('done');
  });

  it('still answers on the port when the network fails', async () => {
    worker = loadWorker(() => Promise.reject(new TypeError('offline')));
    const port = { postMessage: vi.fn() };
    await worker.dispatch('message', { data: { type: 'refresh-shell' }, ports: [port] });

    expect(port.postMessage).toHaveBeenCalledWith('done');
  });

  it('answers a known path from the network and leaves the rest alone', async () => {
    await worker.dispatch('message', { data: { type: 'spa-path', path: '/app/deelnemers/' } });
    worker.fetchMock.mockImplementation((input) =>
      Promise.resolve(new Response(typeof input === 'string' ? 'asset' : shellOf('b'))),
    );

    const known = await worker.dispatch('fetch', { request: navigation('/app/deelnemers/') });
    expect(await known?.text()).toBe(shellOf('b'));
    expect(await worker.dispatch('fetch', { request: navigation('/app/berichten/') })).toBeUndefined();
    expect(await worker.dispatch('fetch', { request: navigation('/app/deelnemers/?zoek=jan') })).toBeUndefined();
  });

  it('opens from the stored shell, with the headers of the server, when the network fails or gives an error', async () => {
    await worker.dispatch('message', { data: { type: 'spa-path', path: '/app' } });
    for (const answer of [
      () => Promise.reject(new TypeError('offline')),
      () => Promise.resolve(new Response('Bad gateway', { status: 502 })),
    ]) {
      worker.fetchMock.mockImplementation(answer);
      const page = await worker.dispatch('fetch', { request: navigation('/app') });
      expect(await page?.text()).toBe(SHELL);
      expect(page?.headers.get('Content-Security-Policy')).toBe("default-src 'self'");
      expect(page?.headers.get('X-Frame-Options')).toBe('DENY');
      expect(page?.headers.has('Content-Encoding')).toBe(false);
    }
  });

  it('opens from the stored shell when the network is slow', async () => {
    await worker.dispatch('message', { data: { type: 'spa-path', path: '/app' } });
    vi.useFakeTimers();
    try {
      let answer: (response: Response) => void = () => undefined;
      worker.fetchMock.mockImplementation(() => new Promise((resolve) => (answer = resolve)));
      const page = worker.dispatch('fetch', { request: navigation('/app') });
      await vi.advanceTimersByTimeAsync(4000);
      answer(new Response(SHELL));
      expect(await (await page)?.text()).toBe(SHELL);
    } finally {
      vi.useRealTimers();
    }
  });

  it('stores a shell only together with the files it starts with', async () => {
    await worker.dispatch('message', { data: { type: 'spa-path', path: '/app' } });
    const assets = () => [...(worker.stores.get('avanta-assets-v2')?.entries.keys() ?? [])];
    expect(assets()).toEqual(['/spa-assets/a.css', '/spa-assets/a.js']);

    // Release b, of which one file is already gone again: release a stays the stored shell.
    worker.fetchMock.mockImplementation((input) =>
      Promise.resolve(
        typeof input !== 'string'
          ? new Response(shellOf('b'))
          : new Response('', { status: input.endsWith('.js') ? 404 : 200 }),
      ),
    );
    await worker.dispatch('fetch', { request: navigation('/app') });
    expect(await (await worker.stores.get('avanta-shell-v2')?.match('/__avanta-shell'))?.text()).toBe(SHELL);
  });

  it('forgets a path that is no longer the SPA', async () => {
    await worker.dispatch('message', { data: { type: 'spa-path', path: '/app/reizen/' } });
    worker.fetchMock.mockImplementation(() => Promise.resolve(new Response('<html>bestaande app</html>')));

    await worker.dispatch('fetch', { request: navigation('/app/reizen/') });

    expect(await worker.dispatch('fetch', { request: navigation('/app/reizen/') })).toBeUndefined();
  });

  it('never touches API requests or requests that change data', async () => {
    const api = { method: 'GET', mode: 'cors', url: `${ORIGIN}/api/deelnemers` } as unknown as Request;
    const post = { method: 'POST', mode: 'navigate', url: `${ORIGIN}/app` } as unknown as Request;

    expect(await worker.dispatch('fetch', { request: api })).toBeUndefined();
    expect(await worker.dispatch('fetch', { request: post })).toBeUndefined();
    expect(worker.stores.get('avanta-assets-v2')?.entries.size ?? 0).toBe(0);
  });

  it('keeps build files after the first download', async () => {
    const asset = new Request(`${ORIGIN}/spa-assets/index-abc.js`);

    await worker.dispatch('fetch', { request: asset });
    await worker.dispatch('fetch', { request: asset });

    expect(worker.fetchMock).toHaveBeenCalledTimes(1);
  });
});
