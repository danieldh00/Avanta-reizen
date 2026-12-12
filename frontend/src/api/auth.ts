import { z } from 'zod/mini';
import { api } from './http';

/**
 * Logging in and out against Fortify under /api/auth. The CSRF cookie is fetched by the HTTP client before the first
 * mutating request; after login Laravel starts a new session, so the caller reloads the current user.
 */

export interface Credentials {
  email: string;
  password: string;
  /** "Ingelogd blijven"; the API ignores it for users with rights on special personal data. */
  remember: boolean;
}

const loginResponseSchema = z.object({ two_factor: z.boolean() });

/**
 * Log in. Throws ApiValidationError (422) with a message on the email field when the credentials are wrong. Resolves
 * to true when the user has two-factor authentication: then the code comes next (completeLogin in two-factor.ts).
 */
export async function login(credentials: Credentials): Promise<boolean> {
  const response = await api.request('/api/auth/login', {
    method: 'POST',
    body: { email: credentials.email.trim(), password: credentials.password, remember: credentials.remember },
    schema: loginResponseSchema,
    handleUnauthorized: false,
  });
  return response.two_factor;
}

/** Log out and end the session on the server (204). */
export async function logout(): Promise<void> {
  await api.request('/api/auth/logout', { method: 'POST', schema: z.undefined(), handleUnauthorized: false });
}
