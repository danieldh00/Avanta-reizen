import { z } from 'zod/mini';
import { api } from './http';

/**
 * User management (/api/gebruikers, right `gebruikers`) and accepting an invitation (/api/auth/uitnodiging).
 * The server checks every right and refuses changing one's own role, blocking oneself and removing the last
 * administrator; those refusals come back as field errors.
 */

export const managedUserSchema = z.object({
  id: z.uuid(),
  name: z.string(),
  // Any text: one address this check finds odd must not make the whole list fail.
  email: z.string(),
  role: z.nullable(z.string()),
  role_label: z.nullable(z.string()),
  guide_id: z.nullable(z.uuid()),
  blocked: z.boolean(),
  invite_pending: z.boolean(),
  two_factor_enabled: z.boolean(),
  last_login_at: z.nullable(z.string()),
  created_at: z.string(),
  /** Only in the answer to an invitation: false when no mail server is set, so nothing went out. */
  mail_sent: z.optional(z.boolean()),
});

export type ManagedUser = z.infer<typeof managedUserSchema>;

export const userListSchema = z.object({ data: z.array(managedUserSchema) });
const oneSchema = z.object({ data: managedUserSchema });

/**
 * The values of the user form; an empty role means no rights. `guide` links a trip leader to a guide profile (empty:
 * none); left out, the server keeps the current link.
 */
export interface UserInput {
  name: string;
  email: string;
  role: string;
  guide?: string;
}

/** The roles of the CRM, in the order of the role list in the old CRM. */
export const ROLE_OPTIONS = [
  { value: 'beheerder', label: 'Beheerder' },
  { value: 'kantoor', label: 'Kantoor' },
  { value: 'reisleider', label: 'Reisleider' },
  { value: 'boekhouding', label: 'Boekhouding' },
  { value: 'redacteur', label: 'Redacteur' },
] as const;

const roleOrNull = (role: string): string | null => (role === '' ? null : role);

export async function listUsers(): Promise<ManagedUser[]> {
  return (await api.request('/api/gebruikers', { schema: userListSchema })).data;
}

/** Creates the user and sends the invitation mail. */
export async function inviteUser(input: UserInput): Promise<ManagedUser> {
  const body = { name: input.name.trim(), email: input.email.trim(), role: roleOrNull(input.role) };
  return (await api.request('/api/gebruikers', { method: 'POST', body, schema: oneSchema })).data;
}

export async function updateUser(id: string, input: UserInput): Promise<ManagedUser> {
  const body = {
    name: input.name.trim(),
    role: roleOrNull(input.role),
    ...(input.guide === undefined
      ? {}
      : { guide_id: input.role === 'reisleider' && input.guide !== '' ? input.guide : null }),
  };
  return (await api.request(`/api/gebruikers/${id}`, { method: 'PATCH', body, schema: oneSchema })).data;
}

const emailChangeSchema = z.object({
  data: z.object({ id: z.uuid(), email: z.string(), invite_pending: z.boolean() }),
});

/** Gives a user another login address; the old address gets a mail, and every session of the user ends. */
export async function changeUserEmail(id: string, email: string): Promise<{ email: string; invite_pending: boolean }> {
  const request = { method: 'PUT', body: { email: email.trim() }, schema: emailChangeSchema } as const;
  return (await api.request(`/api/gebruikers/${id}/e-mailadres`, request)).data;
}

export async function setBlocked(id: string, blocked: boolean): Promise<ManagedUser> {
  const action = blocked ? 'blokkeren' : 'deblokkeren';
  return (await api.request(`/api/gebruikers/${id}/${action}`, { method: 'POST', schema: oneSchema })).data;
}

export async function resendInvite(id: string): Promise<ManagedUser> {
  return (await api.request(`/api/gebruikers/${id}/uitnodiging`, { method: 'POST', schema: oneSchema })).data;
}

/** Switches off two-factor authentication of another user (lost phone); they set it up again under Mijn account. */
export async function resetTwoFactor(id: string): Promise<ManagedUser> {
  return (
    await api.request(`/api/gebruikers/${id}/tweestapsverificatie-uitzetten`, { method: 'POST', schema: oneSchema })
  ).data;
}

/** The first password, with the token and address from the invitation link. */
export async function acceptInvite(input: {
  email: string;
  token: string;
  password: string;
  confirmation: string;
}): Promise<string> {
  const body = {
    email: input.email,
    token: input.token,
    password: input.password,
    password_confirmation: input.confirmation,
  };
  const response = await api.request('/api/auth/uitnodiging', {
    method: 'POST',
    body,
    schema: z.object({ message: z.string() }),
    handleUnauthorized: false,
  });
  return response.message;
}
