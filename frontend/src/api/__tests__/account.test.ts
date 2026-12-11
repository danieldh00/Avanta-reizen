import { afterEach, describe, expect, it, vi } from 'vitest';
import { changePassword, logoutEverywhere, requestPasswordReset, resetPassword, updateAccountName } from '../account';
import { api } from '../http';

describe('account api', () => {
  afterEach(() => {
    vi.restoreAllMocks();
  });

  it('asks for a reset link with a trimmed address', async () => {
    const request = vi.spyOn(api, 'request').mockResolvedValueOnce({ message: 'Verstuurd' });
    await expect(requestPasswordReset(' kim@example.com ')).resolves.toBe('Verstuurd');
    expect(request).toHaveBeenCalledWith(
      '/api/auth/wachtwoord-vergeten',
      expect.objectContaining({ method: 'POST', body: { email: 'kim@example.com' }, handleUnauthorized: false }),
    );
  });

  it('sets a new password with the token', async () => {
    const request = vi.spyOn(api, 'request').mockResolvedValueOnce({ message: 'Klaar' });
    await expect(
      resetPassword({ email: 'kim@example.com', token: 'abc', password: 'a', confirmation: 'b' }),
    ).resolves.toBe('Klaar');
    expect(request).toHaveBeenCalledWith(
      '/api/auth/wachtwoord-herstellen',
      expect.objectContaining({
        body: { email: 'kim@example.com', token: 'abc', password: 'a', password_confirmation: 'b' },
      }),
    );
  });

  it('changes the name and the password, and logs out everywhere', async () => {
    const request = vi
      .spyOn(api, 'request')
      .mockResolvedValueOnce({ data: { name: 'Kim' } })
      .mockResolvedValueOnce({ message: 'Gewijzigd' })
      .mockResolvedValueOnce(undefined);

    await expect(updateAccountName(' Kim ')).resolves.toBe('Kim');
    await expect(changePassword({ current: 'oud', password: 'nieuw', confirmation: 'nieuw' })).resolves.toBe(
      'Gewijzigd',
    );
    await logoutEverywhere();

    expect(request.mock.calls.map((call) => [call[0], call[1].method])).toEqual([
      ['/api/account', 'PATCH'],
      ['/api/account/wachtwoord', 'PUT'],
      ['/api/account/overal-uitloggen', 'POST'],
    ]);
    expect(request.mock.calls[1]?.[1]).toEqual(
      expect.objectContaining({ body: { current_password: 'oud', password: 'nieuw', password_confirmation: 'nieuw' } }),
    );
  });
});
