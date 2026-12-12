import { z } from 'zod/mini';
import { api } from './http';

/**
 * Beheer > Instellingen > Toegang en beveiliging > Captcha (right "systeem"): whether the captcha is in use, the last
 * outcomes (never tokens or addresses) and the check of the stored secret at Google.
 */

export const captchaStatusSchema = z.object({
  active: z.boolean(),
  recent: z.array(
    z.object({
      at: z.string(),
      form: z.string(),
      outcome: z.string(),
      label: z.string(),
      score: z.nullable(z.number()),
    }),
  ),
});

const secretCheckSchema = z.object({
  result: z.enum(['ok', 'invalid', 'unreachable', 'not_set']),
  message: z.string(),
});

export type CaptchaStatus = z.infer<typeof captchaStatusSchema>;
export type CaptchaEvent = CaptchaStatus['recent'][number];
export type SecretCheck = z.infer<typeof secretCheckSchema>;

/** GET /api/beheer/captcha */
export function getCaptchaStatus(): Promise<CaptchaStatus> {
  return api.request('/api/beheer/captcha', { schema: captchaStatusSchema });
}

/** POST /api/beheer/captcha/controleren: asks Google whether it knows the stored secret (at most 10 per 10 minutes). */
export function checkCaptchaSecret(): Promise<SecretCheck> {
  return api.request('/api/beheer/captcha/controleren', { method: 'POST', schema: secretCheckSchema });
}
