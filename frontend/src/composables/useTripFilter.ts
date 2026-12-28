import { computed, onMounted, ref, type ComputedRef, type Ref } from 'vue';
import { useRoute } from 'vue-router';
import type { TripOption } from '@/api/bookings';
import { formatDate } from '@/components';

/**
 * The trip filter of a list (Aanmeldingen, Betalingen): the chosen departure ('' = all trips) starts from `?reis=` in
 * the address, so another screen can link to the list of one trip. The filter is an extra: when the departures cannot
 * be loaded the list keeps working, with only the trip from the address as a choice.
 */
export function useTripFilter(load: () => Promise<TripOption[]>): {
  trip: Ref<string>;
  options: ComputedRef<{ value: string; label: string }[]>;
} {
  const route = useRoute();
  const trip = ref(typeof route.query.reis === 'string' ? route.query.reis : '');
  const trips = ref<TripOption[]>([]);

  onMounted(async () => {
    try {
      trips.value = await load();
    } catch {
      trips.value = [];
    }
  });

  const options = computed(() => {
    const known = trips.value.map((each) => ({
      value: each.id,
      label: `${each.title} · ${formatDate(each.departure_date)}`,
    }));
    // A trip without bookings is not in the list, but a link to it must still show what is filtered on.
    const missing = trip.value !== '' && !trips.value.some((each) => each.id === trip.value);
    return [
      { value: '', label: 'Alle reizen' },
      ...(missing ? [{ value: trip.value, label: 'Gekozen reis' }] : []),
      ...known,
    ];
  });

  return { trip, options };
}
