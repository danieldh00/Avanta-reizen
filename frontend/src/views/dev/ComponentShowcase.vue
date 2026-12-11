<script setup lang="ts">
import { computed, ref } from 'vue';
import {
  AppButton,
  AppShell,
  DataList,
  ExportButton,
  FilterBar,
  FilterChips,
  formatDate,
  formatEuro,
  ListPagination,
  PageHeader,
  SelectInput,
  SplitView,
  StatusBadge,
  type DataSort,
} from '@/components';
import ShowcasePanel from './ShowcasePanel.vue';
import { COLUMNS, NAV_GROUPS, STATUS, TRIP_TYPES, TRIPS, type SampleTrip } from './showcase-data';

// Development-only showcase (/componenten): the screen layout chosen in package 0.6 (shared screen, option B) built
// from library components only, with sample trips. Real screens follow the same structure with an API client.
const search = ref('');
const chip = ref('komend');
const type = ref('');
const page = ref(1);
const sort = ref<DataSort>({ key: 'departure', direction: 'asc' });
const selectedId = ref<string | null>('1');

const chips = computed(() => [
  { value: 'komend', label: 'Komend', count: TRIPS.length },
  { value: 'concept', label: 'Concept', count: TRIPS.filter((trip) => trip.status === 'concept').length },
  { value: 'vol', label: 'Vol', count: TRIPS.filter((trip) => trip.status === 'vol').length },
]);

const rows = computed(() => {
  const term = search.value.trim().toLowerCase();
  const filtered = TRIPS.filter(
    (trip) =>
      (chip.value === 'komend' || trip.status === chip.value) &&
      (type.value === '' || trip.type === type.value) &&
      (term === '' || `${trip.title} ${trip.destination}`.toLowerCase().includes(term)),
  );
  const key = sort.value.key === 'title' ? 'title' : 'departure';
  const direction = sort.value.direction === 'asc' ? 1 : -1;
  return [...filtered].sort((left, right) => left[key].localeCompare(right[key]) * direction);
});

const selected = computed(() => TRIPS.find((trip) => trip.id === selectedId.value) ?? null);
const select = (trip: SampleTrip): void => {
  selectedId.value = trip.id;
};
</script>

<template>
  <AppShell
    :groups="NAV_GROUPS"
    :footer="[{ label: 'Beheer', to: '/', icon: 'settings' }]"
    :crumbs="[{ label: 'Reisaanbod' }, { label: 'Reizen' }]"
    :user="{ name: 'Daniël', role: 'Beheerder' }"
    site-href="/"
  >
    <SplitView :panel-open="selected !== null">
      <PageHeader title="Reizen" :subtitle="`${String(TRIPS.length)} reizen, waarvan 1 concept`">
        <template #actions>
          <ExportButton href="/api/reizen/export.xlsx" />
          <AppButton icon="plus">Nieuwe reis</AppButton>
        </template>
      </PageHeader>
      <FilterBar
        v-model:search="search"
        search-label="Zoek op reis of bestemming"
        :collapsed="selected !== null"
        :active-count="type ? 1 : 0"
      >
        <FilterChips v-model="chip" :chips="chips" label="Status" />
        <template #more>
          <SelectInput v-model="type" label="Reistype" hide-label placeholder="Alle reistypes" :options="TRIP_TYPES" />
        </template>
      </FilterBar>
      <DataList
        :columns="COLUMNS"
        :rows="rows"
        :row-key="(trip) => trip.id"
        caption="Reizen"
        :selected-key="selectedId"
        :sort="sort"
        :compact="selected !== null"
        empty-text="Geen reizen gevonden"
        @select="select"
        @sort="sort = $event"
      >
        <template #summary>
          <span>{{ rows.length }} reizen</span>
        </template>
        <template #cell-title="{ row }">
          <strong class="showcase-title">{{ row.title }}</strong>
          <span class="showcase-sub">{{ row.destination }}</span>
        </template>
        <template #cell-departure="{ row }">{{ formatDate(`${row.departure}T12:00:00Z`) }}</template>
        <template #cell-price="{ row }">{{ formatEuro(row.priceCents) }}</template>
        <template #cell-status="{ row }">
          <StatusBadge :tone="STATUS[row.status].tone">{{ STATUS[row.status].label }}</StatusBadge>
        </template>
        <template #card="{ row }">
          <span class="showcase-card">
            <strong class="showcase-title">{{ row.title }}</strong>
            <StatusBadge :tone="STATUS[row.status].tone">{{ STATUS[row.status].label }}</StatusBadge>
            <span class="showcase-sub"
              >{{ formatDate(`${row.departure}T12:00:00Z`) }} · {{ row.booked }}/{{ row.capacity }} plaatsen</span
            >
          </span>
        </template>
        <template #footer>
          <ListPagination v-model:page="page" :total="rows.length" :page-size="10" />
        </template>
      </DataList>
      <template #panel>
        <ShowcasePanel v-if="selected" :key="selected.id" :trip="selected" @close="selectedId = null" />
      </template>
    </SplitView>
  </AppShell>
</template>

<style scoped>
.showcase-title {
  display: block;
  color: var(--av-ink);
  font-weight: 600;
}
.showcase-sub {
  display: block;
  font-size: 13px;
  color: var(--av-muted);
}
.showcase-card {
  display: grid;
  grid-template-columns: 1fr auto;
  align-items: start;
  gap: 0.15rem 0.75rem;
}
.showcase-card .showcase-sub {
  grid-column: 1 / -1;
}
</style>
