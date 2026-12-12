// Second entry of index.html, run before the main bundle has arrived: start the session check and the first data of
// the screen right away (see api/first-load-prefetch.ts), and show the skeleton of the CRM shell (boot-shell.css).
import { startFirstLoadPrefetch } from './api/first-load-prefetch';
import { bootShellKind } from './boot-shell';

startFirstLoadPrefetch(window.location, performance.now());
const kind = bootShellKind(window.location.pathname, window.localStorage);
if (kind !== undefined) document.documentElement.dataset.boot = kind;
