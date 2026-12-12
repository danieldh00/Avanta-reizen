import { describe, expect, it, vi } from 'vitest';
import { isChunkLoadError, registerServiceWorker, reloadForNewRelease } from '@/service-worker';

function memoryStorage(): Pick<Storage, 'getItem' | 'setItem'> {
  const values = new Map<string, string>();
  return { getItem: (key) => values.get(key) ?? null, setItem: (key, value) => values.set(key, value) };
}

describe('registerServiceWorker', () => {
  it('registers /sw.js for the whole site and tells it at which path the SPA was loaded', async () => {
    const postMessage = vi.fn();
    const registration = { active: { postMessage } } as unknown as ServiceWorkerRegistration;
    const register = vi.fn(() => Promise.resolve(registration));
    const container = { register, ready: Promise.resolve(registration) } as unknown as ServiceWorkerContainer;

    await registerServiceWorker(container, '/app/deelnemers/');

    expect(register).toHaveBeenCalledWith('/sw.js', { scope: '/' });
    expect(postMessage).toHaveBeenCalledWith({ type: 'spa-path', path: '/app/deelnemers/' });
  });

  it('does nothing without service workers and swallows a refused registration', async () => {
    expect(registerServiceWorker(undefined, '/app')).toBeUndefined();
    const container = {
      register: () => Promise.reject(new Error('blocked')),
      ready: new Promise(() => undefined),
    } as unknown as ServiceWorkerContainer;
    await expect(registerServiceWorker(container, '/app')).resolves.toBeUndefined();
  });
});

describe('isChunkLoadError', () => {
  it.each([
    'Failed to fetch dynamically imported module: /spa-assets/PersonsView-x.js',
    'error loading dynamically imported module',
    'Importing a module script failed.',
  ])('recognises "%s"', (message) => {
    expect(isChunkLoadError(new TypeError(message))).toBe(true);
  });

  it('leaves other errors alone', () => {
    expect(isChunkLoadError(new Error('Fout 500'))).toBe(false);
    expect(isChunkLoadError('Failed to fetch dynamically imported module')).toBe(false);
  });
});

describe('reloadForNewRelease', () => {
  it('loads the page again once per path per minute', () => {
    const storage = memoryStorage();
    const load = vi.fn<(path: string) => void>();

    expect(reloadForNewRelease('/app/deelnemers', 1000, storage, load)).toBe(true);
    expect(reloadForNewRelease('/app/deelnemers', 30_000, storage, load)).toBe(false);
    expect(reloadForNewRelease('/app/gebruikers', 30_000, storage, load)).toBe(true);
    expect(reloadForNewRelease('/app/gebruikers', 100_000, storage, load)).toBe(true);
    expect(load.mock.calls.map(([path]) => path)).toEqual(['/app/deelnemers', '/app/gebruikers', '/app/gebruikers']);
  });
});
