<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { getBooking, type Booking } from '@/api/bookings';
import { ErrorState, LoadingState, PanelTabs, SidePanel, StatusBadge, type PanelTab } from '@/components';
import BookingDetails from './BookingDetails.vue';
import BookingHistory from './BookingHistory.vue';
import BookingStatusForm from './BookingStatusForm.vue';
import { STATUS_TONE } from './status';

// Side panel of Aanmeldingen: the booking with its costs, the history with notes, and (only with the right for all
// trips) the status change. After every change the panel shows the booking as the server returned it and tells the
// list to reload.
const { id } = defineProps<{ id: string }>();
const emit = defineEmits<{ close: []; changed: [] }>();

const booking = ref<Booking | null>(null);
const loadError = ref<unknown>(null);
const tab = ref('gegevens');

const tabs = computed<PanelTab[]>(() => [
  { key: 'gegevens', label: 'Gegevens' },
  ...(booking.value?.internal ? [{ key: 'historie', label: 'Historie', count: booking.value.events.length }] : []),
]);

async function load(): Promise<void> {
  loadError.value = null;
  try {
    booking.value = await getBooking(id);
  } catch (caught) {
    loadError.value = caught;
  }
}

onMounted(load);

function updated(next: Booking): void {
  booking.value = next;
  emit('changed');
}
</script>

<template>
  <SidePanel
    :title="booking?.person?.name ?? 'Aanmelding'"
    :subtitle="booking ? `${booking.reference} · ${booking.trip?.title ?? 'Onbekende reis'}` : undefined"
    back-label="Terug naar Aanmeldingen"
    @close="emit('close')"
  >
    <template v-if="booking" #badge>
      <StatusBadge :tone="STATUS_TONE[booking.status]">{{ booking.status_label }}</StatusBadge>
    </template>
    <template v-if="booking" #tabs>
      <PanelTabs v-model="tab" :tabs="tabs" label="Onderdelen van de aanmelding" />
    </template>
    <ErrorState v-if="loadError" :error="loadError" @retry="load" />
    <LoadingState v-else-if="!booking" />
    <div v-else-if="tab === 'gegevens'" class="booking-sections">
      <BookingStatusForm v-if="booking.next_statuses.length > 0" :booking="booking" @changed="updated" />
      <BookingDetails :booking="booking" />
    </div>
    <BookingHistory v-else-if="tab === 'historie'" :booking="booking" @changed="updated" />
  </SidePanel>
</template>

<style scoped>
.booking-sections {
  display: grid;
  gap: 1.25rem;
}
</style>
