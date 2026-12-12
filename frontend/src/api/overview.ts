import { z } from 'zod/mini';
import { api } from './http';

/**
 * The overview of the CRM (/api/overzicht, any logged-in user): only the parts the role may see are filled in, the
 * others are null. A part that failed on the server is null too and named in `failed`; the rest still shows.
 */

const todoSchema = z.object({
  key: z.string(),
  label: z.string(),
  href: z.string(),
  count: z.nullable(z.int()),
  at_least: z.boolean(),
});

const departureSchema = z.object({
  id: z.uuid(),
  title: z.string(),
  code: z.nullable(z.string()),
  departure_date: z.string(),
  capacity: z.nullable(z.int()),
  fully_booked: z.boolean(),
  published: z.boolean(),
  booked: z.int(),
});

const activitySchema = z.object({
  booking_id: z.uuid(),
  reference: z.string(),
  description: z.string(),
  actor_name: z.nullable(z.string()),
  created_at: z.string(),
});

const guideTripSchema = z.object({
  id: z.uuid(),
  title: z.string(),
  code: z.nullable(z.string()),
  departure_date: z.string(),
  return_date: z.string(),
  opens_on: z.string(),
  closes_on: z.string(),
  in_window: z.boolean(),
  departs_soon: z.boolean(),
  participant_count: z.int(),
});

export const overviewSchema = z.object({
  todo: z.array(todoSchema),
  departures: z.nullable(z.array(departureSchema)),
  activity: z.nullable(z.array(activitySchema)),
  guide: z.nullable(
    z.object({ guide_name: z.nullable(z.string()), window: z.string(), trips: z.array(guideTripSchema) }),
  ),
  failed: z.array(z.string()),
});

export type Overview = z.infer<typeof overviewSchema>;
export type OverviewDeparture = NonNullable<Overview['departures']>[number];
export type GuideTrip = NonNullable<Overview['guide']>['trips'][number];

/** GET /api/overzicht */
export function getOverview(): Promise<Overview> {
  return api.request('/api/overzicht', { schema: overviewSchema });
}
