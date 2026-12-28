import { onScopeDispose, readonly, ref } from 'vue';
import type { RouteLocationNormalized } from 'vue-router';
import { LOGIN_ROUTE } from '@/router/guard';

/**
 * Work that is not saved yet. A panel with a form reports it with `useUnsavedChanges`; closing the panel, opening
 * another record or another screen then first asks (UnsavedDialog in AppShell), and leaving the page makes the browser
 * ask. Module state on purpose: the router guard and the dialog need the same list.
 */
const sources = new Set<() => boolean>();
const asking = ref(false);
let answer: ((leave: boolean) => void) | null = null;

/** Whether any open panel holds work that is not saved. */
export const hasUnsaved = (): boolean => [...sources].some((changed) => changed());

function beforeUnload(event: BeforeUnloadEvent): void {
  if (hasUnsaved()) event.preventDefault();
}

/**
 * Reports whether this panel holds unsaved work, as long as it is open. Call the returned function when the record is
 * created or removed, just before the panel closes itself: then there is nothing left to ask.
 */
export function useUnsavedChanges(changed: () => boolean): () => void {
  const release = (): void => {
    sources.delete(changed);
    if (sources.size === 0) window.removeEventListener('beforeunload', beforeUnload);
  };
  if (sources.size === 0) window.addEventListener('beforeunload', beforeUnload);
  sources.add(changed);
  onScopeDispose(release);
  return release;
}

/** Compares a form with how it looked when this was called: for a new record there is no saved version to compare. */
export function differsFromStart(form: () => unknown): () => boolean {
  const start = JSON.stringify(form());
  return () => JSON.stringify(form()) !== start;
}

/** Whether the dialog is open. */
export const unsavedQuestion = readonly(asking);

/** The choice in the dialog: leave (and lose the changes) or stay. */
export function answerUnsaved(leave: boolean): void {
  asking.value = false;
  answer?.(leave);
  answer = null;
}

/** Asks in the dialog whether to leave the unsaved work; true at once when there is none. */
export function confirmLeave(): boolean | Promise<boolean> {
  if (!hasUnsaved()) return true;
  // A second question while the dialog is open: the first one stays where it is.
  answer?.(false);
  asking.value = true;
  return new Promise((resolve) => {
    answer = resolve;
  });
}

/** Router guard: asks before a navigation that would close a panel with unsaved work. The login screen always opens. */
export function unsavedGuard(
  to: Pick<RouteLocationNormalized, 'path' | 'name'>,
  from: Pick<RouteLocationNormalized, 'path'>,
): boolean | Promise<boolean> {
  if (to.name === LOGIN_ROUTE) {
    // An expired session while the question is open: it must not come back after logging in again.
    if (asking.value) answerUnsaved(false);
    return true;
  }
  return to.path === from.path || confirmLeave();
}
