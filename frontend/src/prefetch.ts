// Second entry of index.html, run before the main bundle has arrived: start the session check and the first data of
// the screen right away (see api/first-load-prefetch.ts).
import { startFirstLoadPrefetch } from './api/first-load-prefetch';

startFirstLoadPrefetch(window.location, performance.now());
