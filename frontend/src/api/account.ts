import { z } from 'zod/mini';
import { api } from './http';

/**
 * The user's own account: forgotten password (public, the token from the mail is the proof) and Mijn account
 * (logged in). Every new password ends the other sessions and sends a security mail; the server decides that.
 */

const messageSchema = z.object({ message: z.string() });

export interface NewPassword {
  email: string;
  token: string;
  password: string;
  confirmation: string;
}

/** Ask for a reset link. The answer is the same whether the address exists or not. */
export async function requestPasswordReset(email: string): Promise<string> {
  const response = await api.request('/api/auth/wachtwoord-vergeten', {
    method: 'POST',
    body: { email: email.trim() },
    schema: messageSchema,
    handleUnauthorized: false,
  });
  return response.message;
}

/** Set a new password with the token from the reset mail. */
export async function resetPassword(input: NewPassword): Promise<string> {
  const response = await api.request('/api/auth/wachtwoord-herstellen', {
    method: 'POST',
    body: {
      email: input.email,
      token: input.token,
      password: input.password,
      password_confirmation: input.confirmation,
    },
    schema: messageSchema,
    handleUnauthorized: false,
  });
  return response.message;
}

/** Change the display name; returns the name as stored. */
export async function updateAccountName(name: string): Promise<string> {
  const response = await api.request('/api/account', {
    method: 'PATCH',
    body: { name },
    schema: z.object({ data: z.object({ name: z.string() }) }),
  });
  return response.data.name;
}

/** Change the password; needs the current one. The current session stays logged in. */
export async function changePassword(input: {
  current: string;
  password: string;
  confirmation: string;
}): Promise<string> {
  const response = await api.request('/api/account/wachtwoord', {
    method: 'PUT',
    body: { current_password: input.current, password: input.password, password_confirmation: input.confirmation },
    schema: messageSchema,
  });
  return response.message;
}

/** End every session of the user, this one included (204). */
export async function logoutEverywhere(): Promise<void> {
  await api.request('/api/account/overal-uitloggen', { method: 'POST', schema: z.undefined() });
}
