import type { App } from 'vue';
import type { Router } from 'vue-router';
import { reportClientError, type ClientErrorReport } from './api/system';
import { ApiError } from './api/errors';
import { activeToasts, showToast } from './components/toast';

/**
 * Errors that no screen caught (Vue errorHandler, window `error`, unhandled promise): the user gets an error toast (one at a time) and
 * the API log gets a short report (kind of error, message, route name; never form data or the URL with its ids).
 * At most MAX_REPORTS per page load, so a screen that throws in a loop does not flood the log.
 */
export const UNCAUGHT_ERROR_MESSAGE = 'Er ging iets mis. Probeer het opnieuw of ververs de pagina.';
const MAX_REPORTS = 5;
const MAX_MESSAGE = 500;

let reportsSent = 0;

/** Reset the counter (tests only). */
export function resetErrorReporting(): void {
  reportsSent = 0;
}

/** The parts of an error that may go to the log. */
export function describeError(error: unknown): Pick<ClientErrorReport, 'name' | 'message'> {
  if (error instanceof Error) {
    const name = /^[A-Za-z][A-Za-z0-9_.]*$/.test(error.name) ? error.name.slice(0, 100) : 'Error';
    return { name, message: (error.message || name).slice(0, MAX_MESSAGE) };
  }
  return { name: 'Error', message: String(error).slice(0, MAX_MESSAGE) || 'Onbekende fout' };
}

/** The route name only (never the path, which can hold ids), in the form the API accepts. */
function routeName(router: Router): string | null {
  const name = router.currentRoute.value.name;
  return typeof name === 'string' && /^[a-z0-9][a-z0-9.-]*$/.test(name) ? name.slice(0, 100) : null;
}

/** Show the toast once and send the report; a failing report is dropped on purpose (no loop of errors). */
export function handleUncaughtError(error: unknown, source: ClientErrorReport['source'], router: Router): void {
  // An API answer (401, 403, 429, …) is not a bug in the SPA; the screen or the router shows it.
  if (error instanceof ApiError) return;
  // One toast at a time: while it is open, a next error does not stack another one.
  if (!activeToasts.value.some((toast) => toast.message === UNCAUGHT_ERROR_MESSAGE)) {
    showToast(UNCAUGHT_ERROR_MESSAGE, 'error');
  }
  if (reportsSent >= MAX_REPORTS) return;
  reportsSent++;
  reportClientError({ ...describeError(error), route: routeName(router), source }).catch(() => undefined);
}

/** Install the handlers on the app and on window (once, in main.ts). */
export function installErrorReporting(app: App, router: Router): void {
  app.config.errorHandler = (error) => {
    // Vue stops logging once an errorHandler is set; keep the stack visible while developing.
    // eslint-disable-next-line no-console
    if (import.meta.env.DEV) console.error(error);
    handleUncaughtError(error, 'vue', router);
  };
  window.addEventListener('error', (event) => {
    // Without an error object it is browser noise (ResizeObserver loop, a cross-origin "Script error." from an
    // extension), not a bug in the SPA: no toast and no report.
    if (event.error === null || event.error === undefined) return;
    handleUncaughtError(event.error, 'window', router);
  });
  window.addEventListener('unhandledrejection', (event) => {
    handleUncaughtError(event.reason, 'promise', router);
  });
}
