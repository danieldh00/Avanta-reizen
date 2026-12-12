import { beforeEach, describe, expect, it, vi } from 'vitest';
import { ApiError } from '@/api/errors';
import { clearSession, ensureSession, useSession } from '@/session';

const request = vi.hoisted(() => vi.fn());
vi.mock('@/api/http', () => ({ api: { request } }));

const USER = {
  id: '0b5e8f1c-3c3a-4f7e-9a51-2c9d6f0e4b11',
  name: 'Test',
  email: 'test@example.com',
  role: 'kantoor',
  role_label: 'Kantoor',
  permissions: ['reizen'],
  trip_scoped: false,
  two_factor_enabled: false,
  two_factor_required: false,
};

describe('session', () => {
  beforeEach(() => {
    request.mockReset();
    clearSession();
  });

  it('loads the user once per page load', async () => {
    request.mockResolvedValue(USER);

    await expect(ensureSession()).resolves.toEqual(USER);
    await ensureSession();

    expect(request).toHaveBeenCalledOnce();
    expect(useSession().user.value).toEqual(USER);
  });

  it('treats a 401 as not logged in', async () => {
    request.mockRejectedValueOnce(new ApiError(401, 'Unauthenticated.'));
    await expect(ensureSession()).resolves.toBeNull();
  });

  it('rethrows other errors', async () => {
    request.mockRejectedValueOnce(new ApiError(500, 'Fout'));
    await expect(ensureSession()).rejects.toThrow('Fout');
  });

  it('checks again after clearSession', async () => {
    request.mockResolvedValue(USER);
    await ensureSession();
    clearSession();
    expect(useSession().user.value).toBeNull();
    await ensureSession();
    expect(request).toHaveBeenCalledTimes(2);
  });
});
