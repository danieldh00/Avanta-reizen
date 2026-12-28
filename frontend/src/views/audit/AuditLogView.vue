<script setup lang="ts">
import { computed, onMounted, onUnmounted, reactive, ref, watch } from 'vue';
import {
  auditChoices,
  auditExportUrl,
  EMPTY_AUDIT_FILTER,
  listAudit,
  SYSTEM_ACTOR,
  type AuditChoices,
  type AuditEntry,
  type AuditFilter,
  type AuditPage,
} from '@/api/audit';
import {
  AppButton,
  DataList,
  DateInput,
  ExportButton,
  FilterBar,
  formatDateTime,
  INCOMPLETE_DATE,
  ListPagination,
  PageHeader,
  SelectInput,
  SplitView,
  type DataColumn,
  type SelectOption,
} from '@/components';
import AuditEntryPanel from './AuditEntryPanel.vue';

// Auditlog (right `gebruikers`): who did what and when, read-only, newest first. Filters on user, action, kind of
// record and period, a free search, paging by 50 and the same selection as Excel export. A row opens the whole entry
// in the side panel.
const SEARCH_DELAY_MS = 300;
/** Longest record id shown in full; the whole id is in the tooltip and the export. */
const RECORD_ID_MAX = 8;

const filter = reactive<AuditFilter>({ ...EMPTY_AUDIT_FILTER });
const page = ref(1);
const result = ref<AuditPage | null>(null);
const loading = ref(true);
const loadError = ref<unknown>(null);
const selectedId = ref<string | null>(null);
const choices = ref<AuditChoices>({ users: [], actions: [], subjects: [] });
let searchTimer: ReturnType<typeof setTimeout> | undefined;
let requestNumber = 0;

const columns: DataColumn<AuditEntry>[] = [
  { key: 'occurred_at', label: 'Tijdstip', value: (entry) => formatDateTime(entry.occurred_at) },
  { key: 'actor', label: 'Gebruiker', value: actorName },
  { key: 'action', label: 'Actie', wrap: true },
  { key: 'subject', label: 'Record', priority: 'low' },
  { key: 'ip', label: 'IP-reeks', priority: 'low', value: (entry) => entry.ip ?? '–' },
];

const userOptions = computed<SelectOption[]>(() => [
  { value: SYSTEM_ACTOR, label: 'Systeem of onbekend' },
  ...choices.value.users.map((user) => ({ value: user.id, label: user.name })),
]);
const known = (date: string): string => (date === INCOMPLETE_DATE ? '' : date);
/** The filters as they are used: a date that is still being typed does not filter yet. */
const applied = computed<AuditFilter>(() => ({ ...filter, from: known(filter.from), to: known(filter.to) }));
const choicesOf = ({ user, action, subject, from, to }: AuditFilter): string[] => [user, action, subject, from, to];
const activeCount = computed(() => choicesOf(applied.value).filter((value) => value !== '').length);
const hasFilter = computed(() => activeCount.value > 0 || filter.search.trim() !== '');
const exportHref = computed(() => auditExportUrl(applied.value));
const selected = computed(() => result.value?.items.find((entry) => entry.id === selectedId.value) ?? null);

function actorName(entry: AuditEntry): string {
  if (entry.actor_name !== null) return entry.actor_name;
  return entry.actor_id === null ? 'Systeem of onbekend' : 'Verwijderde gebruiker';
}

function shortId(id: string): string {
  return id.length > RECORD_ID_MAX ? `${id.slice(0, RECORD_ID_MAX)}…` : id;
}

async function load(): Promise<void> {
  const current = ++requestNumber;
  loading.value = true;
  loadError.value = null;
  try {
    const loaded = await listAudit(applied.value, page.value);
    if (current === requestNumber) result.value = loaded;
  } catch (error) {
    if (current === requestNumber) loadError.value = error;
  } finally {
    if (current === requestNumber) loading.value = false;
  }
}

/** Back to the first page with the current filters (or reload when already there). */
function reload(): void {
  if (page.value === 1) void load();
  else page.value = 1;
}

function clearFilters(): void {
  Object.assign(filter, EMPTY_AUDIT_FILTER);
}

watch(page, () => void load());
watch(
  () => choicesOf(applied.value).join('\n'),
  () => {
    reload();
  },
);
watch(
  () => filter.search,
  () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(reload, SEARCH_DELAY_MS);
  },
);

onMounted(() => {
  void load();
  // The choices only fill the filters; without them the list still works.
  auditChoices().then(
    (loaded) => (choices.value = loaded),
    () => undefined,
  );
});
onUnmounted(() => {
  clearTimeout(searchTimer);
});
</script>

<template>
  <SplitView :panel-open="selected !== null">
    <PageHeader
      title="Auditlog"
      subtitle="Wie wat deed en wanneer. Waarden en persoonsgegevens worden nooit gelogd; het IP-adres alleen ingekort."
    >
      <template #actions>
        <ExportButton :href="exportHref" />
      </template>
    </PageHeader>
    <FilterBar
      v-model:search="filter.search"
      search-label="Zoek op actie of record"
      :active-count="activeCount"
      :collapsed="selected !== null"
    >
      <template #more>
        <SelectInput v-model="filter.user" label="Gebruiker" :options="userOptions" placeholder="Alle gebruikers" />
        <SelectInput v-model="filter.action" label="Actie" :options="choices.actions" placeholder="Alle acties" />
        <SelectInput
          v-model="filter.subject"
          label="Soort record"
          :options="choices.subjects"
          placeholder="Alle soorten"
        />
        <DateInput v-model="filter.from" label="Van" :max="filter.to || undefined" />
        <DateInput v-model="filter.to" label="Tot en met" :min="filter.from || undefined" />
        <AppButton v-if="hasFilter" variant="secondary" @click="clearFilters">Alles tonen</AppButton>
      </template>
    </FilterBar>
    <DataList
      :columns="columns"
      :rows="result?.items ?? []"
      :row-key="(entry) => entry.id"
      caption="Auditlog"
      :loading="loading"
      :error="loadError"
      :selected-key="selectedId"
      :compact="selected !== null"
      :empty-text="hasFilter ? 'Geen regels bij deze filters' : 'Nog geen regels'"
      @select="selectedId = $event.id"
      @retry="load"
    >
      <template #cell-action="{ row }">
        <span class="audit-action">{{ row.action_label }}</span>
        <span v-if="row.details" class="audit-sub">{{ row.details }}</span>
      </template>
      <template #cell-subject="{ row }">
        <span v-if="row.subject_label" :title="row.subject_id ?? undefined"
          >{{ row.subject_label }}<template v-if="row.subject_id"> #{{ shortId(row.subject_id) }}</template></span
        >
        <template v-else>–</template>
      </template>
      <template #card="{ row }">
        <span class="audit-card">
          <strong class="audit-action">{{ row.action_label }}</strong>
          <span class="audit-sub">{{ formatDateTime(row.occurred_at) }} · {{ actorName(row) }}</span>
          <span v-if="row.details" class="audit-sub">{{ row.details }}</span>
        </span>
      </template>
      <template #footer>
        <ListPagination v-if="result" v-model:page="page" :total="result.total" :page-size="result.page_size" />
      </template>
    </DataList>
    <template #panel>
      <AuditEntryPanel
        v-if="selected"
        :key="selected.id"
        :entry="selected"
        :actor="actorName(selected)"
        @close="selectedId = null"
      />
    </template>
  </SplitView>
</template>

<style scoped>
.audit-action {
  display: block;
  color: var(--av-ink);
  font-weight: 600;
}
.audit-sub {
  display: block;
  font-size: 13px;
  color: var(--av-muted);
  overflow-wrap: anywhere;
}
.audit-card {
  display: grid;
  gap: 0.15rem;
}
</style>
