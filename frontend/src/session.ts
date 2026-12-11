import { ref, type Ref } from 'vue';
import { z } from 'zod';
import { ApiError } from './api/errors';
import { api } from './api/http';

/** The logged-in user as the SPA knows it. The endpoint follows in phase 0.7. */
export const sessionUserSchema = z.object({
  id: z.uuid(),
  name: z.string(),
  email: z.email(),
});

export type SessionUser = z.infer<typeof sessionUserSchema>;

const user: Ref<SessionUser | null> = ref(null);
let loaded = false;

/** The current user, loaded once per page load; null when not logged in (401). */
export async function ensureSession(): Promise<SessionUser | null> {
  if (loaded) return user.value;
  try {
    user.value = await api.request('/api/user', { schema: sessionUserSchema, handleUnauthorized: false });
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

export function useSession(): { user: Readonly<Ref<SessionUser | null>> } {
  return { user };
}
