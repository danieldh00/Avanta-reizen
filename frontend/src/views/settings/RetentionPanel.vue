<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { getRetention, runRetention, type RetentionOverview, type RetentionRun } from '@/api/retention';
import {
  AppButton,
  ConfirmDialog,
  DataList,
  ErrorState,
  formatDateTime,
  LoadingState,
  NoticeMessage,
  showToast,
  StatusBadge,
  type DataColumn,
} from '@/components';
import { useSubmit } from '@/composables/useSubmit';

// Under Instellingen > Bewaartermijnen: what a round would clean up now, "Nu opschonen" and the last rounds. Counts
// only; the screen never shows which records.
const overview = ref<RetentionOverview | null>(null);
const loadError = ref<unknown>(null);
const confirming = ref(false);
// The round just run by hand: only set once the fresh preview is loaded, so the notice never uses old counts.
const finished = ref<RetentionRun | null>(null);
const remaining = computed(() => (overview.value?.rules ?? []).reduce((total, rule) => total + rule.count, 0));

const runColumns: DataColumn<RetentionRun>[] = [
  { key: 'started_at', label: 'Ronde', value: (run) => formatDateTime(run.started_at) },
  { key: 'trigger', label: 'Door', value: (run) => (run.trigger === 'manual' ? 'Met de hand' : 'Elke nacht') },
  { key: 'total', label: 'Opgeschoond' },
  { key: 'details', label: 'Per onderdeel', priority: 'low' },
];

async function load(): Promise<void> {
  loadError.value = null;
  try {
    overview.value = await getRetention();
  } catch (error) {
    loadError.value = error;
  }
}

onMounted(load);

const run = useSubmit(async () => {
  confirming.value = false;
  finished.value = null;
  const result = await runRetention();
  await load();
  // A round by hand stops after a while; the fresh preview tells whether something is left.
  if (loadError.value === null) finished.value = result;
  showToast(`Opgeschoond: ${String(result.total)} records`);
});

/** Asks with the count of this moment: the settings or the records may have changed since the panel opened. */
const ask = useSubmit(async () => {
  const fresh = await getRetention();
  finished.value = null; // How an earlier round ended says nothing about these new counts.
  overview.value = fresh;
  confirming.value = true;
});
const error = computed(() => ask.error.value ?? run.error.value);

const details = (round: RetentionRun): string =>
  round.counts
    .filter((count) => count.count > 0)
    .map((count) => `${count.label}: ${String(count.count)}`)
    .join(' · ') || 'Niets';
</script>

<template>
  <section class="retention" aria-labelledby="retention-title">
    <h3 id="retention-title" class="retention__title">Opschonen</h3>
    <ErrorState v-if="loadError" :error="loadError" @retry="load" />
    <LoadingState v-else-if="!overview" />
    <template v-else>
      <NoticeMessage v-if="!overview.enabled" tone="warning">
        Opschonen van persoonsgegevens staat uit; alleen sessies, links, auditlog en mislukte taken worden nog
        opgeschoond. Zet het weer aan zodra het kan.
      </NoticeMessage>
      <p class="retention__intro">Een ronde ruimt nu op:</p>
      <ul class="retention__rules">
        <li v-for="rule in overview.rules" :key="rule.key">
          <span>{{ rule.label }}</span>
          <strong>{{ rule.count }}</strong>
        </li>
      </ul>
      <NoticeMessage v-if="finished?.failed" tone="error">
        Een deel van de ronde is niet gelukt. Kijk in het logboek welk onderdeel dat is.
      </NoticeMessage>
      <NoticeMessage v-else-if="finished && remaining > 0" tone="warning">
        Nog niet alles is opgeschoond (nog open: {{ remaining }}). Start de ronde nog een keer.
      </NoticeMessage>
      <NoticeMessage v-if="error" tone="error">{{ error }}</NoticeMessage>
      <div>
        <AppButton variant="outline" :busy="ask.busy.value || run.busy.value" @click="ask.submit"
          >Nu opschonen</AppButton
        >
      </div>
      <DataList
        :columns="runColumns"
        :rows="overview.runs"
        :row-key="(round) => round.id"
        caption="Laatste rondes"
        empty-text="Nog geen rondes"
      >
        <template #cell-total="{ row }">
          <StatusBadge v-if="row.failed" tone="danger">Deels mislukt</StatusBadge>
          {{ row.total }}
        </template>
        <template #cell-details="{ row }">
          <span class="retention__details">{{ details(row) }}</span>
        </template>
        <template #card="{ row }">
          <span class="retention__card">
            <strong>{{ formatDateTime(row.started_at) }}</strong>
            <span>{{ row.trigger === 'manual' ? 'Met de hand' : 'Elke nacht' }} · {{ row.total }} opgeschoond</span>
            <StatusBadge v-if="row.failed" tone="danger">Deels mislukt</StatusBadge>
          </span>
        </template>
      </DataList>
    </template>
    <ConfirmDialog
      :open="confirming"
      title="Nu opschonen?"
      confirm-label="Opschonen"
      danger
      @confirm="run.submit"
      @cancel="confirming = false"
    >
      Deze ronde ruimt {{ remaining }} records op. Alles wat over de bewaartermijn is, wordt nu gewist of
      geanonimiseerd. Dat kan niet ongedaan worden gemaakt.
    </ConfirmDialog>
  </section>
</template>

<style scoped>
.retention {
  display: grid;
  gap: 0.75rem;
  padding: 1rem;
  border: 1px solid var(--av-line);
  border-radius: var(--av-radius);
  background: var(--av-surface);
}
.retention__title {
  margin: 0;
  font-size: 16px;
  color: var(--av-ink);
}
.retention__intro {
  margin: 0;
  color: var(--av-text);
}
.retention__rules {
  display: grid;
  gap: 0.35rem;
  margin: 0;
  padding: 0;
  list-style: none;
}
.retention__rules li {
  display: flex;
  justify-content: space-between;
  gap: 1rem;
  padding: 0.35rem 0;
  border-bottom: 1px solid var(--av-line);
}
.retention__details {
  display: block;
  max-width: 50ch;
  white-space: normal;
  font-size: 13px;
  color: var(--av-muted);
}
.retention__card {
  display: grid;
  gap: 0.15rem;
}
</style>
