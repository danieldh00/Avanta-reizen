import { z } from 'zod/mini';
import { api } from './http';

/**
 * Participant lists (/api/deelnemerslijsten, right `export.deelnemers`): per departure an Excel file (.xlsx, never CSV).
 * A trip leader only gets their own departures with the limited list; the server checks every category and right, the
 * SPA only shows the categories the user may choose.
 */

export const categorySlugs = ['identiteit', 'gezondheid', 'religie'] as const;
export type CategorySlug = (typeof categorySlugs)[number];

export const participantListsSchema = z.object({
  items: z.array(
    z.object({
      id: z.uuid(),
      title: z.string(),
      code: z.nullable(z.string()),
      departure_date: z.string(),
      participant_count: z.int(),
      in_window: z.boolean(),
      categories: z.array(z.enum(categorySlugs)),
    }),
  ),
  earlier: z.boolean(),
  limited: z.boolean(),
  window: z.nullable(z.string()),
  categories: z.array(z.object({ slug: z.enum(categorySlugs), label: z.string() })),
});

export type ParticipantLists = z.infer<typeof participantListsSchema>;
export type ParticipantListTrip = ParticipantLists['items'][number];

/** GET /api/deelnemerslijsten; `earlier` asks for the trips that ended longer ago (office only). */
export function listParticipantLists(earlier = false): Promise<ParticipantLists> {
  return api.request(`/api/deelnemerslijsten${earlier ? '?eerder=1' : ''}`, { schema: participantListsSchema });
}

/** Address of the Excel file of one departure with the chosen categories; the browser downloads it with the session. */
export function participantListUrl(tripId: string, chosen: readonly CategorySlug[]): string {
  const query = chosen.map((slug) => `${slug}=1`).join('&');
  return `/api/deelnemerslijsten/${tripId}.xlsx${query === '' ? '' : `?${query}`}`;
}
