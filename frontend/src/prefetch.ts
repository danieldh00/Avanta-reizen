// Second entry of index.html, run before the main bundle has arrived: start the session check right away
// (see api/session-prefetch.ts).
import { startSessionPrefetch } from './api/session-prefetch';

startSessionPrefetch(window.location.pathname);
