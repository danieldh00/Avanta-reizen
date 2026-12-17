<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { listNotFound, listRedirects, type NotFoundEntry, type Redirect } from '@/api/redirects';
import {
  AppButton,
  DataList,
  FilterBar,
  FilterChips,
  PageHeader,
  SplitView,
  type DataColumn,
  type FilterChip,
} from '@/components';
import NotFoundPanel from './NotFoundPanel.vue';
import RedirectPanel from './RedirectPanel.vue';

// Doorverwijzingen (right `content`): de doorverwijzingen van de site en het 404-logboek met de adressen waar
// bezoekers niet uitkwamen. Het paneel volgt de URL voor een doorverwijzing (/app/doorverwijzingen/<id> of /nieuw);
// een adres uit het logboek opent een eigen paneel, en "Doorverwijzing maken" daarin opent het formulier met dat adres.
const route = useRoute();
const router = useRouter();
const BASE = '/app/doorverwijzingen';

const redirects = ref<Redirect[]>([]);
const notFound = ref<NotFoundEntry[]>([]);
const loading = ref(true);
const loadError = ref<unknown>(null);
const search = ref('');
const mode = ref('doorverwijzingen');
const chosenEntry = ref<NotFoundEntry | null>(null);
const prefill = ref<string | null>(null);

const redirectColumns: DataColumn<Redirect>[] = [
  { key: 'from_path', label: 'Oud adres', wrap: true, value: (row) => row.from_path },
  { key: 'to_url', label: 'Nieuw adres', wrap: true, value: (row) => row.to_url },
  { key: 'status', label: 'Soort', priority: 'low', value: (row) => row.status },
  { key: 'hits', label: 'Gebruikt', align: 'end', priority: 'low', value: (row) => row.hits },
];
const notFoundColumns: DataColumn<NotFoundEntry>[] = [
  { key: 'path', label: 'Adres', value: (row) => row.path },
  { key: 'hits', label: 'Keer gevraagd', align: 'end', value: (row) => row.hits },
  { key: 'referrer_host', label: 'Vanaf', priority: 'low', value: (row) => row.referrer_host },
];

const selectedId = computed(() => (typeof route.params.id === 'string' ? route.params.id : null));
const showingRedirects = computed(() => mode.value === 'doorverwijzingen');
const panelOpen = computed(() =>
  showingRedirects.value ? selectedId.value !== null : chosenEntry.value !== null || prefill.value !== null,
);

const chips = computed<FilterChip[]>(() => [
  { value: 'doorverwijzingen', label: 'Doorverwijzingen', count: redirects.value.length },
  { value: 'niet-gevonden', label: 'Niet gevonden', count: notFound.value.length },
]);

const term = computed(() => search.value.trim().toLowerCase());
const redirectRows = computed(() =>
  redirects.value.filter(
    (row) => term.value === '' || `${row.from_path} ${row.to_url} ${row.note}`.toLowerCase().includes(term.value),
  ),
);
const notFoundRows = computed(() =>
  notFound.value.filter((row) => term.value === '' || row.path.toLowerCase().includes(term.value)),
);
const subtitle = computed(() =>
  showingRedirects.value
    ? `${String(redirectRows.value.length)} van ${String(redirects.value.length)}`
    : `${String(notFoundRows.value.length)} van ${String(notFound.value.length)}`,
);

async function load(): Promise<void> {
  loading.value = true;
  loadError.value = null;
  try {
    const [redirectList, notFoundList] = await Promise.all([listRedirects(), listNotFound()]);
    redirects.value = redirectList.data;
    notFound.value = notFoundList.data;
  } catch (error) {
    loadError.value = error;
  } finally {
    loading.value = false;
  }
}

onMounted(load);

const open = (id: string) => router.push(`${BASE}/${id}`);

async function close(): Promise<void> {
  chosenEntry.value = null;
  prefill.value = null;
  if (selectedId.value !== null) await router.push(BASE);
}

async function saved(id: string): Promise<void> {
  const fromLog = prefill.value !== null;
  chosenEntry.value = null;
  prefill.value = null;
  await load();
  if (fromLog) {
    mode.value = 'doorverwijzingen';
  }
  if (id !== selectedId.value) await open(id);
}

async function removed(): Promise<void> {
  await close();
  await load();
}

async function ignored(): Promise<void> {
  chosenEntry.value = null;
  await load();
}

async function selectMode(next: string): Promise<void> {
  mode.value = next;
  chosenEntry.value = null;
  prefill.value = null;
  if (selectedId.value !== null) await router.push(BASE);
}
</script>

<template>
  <SplitView :panel-open="panelOpen">
    <PageHeader title="Doorverwijzingen" :subtitle="subtitle">
      <template #actions>
        <AppButton icon="plus" @click="((mode = 'doorverwijzingen'), open('nieuw'))">Nieuwe doorverwijzing</AppButton>
      </template>
    </PageHeader>
    <div class="redirects-filters">
      <FilterChips :model-value="mode" :chips="chips" label="Lijst" @update:model-value="selectMode" />
      <FilterBar v-model:search="search" search-label="Zoek op adres" :collapsed="panelOpen" />
    </div>
    <DataList
      v-if="showingRedirects"
      :columns="redirectColumns"
      :rows="redirectRows"
      :row-key="(row) => row.id"
      caption="Doorverwijzingen"
      :selected-key="selectedId"
      :loading="loading"
      :error="loadError"
      :compact="panelOpen"
      empty-text="Geen doorverwijzingen gevonden"
      @select="open($event.id)"
      @retry="load"
    >
      <template #card="{ row }">
        <span class="redirects-card">
          <strong class="redirects-path">{{ row.from_path }}</strong>
          <span class="redirects-sub">naar {{ row.to_url }}</span>
        </span>
      </template>
    </DataList>
    <DataList
      v-else
      :columns="notFoundColumns"
      :rows="notFoundRows"
      :row-key="(row) => row.id"
      caption="Adressen die niet gevonden zijn"
      :selected-key="chosenEntry?.id ?? null"
      :loading="loading"
      :error="loadError"
      :compact="panelOpen"
      empty-text="Geen adressen gevonden die ontbreken"
      @select="((prefill = null), (chosenEntry = $event))"
      @retry="load"
    >
      <template #card="{ row }">
        <span class="redirects-card">
          <strong class="redirects-path">{{ row.path }}</strong>
          <span class="redirects-sub">{{ row.hits }} keer gevraagd</span>
        </span>
      </template>
    </DataList>
    <template #panel>
      <RedirectPanel
        v-if="showingRedirects && selectedId"
        :id="selectedId === 'nieuw' ? null : selectedId"
        :key="selectedId"
        @saved="saved"
        @removed="removed"
        @close="close"
      />
      <RedirectPanel
        v-else-if="!showingRedirects && prefill !== null"
        :id="null"
        :key="prefill"
        :from="prefill"
        @saved="saved"
        @close="close"
      />
      <NotFoundPanel
        v-else-if="chosenEntry"
        :key="chosenEntry.id"
        :entry="chosenEntry"
        @create="prefill = $event"
        @ignored="ignored"
        @close="close"
      />
    </template>
  </SplitView>
</template>

<style scoped>
.redirects-filters,
.redirects-card {
  display: grid;
  gap: 0.75rem;
}
.redirects-card {
  gap: 0.15rem;
}
.redirects-path {
  display: block;
  color: var(--av-ink);
  font-weight: 600;
  overflow-wrap: anywhere;
}
.redirects-sub {
  font-size: 13px;
  color: var(--av-muted);
  overflow-wrap: anywhere;
}
</style>
