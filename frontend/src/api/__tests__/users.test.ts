import { afterEach, describe, expect, it, vi } from 'vitest';
import { api } from '../http';
import {
  acceptInvite,
  changeUserEmail,
  inviteUser,
  listUsers,
  managedUserSchema,
  resendInvite,
  resetTwoFactor,
  setBlocked,
  updateUser,
} from '../users';

const USER = {
  id: '0b5e8f1c-3c3a-4f7e-9a51-2c9d6f0e4b11',
  name: 'Kim',
  email: 'kim@example.com',
  role: 'kantoor',
  role_label: 'Kantoor',
  guide_id: null,
  blocked: false,
  invite_pending: true,
  two_factor_enabled: false,
  last_login_at: null,
  created_at: '2026-12-11T09:00:00+01:00',
};

describe('users api', () => {
  afterEach(() => {
    vi.restoreAllMocks();
  });

  it('lists the users', async () => {
    const request = vi.spyOn(api, 'request').mockResolvedValueOnce({ data: [USER] });
    await expect(listUsers()).resolves.toEqual([USER]);
    expect(request).toHaveBeenCalledWith('/api/gebruikers', expect.anything());
  });

  it('invites with a trimmed name and address, and an empty role as null', async () => {
    const request = vi.spyOn(api, 'request').mockResolvedValueOnce({ data: USER });
    await inviteUser({ name: ' Kim ', email: ' kim@example.com ', role: '' });
    expect(request).toHaveBeenCalledWith(
      '/api/gebruikers',
      expect.objectContaining({ method: 'POST', body: { name: 'Kim', email: 'kim@example.com', role: null } }),
    );
  });

  it('changes name and role without the address', async () => {
    const request = vi.spyOn(api, 'request').mockResolvedValue({ data: USER });
    await updateUser(USER.id, { name: 'Kim', email: 'genegeerd@example.com', role: 'kantoor' });
    expect(request).toHaveBeenCalledWith(
      `/api/gebruikers/${USER.id}`,
      expect.objectContaining({ method: 'PATCH', body: { name: 'Kim', role: 'kantoor' } }),
    );
    const guide = '6f1d2c3b-4a5e-4f60-8a7b-9c0d1e2f3a4b';
    await updateUser(USER.id, { name: 'Kim', email: '', role: 'reisleider', guide });
    expect(request).toHaveBeenLastCalledWith(
      `/api/gebruikers/${USER.id}`,
      expect.objectContaining({ body: { name: 'Kim', role: 'reisleider', guide_id: guide } }),
    );
    // Another role or no choice: no link.
    await updateUser(USER.id, { name: 'Kim', email: '', role: 'kantoor', guide });
    expect(request).toHaveBeenLastCalledWith(
      `/api/gebruikers/${USER.id}`,
      expect.objectContaining({ body: { name: 'Kim', role: 'kantoor', guide_id: null } }),
    );
  });

  it('blocks, unblocks and sends a new invitation', async () => {
    const request = vi.spyOn(api, 'request').mockResolvedValue({ data: USER });
    await setBlocked(USER.id, true);
    await setBlocked(USER.id, false);
    await resendInvite(USER.id);
    expect(request.mock.calls.map((call) => call[0])).toEqual([
      `/api/gebruikers/${USER.id}/blokkeren`,
      `/api/gebruikers/${USER.id}/deblokkeren`,
      `/api/gebruikers/${USER.id}/uitnodiging`,
    ]);
  });

  it('changes the login address', async () => {
    const answer = { id: USER.id, email: 'nieuw@example.com', invite_pending: false };
    const request = vi.spyOn(api, 'request').mockResolvedValueOnce({ data: answer });
    await expect(changeUserEmail(USER.id, ' nieuw@example.com ')).resolves.toEqual(answer);
    expect(request).toHaveBeenCalledWith(
      `/api/gebruikers/${USER.id}/e-mailadres`,
      expect.objectContaining({ method: 'PUT', body: { email: 'nieuw@example.com' } }),
    );
  });

  it('accepts an address the browser check finds odd, so one user never hides the list', () => {
    expect(managedUserSchema.parse({ ...USER, email: 'kim@intranet' }).email).toBe('kim@intranet');
  });

  it('accepts an invitation and returns the message', async () => {
    const request = vi.spyOn(api, 'request').mockResolvedValueOnce({ message: 'Klaar' });
    await expect(
      acceptInvite({ email: 'kim@example.com', token: 't', password: 'p', confirmation: 'p' }),
    ).resolves.toBe('Klaar');
    expect(request).toHaveBeenCalledWith(
      '/api/auth/uitnodiging',
      expect.objectContaining({
        body: { email: 'kim@example.com', token: 't', password: 'p', password_confirmation: 'p' },
        handleUnauthorized: false,
      }),
    );
  });

  it('switches off 2FA of another user', async () => {
    const request = vi.spyOn(api, 'request').mockResolvedValueOnce({ data: USER });
    await expect(resetTwoFactor(USER.id)).resolves.toEqual(USER);
    expect(request).toHaveBeenCalledWith(
      `/api/gebruikers/${USER.id}/tweestapsverificatie-uitzetten`,
      expect.objectContaining({ method: 'POST' }),
    );
  });
});
