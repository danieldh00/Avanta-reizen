<script setup lang="ts">
import { computed, onUnmounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import {
  BOOKINGS_PAGE_SIZE,
  bookingStatuses,
  listBookings,
  listBookingTrips,
  type BookingPage,
  type BookingStatus,
  type BookingSummary,
} from '@/api/bookings';
import {
  DataList,
  FilterBar,
  FilterChips,
  formatDate,
  ListPagination,
  AppButton,
  PageHeader,
  SelectInput,
  SplitView,
  StatusBadge,
  type DataColumn,
} from '@/components';
import { existingPage } from '@/composables/existingPage';
import { useTripFilter } from '@/composables/useTripFilter';
import { can } from '@/permissions';
import { useSession } from '@/session';
import BookingCreatePanel from './BookingCreatePanel.vue';
import BookingPanel from './BookingPanel.vue';
import { STATUS_TONE } from './status';

// Aanmeldingen (right `aanmeldingen`): search by name, e-mail address, city or reference, a quick filter per status
// with the counts, a filter per trip (`?reis=`), the selected booking in the side panel. A trip leader gets only the own departures from the server.
const route = useRoute();
const router = useRouter();
const BASE = '/app/aanmeldingen';

const result = ref<BookingPage | null>(null);
const loading = ref(true);
const loadError = ref<unknown>(null);
const search = ref('');
const status = ref('alle');
const page = ref(1);
const { trip, options: tripOptions } = useTripFilter(listBookingTrips);
let searchTimer: ReturnType<typeof setTimeout> | undefined;
let ticket = 0;

const columns: DataColumn<BookingSummary>[] = [
  { key: 'person', label: 'Deelnemer' },
  { key: 'trip', label: 'Reis' },
  { key: 'status', label: 'Status' },
  { key: 'created_at', label: 'Aangemeld', priority: 'low', value: (row) => formatDate(row.created_at) },
];

const { user } = useSession();
// Entering a booking needs the right for all trips plus the rights on the person's data (the server checks it again).
const CREATE_RIGHTS = ['aanmeldingen', 'deelnemers.wijzigen', 'gegevens.identiteit', 'gegevens.gezondheid'] as const;
const canCreate = computed(
  () => user.value !== null && !user.value.trip_scoped && CREATE_RIGHTS.every((right) => can(user.value, right)),
);

const routeId = computed(() => (typeof route.params.id === 'string' ? route.params.id : null));
const isNew = computed(() => routeId.value === 'nieuw');
const openId = computed(() => (isNew.value ? null : routeId.value));
const panelOpen = computed(() => (isNew.value ? canCreate.value : openId.value !== null));
const chips = computed(() => [
  { value: 'alle', label: 'Alle' },
  ...(result.value?.counts ?? []).map((count) => ({ value: count.value, label: count.label, count: count.total })),
]);
const subtitle = computed(() => (result.value ? `${String(result.value.total)} aanmeldingen` : undefined));

function chosenStatus(): BookingStatus | '' {
  return (bookingStatuses as readonly string[]).includes(status.value) ? (status.value as BookingStatus) : '';
}

async function load(): Promise<void> {
  const current = ++ticket;
  loading.value = true;
  loadError.value = null;
  try {
    const loaded = await listBookings({
      status: chosenStatus(),
      trip: trip.value,
      search: search.value,
      page: page.value,
    });
    if (current !== ticket) return;
    result.value = loaded;
    page.value = existingPage(page.value, loaded);
  } catch (caught) {
    if (current === ticket) loadError.value = caught;
  } finally {
    if (current === ticket) loading.value = false;
  }
}

function firstPage(): void {
  if (page.value === 1) void load();
  else page.value = 1;
}

watch(page, load, { immediate: true });
watch([status, trip], firstPage);
watch(search, () => {
  clearTimeout(searchTimer);
  searchTimer = setTimeout(firstPage, 300);
});
onUnmounted(() => {
  clearTimeout(searchTimer);
});

const open = (id: string) => router.push(`${BASE}/${id}`);
const close = () => router.push(BASE);

function created(booking: BookingSummary): void {
  void load();
  void open(booking.id);
}
</script>

<template>
  <SplitView :panel-open="panelOpen">
    <PageHeader title="Aanmeldingen" :subtitle="subtitle">
      <template v-if="canCreate" #actions>
        <AppButton icon="plus" @click="open('nieuw')">Aanmelding invoeren</AppButton>
      </template>
    </PageHeader>
    <FilterBar
      v-model:search="search"
      search-label="Zoek op naam, e-mail of kenmerk"
      :collapsed="panelOpen"
      :active-count="trip === '' ? 0 : 1"
    >
      <template #more>
        <SelectInput v-model="trip" label="Reis" hide-label :options="tripOptions" />
      </template>
    </FilterBar>
    <FilterChips v-model="status" :chips="chips" label="Status" />
    <DataList
      :columns="columns"
      :rows="result?.items ?? []"
      :row-key="(booking) => booking.id"
      caption="Aanmeldingen"
      :selected-key="openId"
      :loading="loading && !result"
      :error="loadError"
      :compact="panelOpen"
      empty-text="Geen aanmeldingen gevonden"
      @select="open($event.id)"
      @retry="load"
    >
      <template #cell-person="{ row }">
        <strong class="bookings-name">{{ row.person?.name ?? 'Onbekende deelnemer' }}</strong>
        <span class="bookings-sub">{{ row.reference }}</span>
      </template>
      <template #cell-trip="{ row }">
        <span class="bookings-trip">{{ row.trip?.title ?? 'Onbekende reis' }}</span>
        <span v-if="row.trip" class="bookings-sub">{{ formatDate(row.trip.departure_date) }}</span>
      </template>
      <template #cell-status="{ row }">
        <StatusBadge :tone="STATUS_TONE[row.status]">{{ row.status_label }}</StatusBadge>
      </template>
      <template #card="{ row }">
        <span class="bookings-card">
          <strong class="bookings-name">{{ row.person?.name ?? 'Onbekende deelnemer' }}</strong>
          <StatusBadge :tone="STATUS_TONE[row.status]">{{ row.status_label }}</StatusBadge>
          <span class="bookings-sub"
            >{{ row.trip?.title ?? 'Onbekende reis'
            }}<template v-if="row.trip"> · {{ formatDate(row.trip.departure_date) }}</template> ·
            {{ row.reference }}</span
          >
        </span>
      </template>
      <template #footer>
        <ListPagination v-if="result" v-model:page="page" :total="result.total" :page-size="BOOKINGS_PAGE_SIZE" />
      </template>
    </DataList>
    <template #panel>
      <BookingCreatePanel v-if="isNew && canCreate" key="nieuw" @saved="created" @close="close" />
      <BookingPanel v-else-if="openId" :id="openId" :key="openId" @close="close" @changed="load" />
    </template>
  </SplitView>
</template>

<style scoped>
.bookings-name {
  display: block;
  color: var(--av-ink);
  font-weight: 600;
}
.bookings-trip {
  display: block;
}
.bookings-sub {
  display: block;
  font-size: 13px;
  color: var(--av-muted);
  overflow-wrap: anywhere;
}
.bookings-card {
  display: grid;
  grid-template-columns: 1fr auto;
  align-items: start;
  gap: 0.15rem 0.75rem;
}
.bookings-card .bookings-sub {
  grid-column: 1 / -1;
}
</style>
