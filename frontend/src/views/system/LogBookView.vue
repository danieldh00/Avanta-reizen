<script setup lang="ts">
import { computed, onMounted, onUnmounted, reactive, ref, watch } from 'vue';
import { getLogBook, type LogFilter, type LogLine, type LogPage } from '@/api/monitoring';
import {
  DataList,
  FilterBar,
  formatDateTime,
  ListPagination,
  NoticeMessage,
  PageHeader,
  SelectInput,
  SplitView,
  StatusBadge,
  type DataColumn,
  type SelectOption,
} from '@/components';
import LogLinePanel from './LogLinePanel.vue';
import { levelBadge } from './states';

// Beheer > Logboek (right `systeem`): warnings and errors of the app, newest first, 50 per page. Lines are scrubbed
// of e-mail addresses and tokens before they are stored and kept as long as Instellingen > Systeem says (30 days by
// default). A line opens in full in the side panel.
const SEARCH_DELAY_MS = 300;

const levelOptions: SelectOption[] = [
  { value: 'waarschuwing', label: 'Waarschuwingen en fouten' },
  { value: 'fout', label: 'Alleen fouten' },
];

const filter = reactive<LogFilter>({ level: 'waarschuwing', search: '' });
const page = ref(1);
const result = ref<LogPage | null>(null);
const loading = ref(true);
const loadError = ref<unknown>(null);
const selectedId = ref<string | null>(null);
let searchTimer: ReturnType<typeof setTimeout> | undefined;
let requestNumber = 0;

const columns: DataColumn<LogLine>[] = [
  { key: 'logged_at', label: 'Tijdstip', value: (line) => formatDateTime(line.logged_at) },
  { key: 'level', label: 'Niveau' },
  { key: 'message', label: 'Melding' },
];

const level = computed({
  get: () => filter.level,
  set: (value: string) => (filter.level = value === 'fout' ? 'fout' : 'waarschuwing'),
});
const activeCount = computed(() => (filter.level === 'fout' ? 1 : 0));
const hasFilter = computed(() => activeCount.value > 0 || filter.search.trim() !== '');
const selected = computed(() => result.value?.data.find((line) => line.id === selectedId.value) ?? null);

async function load(): Promise<void> {
  const current = ++requestNumber;
  loading.value = true;
  loadError.value = null;
  try {
    const loaded = await getLogBook(filter, page.value);
    if (current === requestNumber) result.value = loaded;
  } catch (error) {
    if (current === requestNumber) loadError.value = error;
  } finally {
    if (current === requestNumber) loading.value = false;
  }
}

/** Back to the first page with the current filter (or reload when already there). */
function reload(): void {
  if (page.value === 1) void load();
  else page.value = 1;
}

watch(page, () => void load());
watch(() => filter.level, reload);
watch(
  () => filter.search,
  () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(reload, SEARCH_DELAY_MS);
  },
);

onMounted(load);
onUnmounted(() => {
  clearTimeout(searchTimer);
});
</script>

<template>
  <SplitView :panel-open="selected !== null">
    <PageHeader title="Logboek" subtitle="Waarschuwingen en fouten van de app, nieuwste eerst." />
    <NoticeMessage>
      E-mailadressen en sleutels worden uit elke regel gehaald voordat hij wordt bewaard. Hoe lang regels blijven staan,
      stel je in bij Instellingen &gt; Systeem.
    </NoticeMessage>
    <FilterBar
      v-model:search="filter.search"
      search-label="Zoek in meldingen"
      :active-count="activeCount"
      :collapsed="selected !== null"
    >
      <template #more>
        <SelectInput v-model="level" label="Niveau" :options="levelOptions" />
      </template>
    </FilterBar>
    <DataList
      :columns="columns"
      :rows="result?.data ?? []"
      :row-key="(line) => line.id"
      caption="Logboek"
      :loading="loading"
      :error="loadError"
      :selected-key="selectedId"
      :compact="selected !== null"
      :empty-text="hasFilter ? 'Geen regels bij dit filter' : 'Geen waarschuwingen of fouten'"
      @select="selectedId = $event.id"
      @retry="load"
    >
      <template #cell-level="{ row }">
        <StatusBadge :tone="levelBadge(row.level).tone">{{ levelBadge(row.level).label }}</StatusBadge>
      </template>
      <template #cell-message="{ row }">
        <span class="log-message">{{ row.message }}</span>
      </template>
      <template #card="{ row }">
        <span class="log-card">
          <strong class="log-message">{{ row.message }}</strong>
          <span class="log-sub">{{ formatDateTime(row.logged_at) }} · {{ levelBadge(row.level).label }}</span>
        </span>
      </template>
      <template #footer>
        <ListPagination
          v-if="result"
          v-model:page="page"
          :total="result.meta.total"
          :page-size="result.meta.per_page"
        />
      </template>
    </DataList>
    <template #panel>
      <LogLinePanel v-if="selected" :key="selected.id" :line="selected" @close="selectedId = null" />
    </template>
  </SplitView>
</template>

<style scoped>
.log-message {
  display: block;
  max-width: 70ch;
  white-space: normal;
  color: var(--av-ink);
  overflow-wrap: anywhere;
}
.log-sub {
  display: block;
  font-size: 13px;
  color: var(--av-muted);
}
.log-card {
  display: grid;
  gap: 0.15rem;
}
</style>
