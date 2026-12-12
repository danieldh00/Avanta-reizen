import { readdirSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
import { describe, expect, it } from 'vitest';
import { z } from 'zod/mini';
import { sessionUserSchema } from '../../session';
import { blockCatalogSchema } from '../blocks';
import { bookableTripsSchema, bookingPageSchema, bookingResponseSchema } from '../bookings';
import { captchaStatusSchema } from '../captcha';
import { goLiveSchema } from '../golive';
import { hostTasksSchema } from '../host-tasks';
import {
  faqDetailSchema,
  faqOverviewSchema,
  listHeaderListSchema,
  menusSchema,
  postTermDetailSchema,
  postTermListSchema,
} from '../cms';
import { infobriefListSchema, infobriefSchema } from '../infobrief';
import { overviewSchema } from '../overview';
import { pageListSchema } from '../pages';
import { participantListsSchema } from '../participant-lists';
import { postListSchema } from '../posts';
import { searchSchema } from '../search';
import { messagePageSchema, messageResponseSchema } from '../messages';
import { bookingPaymentsResponseSchema, paymentPageSchema } from '../payments';
import { statusSchema } from '../system';
import { travellerMeSchema, travellerTripsSchema } from '../traveller';
import { userListSchema } from '../users';

/**
 * The example answers in contracts/ (repository root) parsed with the Zod schema of the SPA; the backend checks the same
 * files against its real answers (backend/tests/Support/ApiContract.php, structuurcheck M0-05). Add a line here for
 * every new file in contracts/.
 */
const CONTRACTS: Record<string, z.core.$ZodType> = {
  'blocks.catalog': blockCatalogSchema,
  'traveller.me': travellerMeSchema,
  'traveller.trips': travellerTripsSchema,
  'bookings.index': bookingPageSchema,
  'bookings.show': bookingResponseSchema,
  'bookings.trips': bookableTripsSchema,
  'captcha.status': captchaStatusSchema,
  'golive.show': goLiveSchema,
  'host-tasks.index': hostTasksSchema,
  'cms.faq.index': faqOverviewSchema,
  'cms.faq.show': faqDetailSchema,
  'cms.list-headers.index': listHeaderListSchema,
  'cms.menus.index': menusSchema,
  'cms.post-terms.index': postTermListSchema,
  'cms.post-terms.show': postTermDetailSchema,
  'identity.user': sessionUserSchema,
  'infobrief.index': infobriefListSchema,
  'infobrief.show': infobriefSchema,
  'overview.show': overviewSchema,
  'pages.index': pageListSchema,
  'participant-lists.index': participantListsSchema,
  'posts.index': postListSchema,
  'search.show': searchSchema,
  'messages.index': messagePageSchema,
  'messages.show': messageResponseSchema,
  'payments.index': paymentPageSchema,
  'payments.show': bookingPaymentsResponseSchema,
  'system.status': statusSchema,
  'users.index': userListSchema,
};

const directory = join(import.meta.dirname, '..', '..', '..', '..', 'contracts');

function example(name: string): unknown {
  return JSON.parse(readFileSync(join(directory, `${name}.json`), 'utf8')) as unknown;
}

describe('API contracts', () => {
  it('has a schema for every example answer', () => {
    const files = readdirSync(directory)
      .filter((file) => file.endsWith('.json'))
      .map((file) => file.replace(/\.json$/, ''))
      .sort();
    expect(files).toEqual(Object.keys(CONTRACTS).sort());
  });

  it.each(Object.entries(CONTRACTS))('%s matches its Zod schema', (name, schema) => {
    const parsed = z.safeParse(schema, example(name));
    expect(parsed.success ? [] : parsed.error.issues).toEqual([]);
  });
});
