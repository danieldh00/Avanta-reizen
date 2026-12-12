import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { bookingResponseSchema, type Booking, type BookingSummary } from '@/api/bookings';

// Test data from the shared example answer (contracts/bookings.show.json), so the screen tests use the real shape.
const example = bookingResponseSchema.parse(
  JSON.parse(
    readFileSync(join(import.meta.dirname, '..', '..', '..', '..', '..', 'contracts', 'bookings.show.json'), 'utf8'),
  ) as unknown,
).data;

export const BOOKING_ID = example.id;

export function booking(overrides: Partial<Booking> = {}): Booking {
  return { ...structuredClone(example), ...overrides };
}

export function summary(overrides: Partial<BookingSummary> = {}): BookingSummary {
  const { id, reference, status, status_label, created_at, person, trip } = booking();
  return { id, reference, status, status_label, created_at, person, trip, ...overrides };
}
