<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { listTravellerTrips, type TravellerTrip } from '@/api/traveller';
import { EmptyState, ErrorState, LoadingState, StatusBadge } from '@/components';
import { formatDate, formatEuro } from '@/components/format';
import type { BadgeTone } from '@/components/types';

// /account/reizen: the bookings of the traveller: reference, trip, status and payment. No personal data of the booking.
const trips = ref<TravellerTrip[]>([]);
const loading = ref(true);
const failure = ref<unknown>(null);

const TONES: Record<string, BadgeTone> = { bevestigd: 'success', afgerond: 'success', geannuleerd: 'danger' };
const tone = (status: string): BadgeTone => TONES[status] ?? 'neutral';

async function load(): Promise<void> {
  loading.value = true;
  failure.value = null;
  try {
    trips.value = (await listTravellerTrips()).items;
  } catch (caught) {
    failure.value = caught;
  } finally {
    loading.value = false;
  }
}

onMounted(load);
</script>

<template>
  <LoadingState v-if="loading" />
  <ErrorState v-else-if="failure !== null" :error="failure" @retry="load" />
  <EmptyState v-else-if="trips.length === 0" title="Je hebt nog geen aanmeldingen op dit e-mailadres." />
  <ul v-else class="trips">
    <li v-for="trip in trips" :key="trip.reference" class="trips__item">
      <h2 class="trips__title">{{ trip.trip_title }}</h2>
      <p class="trips__line">
        Kenmerk {{ trip.reference }}
        <template v-if="trip.departure_date"> · vertrek {{ formatDate(trip.departure_date) }}</template>
      </p>
      <p class="trips__line">
        <StatusBadge :tone="tone(trip.status)">{{ trip.status_label }}</StatusBadge>
        <template v-if="trip.payment"> · {{ trip.payment }}</template>
      </p>
      <p v-if="trip.total_cents" class="trips__line">
        Totaal {{ formatEuro(trip.total_cents) }} · betaald {{ formatEuro(trip.paid_cents ?? 0) }}
        <template v-if="trip.balance_cents !== null && trip.balance_cents > 0">
          · nog te betalen {{ formatEuro(trip.balance_cents) }}
        </template>
      </p>
      <a v-if="trip.trip_path" :href="trip.trip_path">Naar de reispagina</a>
    </li>
  </ul>
</template>

<style scoped>
.trips {
  display: grid;
  gap: 1rem;
  margin: 0;
  padding: 0;
  list-style: none;
}
.trips__item {
  display: grid;
  gap: 0.35rem;
  padding: 1.25rem;
  border: 1px solid var(--av-line);
  border-radius: var(--av-radius-large);
  background: var(--av-surface);
}
.trips__title {
  margin: 0;
  font-size: 19px;
}
.trips__line {
  margin: 0;
  color: var(--av-text);
}
</style>
