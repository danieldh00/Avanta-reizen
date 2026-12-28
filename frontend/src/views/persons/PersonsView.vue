<script setup lang="ts">
import { computed, onUnmounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { listPersons, PERSONS_PAGE_SIZE, type PersonPage, type PersonSummary } from '@/api/persons';
import {
  DataList,
  FilterBar,
  FilterChips,
  formatDate,
  ListPagination,
  PageHeader,
  SplitView,
  StatusBadge,
  type DataColumn,
} from '@/components';
import { existingPage } from '@/composables/existingPage';
import PersonPanel from './PersonPanel.vue';

// Deelnemers (right `deelnemers`): search by name, e-mail address or city, a quick filter for possible duplicates,
// the selected person in the side panel. Special data are never in the list; the panel shows them per block.
const route = useRoute();
const router = useRouter();
const BASE = '/app/deelnemers';

const result = ref<PersonPage | null>(null);
const loading = ref(true);
const loadError = ref<unknown>(null);
const search = ref('');
const filter = ref('alle');
const page = ref(1);
let searchTimer: ReturnType<typeof setTimeout> | undefined;
let ticket = 0;

const columns: DataColumn<PersonSummary>[] = [
  { key: 'name', label: 'Naam' },
  { key: 'mobile', label: 'Mobiel', priority: 'low' },
  { key: 'city', label: 'Woonplaats', priority: 'low' },
  {
    key: 'last_activity_at',
    label: 'Laatste activiteit',
    priority: 'low',
    value: (row) => formatDate(row.last_activity_at),
  },
];

const openId = computed(() => (typeof route.params.id === 'string' ? route.params.id : null));
const chips = computed(() => [
  { value: 'alle', label: 'Alle' },
  { value: 'dubbel', label: 'Mogelijk dubbel', count: result.value?.duplicates ?? 0 },
]);
const subtitle = computed(() => (result.value ? `${String(result.value.total)} deelnemers` : undefined));

async function load(): Promise<void> {
  const current = ++ticket;
  loading.value = true;
  loadError.value = null;
  try {
    const loaded = await listPersons({
      search: search.value.trim(),
      duplicates: filter.value === 'dubbel',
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
watch(filter, firstPage);
watch(search, () => {
  clearTimeout(searchTimer);
  searchTimer = setTimeout(firstPage, 300);
});
onUnmounted(() => {
  clearTimeout(searchTimer);
});

const open = (id: string) => router.push(`${BASE}/${id}`);
const close = () => router.push(BASE);

/** After a merge the duplicate is gone: show the person that stays and reload the list. */
async function merged(keptId: string): Promise<void> {
  await open(keptId);
  await load();
}
</script>

<template>
  <SplitView :panel-open="openId !== null">
    <PageHeader title="Deelnemers" :subtitle="subtitle" />
    <FilterBar
      v-model:search="search"
      search-label="Zoek op naam, e-mailadres of woonplaats"
      :collapsed="openId !== null"
    />
    <FilterChips v-model="filter" :chips="chips" label="Toon" />
    <DataList
      :columns="columns"
      :rows="result?.items ?? []"
      :row-key="(person) => person.id"
      caption="Deelnemers"
      :selected-key="openId"
      :loading="loading && !result"
      :error="loadError"
      :compact="openId !== null"
      empty-text="Geen deelnemers gevonden"
      @select="open($event.id)"
      @retry="load"
    >
      <template #cell-name="{ row }">
        <strong class="persons-name">{{ row.name }}</strong>
        <span class="persons-sub">{{ row.email }}</span>
        <StatusBadge v-if="row.duplicate_of" tone="warning">Mogelijk dubbel</StatusBadge>
        <StatusBadge v-if="row.anonymized" tone="cancelled">Gewist</StatusBadge>
      </template>
      <template #card="{ row }">
        <span class="persons-card">
          <strong class="persons-name">{{ row.name }}</strong>
          <StatusBadge v-if="row.duplicate_of" tone="warning">Mogelijk dubbel</StatusBadge>
          <span class="persons-sub">{{ row.email }} · {{ row.city }}</span>
        </span>
      </template>
      <template #footer>
        <ListPagination v-if="result" v-model:page="page" :total="result.total" :page-size="PERSONS_PAGE_SIZE" />
      </template>
    </DataList>
    <template #panel>
      <PersonPanel v-if="openId" :id="openId" :key="openId" @close="close" @changed="load" @merged="merged" />
    </template>
  </SplitView>
</template>

<style scoped>
.persons-name {
  display: block;
  color: var(--av-ink);
  font-weight: 600;
}
.persons-sub {
  display: block;
  font-size: 13px;
  color: var(--av-muted);
  overflow-wrap: anywhere;
}
.persons-card {
  display: grid;
  grid-template-columns: 1fr auto;
  align-items: start;
  gap: 0.15rem 0.75rem;
}
.persons-card .persons-sub {
  grid-column: 1 / -1;
}
</style>
