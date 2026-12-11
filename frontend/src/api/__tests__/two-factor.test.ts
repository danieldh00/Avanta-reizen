import { afterEach, describe, expect, it, vi } from 'vitest';
import { api } from '../http';
import {
  completeLogin,
  confirmPassword,
  confirmTwoFactor,
  disableTwoFactor,
  passwordRecentlyConfirmed,
  recoveryCodes,
  regenerateRecoveryCodes,
  startTwoFactor,
  svgDataUrl,
  twoFactorSetup,
} from '../two-factor';

describe('two-factor api', () => {
  afterEach(() => {
    vi.restoreAllMocks();
  });

  it('sends the code without spaces, or the trimmed recovery code', async () => {
    const request = vi.spyOn(api, 'request').mockResolvedValue(undefined);
    await completeLogin({ code: '123 456' });
    expect(request).toHaveBeenLastCalledWith(
      '/api/auth/two-factor-challenge',
      expect.objectContaining({ body: { code: '123456' }, handleUnauthorized: false }),
    );
    await completeLogin({ recoveryCode: ' abc-def ' });
    expect(request).toHaveBeenLastCalledWith(
      '/api/auth/two-factor-challenge',
      expect.objectContaining({ body: { recovery_code: 'abc-def' } }),
    );
  });

  it('checks and confirms the password', async () => {
    const request = vi.spyOn(api, 'request').mockResolvedValueOnce({ confirmed: true }).mockResolvedValueOnce('');
    await expect(passwordRecentlyConfirmed()).resolves.toBe(true);
    await confirmPassword('geheim');
    expect(request).toHaveBeenLastCalledWith(
      '/api/auth/user/confirm-password',
      expect.objectContaining({ method: 'POST', body: { password: 'geheim' } }),
    );
  });

  it('sets up with the QR code and secret, then confirms with a code', async () => {
    const request = vi
      .spyOn(api, 'request')
      .mockResolvedValueOnce('')
      .mockResolvedValueOnce({ svg: '<svg/>', url: 'otpauth://x' })
      .mockResolvedValueOnce({ secretKey: 'ABCD' })
      .mockResolvedValueOnce('');
    await startTwoFactor();
    await expect(twoFactorSetup()).resolves.toEqual({ svg: '<svg/>', secret: 'ABCD' });
    await confirmTwoFactor('12 34 56');
    expect(request).toHaveBeenLastCalledWith(
      '/api/auth/user/confirmed-two-factor-authentication',
      expect.objectContaining({ body: { code: '123456' } }),
    );
  });

  it('shows, renews and switches off', async () => {
    const request = vi
      .spyOn(api, 'request')
      .mockResolvedValueOnce(['a', 'b'])
      .mockResolvedValueOnce('')
      .mockResolvedValueOnce(['c'])
      .mockResolvedValueOnce('');
    await expect(recoveryCodes()).resolves.toEqual(['a', 'b']);
    await expect(regenerateRecoveryCodes()).resolves.toEqual(['c']);
    await disableTwoFactor();
    expect(request).toHaveBeenLastCalledWith(
      '/api/auth/user/two-factor-authentication',
      expect.objectContaining({ method: 'DELETE' }),
    );
  });

  it('turns the SVG into an image address', () => {
    expect(svgDataUrl('<svg/>')).toBe(`data:image/svg+xml;base64,${btoa('<svg/>')}`);
  });
});
