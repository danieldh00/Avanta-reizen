/**
 * Registers the service worker (public/sw.js) that keeps the app shell on this device, and tells it at which path the
 * SPA was loaded: only those paths are answered from the stored shell (see sw.js). Production build only; never in
 * development, where Vite serves the files itself.
 */
export function registerServiceWorker(
  container: ServiceWorkerContainer | undefined,
  pathname: string,
): Promise<void> | undefined {
  if (container === undefined) return undefined;
  return container
    .register('/sw.js', { scope: '/' })
    .then(() => container.ready)
    .then((registration) => {
      registration.active?.postMessage({ type: 'spa-path', path: pathname });
    })
    .catch(() => {
      // No service worker (private window, blocked by the browser): the SPA works the same, only without the shell cache.
    });
}

const CHUNK_ERRORS = [
  'Failed to fetch dynamically imported module',
  'error loading dynamically imported module',
  'Importing a module script failed',
  // Vite loads the CSS of a screen before its code.
  'Unable to preload CSS',
];

/** The code of a screen could not be loaded, for example a file of an older release that is gone after an update. */
export function isChunkLoadError(error: unknown): boolean {
  return error instanceof Error && CHUNK_ERRORS.some((text) => error.message.includes(text));
}

const RELOAD_KEY = 'avanta.chunk-reload';

/**
 * Load the page again at the target, once per path within a minute: a new release then brings its own files. A
 * second failure within that minute is a real error and stays for the error handling.
 */
export function reloadForNewRelease(
  path: string,
  now: number,
  storage: Pick<Storage, 'getItem' | 'setItem'>,
  load: (path: string) => void,
): boolean {
  const last = storage.getItem(RELOAD_KEY);
  if (last !== null) {
    const [lastPath, at] = last.split('|');
    if (lastPath === path && now - Number(at) < 60_000) return false;
  }
  storage.setItem(RELOAD_KEY, `${path}|${String(now)}`);
  load(path);
  return true;
}

/**
 * Ask the service worker to store the current shell before the page loads again, so the new page load gets the new
 * release and not the same older shell (see public/sw.js). Resolves when the worker is done, or after `timeoutMs`
 * (no worker, or it does not answer): loading the page again must never wait long.
 */
export function refreshShell(container: ServiceWorkerContainer | undefined, timeoutMs = 3000): Promise<void> {
  const worker = container?.controller;
  if (worker === undefined || worker === null) return Promise.resolve();
  return new Promise((resolve) => {
    const channel = new MessageChannel();
    const timer = setTimeout(resolve, timeoutMs);
    channel.port1.onmessage = () => {
      clearTimeout(timer);
      resolve();
    };
    worker.postMessage({ type: 'refresh-shell' }, [channel.port2]);
  });
}
