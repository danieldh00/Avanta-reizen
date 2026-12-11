import { afterEach, describe, expect, it, vi } from 'vitest';
import { login, logout } from '../auth';
import { api } from '../http';

describe('auth api', () => {
  afterEach(() => {
    vi.restoreAllMocks();
  });

  it('posts the trimmed address, password and remember flag to the login endpoint', async () => {
    const request = vi.spyOn(api, 'request').mockResolvedValueOnce({ two_factor: false });

    await login({ email: ' kantoor@example.com ', password: 'geheim-wachtwoord', remember: true });

    expect(request).toHaveBeenCalledWith(
      '/api/auth/login',
      expect.objectContaining({
        method: 'POST',
        body: { email: 'kantoor@example.com', password: 'geheim-wachtwoord', remember: true },
        handleUnauthorized: false,
      }),
    );
  });

  it('posts to the logout endpoint and accepts an empty answer', async () => {
    const request = vi.spyOn(api, 'request').mockResolvedValueOnce(undefined);

    await logout();

    expect(request).toHaveBeenCalledWith('/api/auth/logout', expect.objectContaining({ method: 'POST' }));
  });
});
