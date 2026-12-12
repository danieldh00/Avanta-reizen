/*
 * Service worker of the CRM (SPA). It keeps only the app shell on this device: index.html and the hashed files under
 * /spa-assets/ (bundles, CSS, fonts, images of the build). It never stores API answers, uploads or anything else with
 * personal data: requests to /api, /sanctum and every other path are not touched at all.
 *
 * How it works:
 * - The SPA tells the worker on every full page load at which path it was loaded (message "spa-path"); during the
 *   strangler phase nginx decides per path which stack answers, so the worker only learns paths that really are the
 *   SPA and leaves every other page (the existing app, the public site) alone.
 * - Opening such a path again: the worker answers at once with the stored index.html and fetches the current one in
 *   the background (stale-while-revalidate). Is that no longer the SPA (the path went back to the existing app), the
 *   path is forgotten; is it a new release, the new index.html is stored and used from the next page load on.
 * - /spa-assets/ files are immutable (their name holds a hash): cache first, so a stored older index.html can still
 *   load its own files after a release. A screen of an older release whose file is gone makes the SPA load the page
 *   again (router onError); it first asks the worker to store the current shell (message "refresh-shell"), so that
 *   page load gets the new release.
 * - A new version of this file replaces the old one at once (skipWaiting, clients.claim); the caches carry a version.
 */
const VERSION = 'v1';
const SHELL_CACHE = `avanta-shell-${VERSION}`;
const ASSET_CACHE = `avanta-assets-${VERSION}`;
const SHELL_KEY = '/__avanta-shell';
const PATHS_KEY = '/__avanta-spa-paths';
const MAX_PATHS = 200;
const MAX_ASSETS = 300;
const SPA_MARKER = '<meta name="avanta-spa"';

self.addEventListener('install', () => {
  self.skipWaiting();
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    (async () => {
      const keep = new Set([SHELL_CACHE, ASSET_CACHE]);
      for (const name of await caches.keys()) {
        if (name.startsWith('avanta-') && !keep.has(name)) await caches.delete(name);
      }
      await self.clients.claim();
    })(),
  );
});

/** Copy of the stored paths in memory, so the fetch handler can decide at once whether a page load is its business. */
let knownPaths;

/** The paths at which the SPA was loaded, as stored in the shell cache. */
async function readPaths(cache) {
  const stored = await cache.match(PATHS_KEY);
  knownPaths = stored ? new Set(await stored.json()) : new Set();
  return knownPaths;
}

async function writePaths(cache, paths) {
  knownPaths = paths;
  const list = [...paths].slice(-MAX_PATHS);
  await cache.put(PATHS_KEY, new Response(JSON.stringify(list), { headers: { 'Content-Type': 'application/json' } }));
}

/** Store index.html when the answer is the SPA shell; returns whether it was. */
async function storeIfShell(cache, response) {
  if (!response.ok || response.redirected) return false;
  const text = await response.clone().text();
  if (!text.includes(SPA_MARKER)) return false;
  await cache.put(SHELL_KEY, new Response(text, { headers: { 'Content-Type': 'text/html; charset=utf-8' } }));
  return true;
}

self.addEventListener('message', (event) => {
  const data = event.data;
  // The SPA is about to load the page again because a file of an older release is gone: store the current shell
  // first, so that page load gets the new release instead of the same older shell. Answers on the given port.
  if (data && data.type === 'refresh-shell') {
    event.waitUntil(
      (async () => {
        const cache = await caches.open(SHELL_CACHE);
        await storeIfShell(cache, await fetch('/app', { credentials: 'same-origin', cache: 'no-store' }));
      })()
        .catch(() => undefined)
        .finally(() => event.ports[0]?.postMessage('done')),
    );
    return;
  }
  if (!data || data.type !== 'spa-path' || typeof data.path !== 'string' || !data.path.startsWith('/')) return;
  event.waitUntil(
    (async () => {
      const cache = await caches.open(SHELL_CACHE);
      const paths = await readPaths(cache);
      paths.delete(data.path);
      paths.add(data.path);
      await writePaths(cache, paths);
      if (!(await cache.match(SHELL_KEY))) {
        await storeIfShell(cache, await fetch('/app', { credentials: 'same-origin', cache: 'no-store' }));
      }
    })(),
  );
});

/** Answer a page load of a known SPA path from the stored shell, and refresh the shell in the background. */
async function shellResponse(event, url) {
  const cache = await caches.open(SHELL_CACHE);
  const [paths, shell] = await Promise.all([readPaths(cache), cache.match(SHELL_KEY)]);
  if (!shell || !paths.has(url.pathname)) return fetch(event.request);
  event.waitUntil(
    (async () => {
      const fresh = await fetch(event.request);
      if (!(await storeIfShell(cache, fresh))) {
        paths.delete(url.pathname);
        await writePaths(cache, paths);
      }
    })().catch(() => undefined),
  );
  return shell;
}

/** A hashed build file: from the cache, or from the network and then kept. */
async function assetResponse(request) {
  const cache = await caches.open(ASSET_CACHE);
  const stored = await cache.match(request);
  if (stored) return stored;
  const response = await fetch(request);
  if (response.ok) {
    await cache.put(request, response.clone());
    const keys = await cache.keys();
    for (const old of keys.slice(0, Math.max(0, keys.length - MAX_ASSETS))) await cache.delete(old);
  }
  return response;
}

self.addEventListener('fetch', (event) => {
  const request = event.request;
  if (request.method !== 'GET') return;
  const url = new URL(request.url);
  if (url.origin !== self.location.origin) return;
  if (request.mode === 'navigate' && url.search === '') {
    // Not (yet) known as an SPA path: leave the page load to the browser (the existing app, the public site).
    if (knownPaths !== undefined && !knownPaths.has(url.pathname)) return;
    event.respondWith(shellResponse(event, url));
  } else if (url.pathname.startsWith('/spa-assets/')) {
    event.respondWith(assetResponse(request));
  }
});
