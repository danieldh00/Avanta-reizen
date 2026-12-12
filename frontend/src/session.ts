import { ref, type Ref } from 'vue';
import { z } from 'zod';
import { ApiError } from './api/errors';
import { api } from './api/http';
import { SESSION_PATH, takeSessionPrefetch } from './api/session-prefetch';

/**
 * The logged-in user as GET /api/user returns it. `permissions` holds the right keys (see permissions.ts);
 * `trip_scoped` means the rights only cover the user's own trips (tour leader), which the server filters.
 */
export const sessionUserSchema = z.object({
  id: z.uuid(),
  name: z.string(),
  email: z.email(),
  role: z.string().nullable(),
  role_label: z.string().nullable(),
  permissions: z.array(z.string()),
  trip_scoped: z.boolean(),
  two_factor_enabled: z.boolean(),
  /** The setting makes 2FA mandatory for this user; without it the server only answers the setup routes. */
  two_factor_required: z.boolean(),
});

export type SessionUser = z.infer<typeof sessionUserSchema>;

const user: Ref<SessionUser | null> = ref(null);
let loaded = false;

/**
 * The current user, loaded once per page load; null when not logged in (401). The first check uses the request that
 * src/prefetch.ts started when the page loaded (CRM paths only).
 */
export async function ensureSession(): Promise<SessionUser | null> {
  if (loaded) return user.value;
  try {
    user.value = await api.request(SESSION_PATH, {
      schema: sessionUserSchema,
      handleUnauthorized: false,
      sentRequest: takeSessionPrefetch(),
    });
  } catch (error) {
    if (!(error instanceof ApiError) || error.status !== 401) throw error;
    user.value = null;
  }
  loaded = true;
  return user.value;
}

/** Forget the user (after logout or a 401), so the next private route checks again. */
export function clearSession(): void {
  user.value = null;
  loaded = false;
}

/** Show a change of the two-factor state at once (Mijn account), without reloading the session. */
export function setSessionTwoFactor(enabled: boolean): void {
  if (user.value) user.value = { ...user.value, two_factor_enabled: enabled };
}

/** Show a changed name at once (Mijn account), without reloading the session. */
export function renameSessionUser(name: string): void {
  if (user.value) user.value = { ...user.value, name };
}

export function useSession(): { user: Readonly<Ref<SessionUser | null>> } {
  return { user };
}
