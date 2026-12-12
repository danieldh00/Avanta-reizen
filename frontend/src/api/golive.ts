import { z } from 'zod';
import { api } from './http';

/** Beheer > Livegang-controle (right "systeem"): what the application can check itself before the go-live. */

export const goLiveSchema = z.object({
  open: z.number().int(),
  groups: z.array(
    z.object({
      title: z.string(),
      checks: z.array(
        z.object({
          label: z.string(),
          state: z.enum(['klaar', 'open', 'handmatig', 'later']),
          state_label: z.string(),
          detail: z.string(),
          href: z.string().nullable(),
        }),
      ),
    }),
  ),
});

export type GoLiveResult = z.infer<typeof goLiveSchema>;
export type GoLiveLine = GoLiveResult['groups'][number]['checks'][number];

/** GET /api/beheer/livegang */
export function getGoLiveCheck(): Promise<GoLiveResult> {
  return api.request('/api/beheer/livegang', { schema: goLiveSchema });
}
