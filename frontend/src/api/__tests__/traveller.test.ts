import { afterEach, describe, expect, it, vi } from 'vitest';
import { ApiError } from '../errors';
import { api } from '../http';
import {
  changeTravellerPassword,
  checkTravellerCode,
  confirmTraveller,
  forgotTravellerPassword,
  getTravellerMe,
  listTravellerTrips,
  loginTraveller,
  onTravellerUnauthorized,
  logoutTraveller,
  registerTraveller,
  requestTravellerCode,
  resetTravellerPassword,
  travellerExportUrl,
} from '../traveller';

describe('traveller api', () => {
  afterEach(() => {
    vi.restoreAllMocks();
  });

  it('posts the account forms to /api/reiziger without the CRM redirect on 401', async () => {
    const request = vi.spyOn(api, 'request').mockResolvedValue({ message: 'ok' });
    await registerTraveller({ email: 'kim@example.com', password: 'a', password_confirmation: 'a' });
    await confirmTraveller({ token: 't', password: 'a' });
    await loginTraveller({ email: 'kim@example.com', password: 'a' });
    await forgotTravellerPassword('kim@example.com');
    await resetTravellerPassword({ token: 't', password: 'a', password_confirmation: 'a' });
    await requestTravellerCode();
    await logoutTraveller();
    const paths = request.mock.calls.map((call) => call[0]);
    expect(paths).toEqual([
      '/api/reiziger/registreren',
      '/api/reiziger/bevestigen',
      '/api/reiziger/inloggen',
      '/api/reiziger/wachtwoord-vergeten',
      '/api/reiziger/wachtwoord-herstellen',
      '/api/reiziger/code',
      '/api/reiziger/uitloggen',
    ]);
    for (const call of request.mock.calls) expect(call[1]).toMatchObject({ method: 'POST', handleUnauthorized: false });
  });

  it('answers null for a missing session and rethrows other errors', async () => {
    const request = vi.spyOn(api, 'request');
    request.mockRejectedValueOnce(new ApiError(401, 'Niet ingelogd.'));
    await expect(getTravellerMe()).resolves.toBeNull();
    request.mockRejectedValueOnce(new ApiError(500, 'Fout.'));
    await expect(getTravellerMe()).rejects.toBeInstanceOf(ApiError);
    request.mockResolvedValueOnce({ email: 'kim@example.com', created_at: 'x', step_up_until: null });
    await expect(getTravellerMe()).resolves.toMatchObject({ email: 'kim@example.com' });
  });

  it('reports an ended session on a call inside the account, not when it only asks who is logged in', async () => {
    const ended = vi.fn();
    onTravellerUnauthorized(ended);
    const request = vi.spyOn(api, 'request').mockRejectedValue(new ApiError(401, 'Niet ingelogd.'));
    await getTravellerMe();
    await expect(loginTraveller({ email: 'kim@example.com', password: 'a' })).rejects.toThrow();
    expect(ended).not.toHaveBeenCalled();
    await expect(listTravellerTrips()).rejects.toThrow();
    expect(ended).toHaveBeenCalledTimes(1);
    request.mockRejectedValue(new ApiError(500, 'Fout.'));
    await expect(listTravellerTrips()).rejects.toThrow();
    expect(ended).toHaveBeenCalledTimes(1);
    onTravellerUnauthorized(null);
  });

  it('checks the code, changes the password and lists the trips', async () => {
    const request = vi.spyOn(api, 'request');
    request.mockResolvedValueOnce({ message: 'ok', step_up_until: '2026-12-12T10:00:00Z' });
    await expect(checkTravellerCode('123456')).resolves.toBe('2026-12-12T10:00:00Z');
    request.mockResolvedValueOnce({ message: 'Gewijzigd' });
    await expect(
      changeTravellerPassword({ current_password: 'a', password: 'b', password_confirmation: 'b' }),
    ).resolves.toBe('Gewijzigd');
    expect(request).toHaveBeenLastCalledWith('/api/reiziger/wachtwoord', expect.objectContaining({ method: 'PUT' }));
    request.mockResolvedValueOnce({ items: [] });
    await expect(listTravellerTrips()).resolves.toEqual({ items: [] });
    expect(travellerExportUrl).toMatch(/\.xlsx$/);
  });
});
