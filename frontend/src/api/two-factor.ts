import { z } from 'zod/mini';
import { api } from './http';

/**
 * Two-factor authentication against Fortify under /api/auth: the code after the password at login, and in Mijn
 * account setting it up (QR code, confirming with a first code), the recovery codes and switching it off. Setting up,
 * switching off and showing the codes need a password confirmation of at most 15 minutes old (423 otherwise).
 */

const anyBody = z.unknown();
const qrSchema = z.object({ svg: z.string(), url: z.string() });
const secretSchema = z.object({ secretKey: z.string() });
const recoveryCodesSchema = z.array(z.string());
const passwordStatusSchema = z.object({ confirmed: z.boolean() });

/** The code from the authenticator app, or a recovery code, after the password. */
export async function completeLogin(input: { code: string } | { recoveryCode: string }): Promise<void> {
  const body = 'code' in input ? { code: input.code.replace(/\s/g, '') } : { recovery_code: input.recoveryCode.trim() };
  await api.request('/api/auth/two-factor-challenge', {
    method: 'POST',
    body,
    schema: z.undefined(),
    handleUnauthorized: false,
  });
}

/** Whether the password was confirmed recently enough for the 2FA settings. */
export async function passwordRecentlyConfirmed(): Promise<boolean> {
  const status = await api.request('/api/auth/user/confirmed-password-status', { schema: passwordStatusSchema });
  return status.confirmed;
}

/** Confirms the password (valid for 15 minutes). Throws ApiValidationError (422) when it is wrong. */
export async function confirmPassword(password: string): Promise<void> {
  await api.request('/api/auth/user/confirm-password', { method: 'POST', body: { password }, schema: anyBody });
}

/** Starts the setup: a new secret, not active until confirmed with a first code. */
export async function startTwoFactor(): Promise<void> {
  await api.request('/api/auth/user/two-factor-authentication', { method: 'POST', schema: anyBody });
}

/** The QR code (SVG markup) and the secret key, for the authenticator app. */
export async function twoFactorSetup(): Promise<{ svg: string; secret: string }> {
  const [qr, secret] = await Promise.all([
    api.request('/api/auth/user/two-factor-qr-code', { schema: qrSchema }),
    api.request('/api/auth/user/two-factor-secret-key', { schema: secretSchema }),
  ]);
  return { svg: qr.svg, secret: secret.secretKey };
}

/** Confirms the setup with a first code; from then on login asks for a code. */
export async function confirmTwoFactor(code: string): Promise<void> {
  await api.request('/api/auth/user/confirmed-two-factor-authentication', {
    method: 'POST',
    body: { code: code.replace(/\s/g, '') },
    schema: anyBody,
  });
}

export async function recoveryCodes(): Promise<string[]> {
  return api.request('/api/auth/user/two-factor-recovery-codes', { schema: recoveryCodesSchema });
}

/** New recovery codes; the old ones stop working. */
export async function regenerateRecoveryCodes(): Promise<string[]> {
  await api.request('/api/auth/user/two-factor-recovery-codes', { method: 'POST', schema: anyBody });
  return recoveryCodes();
}

export async function disableTwoFactor(): Promise<void> {
  await api.request('/api/auth/user/two-factor-authentication', { method: 'DELETE', schema: anyBody });
}

/** The QR code as an image address (the SPA's CSP allows data: images, never inline markup). */
export function svgDataUrl(svg: string): string {
  return `data:image/svg+xml;base64,${btoa(svg)}`;
}
