import { ref, type Ref } from 'vue';
import { z } from 'zod/mini';
import { ApiError } from './api/errors';
import { api } from './api/http';
import { SESSION_PATH } from './api/first-load-prefetch';

/**
 * The logged-in user as GET /api/user returns it. `permissions` holds the right keys (see permissions.ts);
 * `trip_scoped` means the rights only cover the user's own trips (tour leader), which the server filters.
 */
export const sessionUserSchema = z.object({
  id: z.uuid(),
  name: z.string(),
  // Any text: the server decides what an address is; a stricter check here would lock such a user out.
  email: z.string(),
  role: z.nullable(z.string()),
  role_label: z.nullable(z.string()),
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
 * The current user, loaded once per page load; null when not logged in (401). On the first load of a CRM page the
 * request is already on its way (api/first-load-prefetch.ts; api.request takes it).
 */
export async function ensureSession(): Promise<SessionUser | null> {
  if (loaded) return user.value;
  user.value = await readSession();
  loaded = true;
  return user.value;
}

/** Who is logged in according to the server, without changing the user this tab works with; null when nobody is. */
export async function readSession(): Promise<SessionUser | null> {
  try {
    return await api.request(SESSION_PATH, { schema: sessionUserSchema, handleUnauthorized: false });
  } catch (error) {
    if (error instanceof ApiError && error.status === 401) return null;
    throw error;
  }
}

/** Load the user again after logging in on top of an open screen: the screen stays, so the user is never null between. */
export async function refreshSession(): Promise<void> {
  user.value = await api.request(SESSION_PATH, { schema: sessionUserSchema, handleUnauthorized: false });
  loaded = true;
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
