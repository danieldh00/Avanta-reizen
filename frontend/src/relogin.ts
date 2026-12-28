import { readonly, ref } from 'vue';

/**
 * The session ended while there is work on the screen: the request that found out waits here until the user logged in
 * again in the dialog (SessionDialog in CrmLayout), so nothing typed is lost. Module state on purpose: the HTTP client
 * asks and the dialog answers.
 */
const asking = ref(false);
let waiting: Promise<boolean> | null = null;
let settle: ((loggedIn: boolean) => void) | null = null;
let postponed = false;

/** Whether the dialog is open. */
export const loginQuestion = readonly(asking);

/**
 * Asks to log in again; true when that worked and the request can be sent again. Requests that fail at the same time
 * share one question. After "Later" only a request the user starts (`byUser`) asks again.
 */
export function askLogin(byUser: boolean): Promise<boolean> {
  if (waiting !== null) return waiting;
  if (postponed && !byUser) return Promise.resolve(false);
  asking.value = true;
  waiting = new Promise((resolve) => {
    settle = resolve;
  });
  return waiting;
}

/** The answer of the dialog: logged in again, or not now. */
export function answerLogin(loggedIn: boolean): void {
  postponed = !loggedIn;
  asking.value = false;
  settle?.(loggedIn);
  settle = null;
  waiting = null;
}

/** The session is given up for the login screen: a waiting request stops, and a next ended session asks again. */
export function resetLogin(): void {
  answerLogin(false);
  postponed = false;
}
