<script setup lang="ts">
import { computed, onUnmounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { listTrips, TRIPS_PAGE_SIZE, type TripPage, type TripStatus, type TripSummary } from '@/api/trips';
import {
  AppButton,
  DataList,
  FilterBar,
  FilterChips,
  formatDate,
  formatEuro,
  ListPagination,
  PageHeader,
  SplitView,
  StatusBadge,
  type DataColumn,
} from '@/components';
import { existingPage } from '@/composables/existingPage';
import TripPanel from './TripPanel.vue';

// Reizen (right `reizen`): one row per departure, quick filters komend/voorbij/concept/alle with counts, a search on
// title and trip code, 50 per page. The panel follows the URL: /app/reizen/<id> or /app/reizen/nieuw.
const route = useRoute();
const router = useRouter();
const BASE = '/app/reizen';

const result = ref<TripPage | null>(null);
const loading = ref(true);
const loadError = ref<unknown>(null);
const search = ref('');
const status = ref<TripStatus>('komend');
const page = ref(1);
let searchTimer: ReturnType<typeof setTimeout> | undefined;
let ticket = 0;

/** "12 van 15", or only the number of bookings when the number of places is not set. */
function places(trip: TripSummary): string {
  return trip.capacity === null ? String(trip.booked) : `${String(trip.booked)} van ${String(trip.capacity)}`;
}

const columns: DataColumn<TripSummary>[] = [
  { key: 'title', label: 'Reis' },
  { key: 'departure_date', label: 'Vertrek', value: (trip) => formatDate(trip.departure_date) },
  { key: 'guide', label: 'Reisleider', priority: 'low', value: (trip) => trip.guide?.name ?? '' },
  {
    key: 'price_cents',
    label: 'Prijs',
    align: 'end',
    priority: 'low',
    value: (trip) => (trip.price_cents === null ? '' : formatEuro(trip.price_cents)),
  },
  { key: 'booked', label: 'Plaatsen', align: 'end', value: places },
  { key: 'published', label: 'Status' },
];

const STATUS_LABELS: Record<TripStatus, string> = {
  komend: 'Komend',
  voorbij: 'Voorbij',
  concept: 'Offline',
  alle: 'Alle',
};
const chips = computed(() =>
  (Object.keys(STATUS_LABELS) as TripStatus[]).map((value) => ({
    value,
    label: STATUS_LABELS[value],
    count: result.value?.counts[value] ?? 0,
  })),
);
const statusFilter = computed({
  get: () => status.value as string,
  set: (value: string) => {
    if (value in STATUS_LABELS) status.value = value as TripStatus;
  },
});

const selectedId = computed(() => (typeof route.params.id === 'string' ? route.params.id : null));
const isNew = computed(() => selectedId.value === 'nieuw');
const panelOpen = computed(() => selectedId.value !== null);
const subtitle = computed(() => (result.value ? `${String(result.value.total)} reizen` : undefined));

async function load(): Promise<void> {
  const current = ++ticket;
  loading.value = true;
  loadError.value = null;
  try {
    const loaded = await listTrips({ search: search.value.trim(), status: status.value, page: page.value });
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
watch(status, firstPage);
watch(search, () => {
  clearTimeout(searchTimer);
  searchTimer = setTimeout(firstPage, 300);
});
onUnmounted(() => {
  clearTimeout(searchTimer);
});

const open = (id: string) => router.push(`${BASE}/${id}`);
const close = () => router.push(BASE);

/** After a save or a copy: reload the list (title, date and status may change) and show that trip. */
async function saved(id: string): Promise<void> {
  await load();
  if (id !== selectedId.value) await open(id);
}

async function removed(): Promise<void> {
  await close();
  await load();
}

/** Offline goes first: a full trip that is not on the site must still read as offline. */
const badge = (trip: TripSummary) =>
  !trip.published
    ? { tone: 'neutral' as const, label: 'Offline' }
    : trip.full
      ? { tone: 'warning' as const, label: 'Volgeboekt' }
      : { tone: 'success' as const, label: 'Online' };
</script>

<template>
  <SplitView :panel-open="panelOpen">
    <PageHeader title="Reizen" :subtitle="subtitle">
      <template #actions>
        <AppButton icon="plus" @click="open('nieuw')">Nieuwe reis</AppButton>
      </template>
    </PageHeader>
    <FilterBar v-model:search="search" search-label="Zoek op titel of reiscode" :collapsed="panelOpen" />
    <FilterChips v-model="statusFilter" :chips="chips" label="Toon" />
    <DataList
      :columns="columns"
      :rows="result?.items ?? []"
      :row-key="(trip) => trip.id"
      caption="Reizen"
      :selected-key="selectedId"
      :loading="loading"
      :error="loadError"
      :compact="panelOpen"
      empty-text="Geen reizen gevonden"
      @select="open($event.id)"
      @retry="load"
    >
      <template #cell-title="{ row }">
        <strong class="trips-title">{{ row.title }}</strong>
        <span class="trips-sub">{{ row.trip_code ? `${row.trip_code} · ` : '' }}/reis/{{ row.slug }}/</span>
      </template>
      <template #cell-published="{ row }">
        <StatusBadge :tone="badge(row).tone">{{ badge(row).label }}</StatusBadge>
      </template>
      <template #card="{ row }">
        <strong class="trips-title">{{ row.title }}</strong>
        <span class="trips-sub">
          {{ formatDate(row.departure_date) }} · {{ places(row) }} · {{ badge(row).label
          }}{{ row.guide ? ` · ${row.guide.name}` : '' }}
        </span>
      </template>
      <template #footer>
        <ListPagination v-if="result" v-model:page="page" :total="result.total" :page-size="TRIPS_PAGE_SIZE" />
      </template>
    </DataList>
    <template #panel>
      <TripPanel
        v-if="panelOpen && selectedId"
        :id="isNew ? null : selectedId"
        :key="selectedId"
        @saved="saved"
        @removed="removed"
        @close="close"
      />
    </template>
  </SplitView>
</template>

<style scoped>
.trips-title {
  display: block;
  color: var(--av-ink);
  font-weight: 600;
}
.trips-sub {
  display: block;
  font-size: 13px;
  color: var(--av-muted);
  overflow-wrap: anywhere;
}
</style>
