import { readonly, shallowRef } from 'vue';
import type { Router } from 'vue-router';

/**
 * A page that could not be opened at all: the very first navigation failed (the API is down, too many requests), so
 * there is no screen to show the message in. App.vue then shows it full screen with "Opnieuw proberen".
 */
const failed = shallowRef<{ error: unknown; path: string } | null>(null);

export const failedNavigation = readonly(failed);

/** Remembers the failure when there is no screen yet; returns whether it did. */
export function firstNavigationFailed(router: Router, error: unknown, path: string): boolean {
  if (router.currentRoute.value.matched.length > 0) return false;
  failed.value = { error, path };
  return true;
}

/** Opens the page of the failed navigation again. */
export async function retryNavigation(router: Router): Promise<void> {
  const path = failed.value?.path;
  if (path === undefined) return;
  failed.value = null;
  // A second failure comes back through router.onError.
  await router.replace(path).catch(() => undefined);
}
