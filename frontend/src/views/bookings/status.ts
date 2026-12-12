import type { BookingStatus } from '@/api/bookings';
import type { BadgeTone } from '@/components';

/** Colour of each booking status in a StatusBadge. */
export const STATUS_TONE: Record<BookingStatus, BadgeTone> = {
  nieuw: 'info',
  bevestigd: 'outline',
  aanbetaald: 'warning',
  betaald: 'success',
  geannuleerd: 'cancelled',
};

/** Dutch name of each booking status (the server sends the same names as `status_label`). */
export const STATUS_LABEL: Record<BookingStatus, string> = {
  nieuw: 'Nieuw',
  bevestigd: 'Bevestigd',
  aanbetaald: 'Aanbetaald',
  betaald: 'Betaald',
  geannuleerd: 'Geannuleerd',
};
