<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { listInfobriefs, type InfobriefSummary } from '@/api/infobrief';
import { AppButton, DataList, formatDate, PageHeader, SplitView, StatusBadge, type DataColumn } from '@/components';
import InfobriefPanel from './InfobriefPanel.vue';

// Infobrief (right `infobrief`): the mailings to the participants of a departure, newest first. The panel follows the
// URL: /app/infobrief/<id> or /app/infobrief/nieuw.
const route = useRoute();
const router = useRouter();
const BASE = '/app/infobrief';

const items = ref<InfobriefSummary[] | null>(null);
const loadError = ref<unknown>(null);

const columns: DataColumn<InfobriefSummary>[] = [
  { key: 'title', label: 'Infobrief' },
  { key: 'trip_title', label: 'Reis', priority: 'low' },
  { key: 'status', label: 'Status' },
];

const selectedId = computed(() =>
  typeof route.params.id === 'string' && route.params.id !== '' ? route.params.id : null,
);
const isNew = computed(() => selectedId.value === 'nieuw');
const panelOpen = computed(() => selectedId.value !== null);
const tone = (item: InfobriefSummary) =>
  item.status === 'verzonden' ? 'success' : item.status === 'verzenden' ? 'info' : 'neutral';
const title = (item: InfobriefSummary) => (item.title === '' ? 'Zonder onderwerp' : item.title);
const tripLine = (item: InfobriefSummary) =>
  `${item.trip_title}${item.departure_date ? ` · ${formatDate(item.departure_date)}` : ''}`;
const problems = (item: InfobriefSummary) => item.counts.failed + item.counts.uncertain;

async function load(): Promise<void> {
  loadError.value = null;
  try {
    items.value = (await listInfobriefs()).items;
  } catch (caught) {
    loadError.value = caught;
  }
}
onMounted(load);

const open = (id: string) => router.push(`${BASE}/${id}`);
const close = () => router.push(BASE);

/** After a change: reload the list (subject and counts change) and show the infobrief. */
async function saved(id: string): Promise<void> {
  await load();
  if (id !== selectedId.value) await open(id);
}

async function removed(): Promise<void> {
  await close();
  await load();
}
</script>

<template>
  <SplitView :panel-open="panelOpen">
    <PageHeader title="Infobrief" :subtitle="items ? `${String(items.length)} infobrieven` : undefined">
      <template #actions>
        <AppButton icon="plus" @click="open('nieuw')">Nieuwe infobrief</AppButton>
      </template>
    </PageHeader>
    <DataList
      :columns="columns"
      :rows="items ?? []"
      :row-key="(item) => item.id"
      caption="Infobrieven"
      :selected-key="selectedId"
      :loading="items === null && loadError === null"
      :error="loadError"
      :compact="panelOpen"
      empty-text="Nog geen infobrieven"
      @select="open($event.id)"
      @retry="load"
    >
      <template #cell-title="{ row }">
        <strong class="infobrief-title">{{ title(row) }}</strong>
        <span class="infobrief-sub">{{ tripLine(row) }}</span>
      </template>
      <template #cell-status="{ row }">
        <span class="infobrief-badges">
          <StatusBadge :tone="tone(row)">{{ row.status_label }}</StatusBadge>
          <StatusBadge v-if="problems(row) > 0" tone="warning">{{ problems(row) }} niet gelukt</StatusBadge>
        </span>
      </template>
      <template #card="{ row }">
        <strong class="infobrief-title">{{ title(row) }}</strong>
        <span class="infobrief-sub">{{ row.status_label }} · {{ tripLine(row) }}</span>
      </template>
    </DataList>
    <template #panel>
      <InfobriefPanel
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
.infobrief-title {
  display: block;
  color: var(--av-ink);
  font-weight: 600;
}
.infobrief-sub {
  display: block;
  font-size: 13px;
  color: var(--av-muted);
}
.infobrief-badges {
  display: inline-flex;
  flex-wrap: wrap;
  gap: 0.3rem;
}
</style>
