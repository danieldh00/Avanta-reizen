/*
 * Service worker of the CRM (SPA). It keeps only the app shell on this device: index.html and the hashed files under
 * /spa-assets/ (bundles, CSS, fonts, images of the build). It never stores API answers, uploads or anything else with
 * personal data: requests to /api, /sanctum and every other path are not touched at all.
 *
 * How it works:
 * - The SPA tells the worker on every full page load at which path it was loaded (message "spa-path"); during the
 *   strangler phase nginx decides per path which stack answers, so the worker only learns paths that really are the
 *   SPA and leaves every other page (the existing app, the public site) alone.
 * - Opening such a path again: the worker asks the network first. Only when that fails, answers with a server error or
 *   takes longer than NETWORK_WAIT_MS does the page open from the stored shell. Is the answer no longer the SPA (the
 *   path went back to the existing app), the path is forgotten.
 * - A shell is only stored once every /spa-assets/ file it names is in the asset cache, so a stored shell can always
 *   start, also when the server no longer has the files of that release. It keeps the headers of the server
 *   (Content-Security-Policy, X-Frame-Options): a page from a worker has only the headers of this answer.
 * - /spa-assets/ files are immutable (their name holds a hash): cache first. A screen of an older release whose file is
 *   gone makes the SPA load the page again (router onError); it first asks the worker to store the current shell
 *   (message "refresh-shell"), so that page load gets the new release.
 * - A new version of this file replaces the old one at once (skipWaiting, clients.claim); the caches carry a version.
 */
const VERSION = 'v2';
const SHELL_CACHE = `avanta-shell-${VERSION}`;
const ASSET_CACHE = `avanta-assets-${VERSION}`;
const SHELL_KEY = '/__avanta-shell';
const PATHS_KEY = '/__avanta-spa-paths';
const MAX_PATHS = 200;
const MAX_ASSETS = 300;
const NETWORK_WAIT_MS = 4000;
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

/** Whether an answer is index.html of the SPA; gives its text, or undefined. */
async function shellText(response) {
  if (!response.ok || response.redirected) return undefined;
  const text = await response.clone().text();
  return text.includes(SPA_MARKER) ? text : undefined;
}

/** Store the shell with the headers of the server, after the files it needs to start; without all of them, not at all. */
async function storeShell(cache, response, text) {
  const assets = await caches.open(ASSET_CACHE);
  const paths = new Set([...text.matchAll(/(?:href|src)="(\/spa-assets\/[^"]+)"/g)].map((match) => match[1]));
  const stored = await Promise.all([...paths].map((path) => keepAsset(assets, path)));
  if (stored.includes(false)) return;
  const headers = new Headers(response.headers);
  // The text is already unpacked, so these two no longer fit it.
  headers.delete('Content-Encoding');
  headers.delete('Content-Length');
  await cache.put(SHELL_KEY, new Response(text, { headers }));
}

/** Have one build file in the cache; false when the server does not have it. */
async function keepAsset(assets, path) {
  if (await assets.match(path)) return true;
  const response = await fetch(path);
  if (response.ok) await assets.put(path, response);
  return response.ok;
}

/** Fetch the current shell and store it. */
async function refreshShell(cache) {
  const response = await fetch('/app', { credentials: 'same-origin', cache: 'no-store' });
  const text = await shellText(response);
  if (text !== undefined) await storeShell(cache, response, text);
}

self.addEventListener('message', (event) => {
  const data = event.data;
  // The SPA is about to load the page again because a file of an older release is gone: store the current shell
  // first, so that page load gets the new release instead of the same older shell. Answers on the given port.
  if (data && data.type === 'refresh-shell') {
    event.waitUntil(
      (async () => {
        await refreshShell(await caches.open(SHELL_CACHE));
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
      if (!(await cache.match(SHELL_KEY))) await refreshShell(cache);
    })(),
  );
});

/** Answer a page load of a known SPA path: from the network, and from the stored shell when that does not work. */
async function shellResponse(event, url) {
  const cache = await caches.open(SHELL_CACHE);
  const [paths, shell] = await Promise.all([readPaths(cache), cache.match(SHELL_KEY)]);
  const network = fetch(event.request);
  if (!shell || !paths.has(url.pathname)) return network;
  event.waitUntil(network.then((fresh) => learn(cache, paths, url.pathname, fresh.clone())).catch(() => undefined));
  const waited = new Promise((resolve) => {
    setTimeout(resolve, NETWORK_WAIT_MS);
  });
  const answer = await Promise.race([network.catch(() => undefined), waited]);
  return answer === undefined || answer.status >= 500 ? shell : answer;
}

/** What a fresh answer teaches: a newer shell to store, or a path that is no longer the SPA. */
async function learn(cache, paths, path, fresh) {
  // An error of the server says nothing about whose path it is.
  if (fresh.status >= 500) return;
  const text = await shellText(fresh);
  if (text !== undefined) {
    await storeShell(cache, fresh, text);
    return;
  }
  paths.delete(path);
  await writePaths(cache, paths);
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
