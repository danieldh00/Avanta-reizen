<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { getQueue, type FailedJob, type QueueState } from '@/api/queue';
import {
  AppButton,
  DataList,
  formatDateTime,
  NoticeMessage,
  PageHeader,
  SplitView,
  type DataColumn,
} from '@/components';
import FailedJobPanel from './FailedJobPanel.vue';

// Beheer > Wachtrij (right `systeem`): how many jobs wait and which ones failed. Every mail goes through this queue;
// a failed job opens in the side panel (/app/beheer/wachtrij/<id>) to try it again or remove it.
const route = useRoute();
const router = useRouter();
const state = ref<QueueState | null>(null);
const loading = ref(true);
const loadError = ref<unknown>(null);

const columns: DataColumn<FailedJob>[] = [
  { key: 'job', label: 'Taak' },
  { key: 'failed_at', label: 'Mislukt op', value: (job) => formatDateTime(job.failed_at) },
  { key: 'error', label: 'Fout', priority: 'low' },
];

const selectedId = computed(() => (typeof route.params.id === 'string' ? route.params.id : null));
const jobs = computed(() => state.value?.failed_jobs ?? []);
const selected = computed(() => jobs.value.find((job) => job.id === selectedId.value) ?? null);
const subtitle = computed(() =>
  state.value === null ? undefined : `${String(state.value.waiting)} wachtend · ${String(state.value.failed)} mislukt`,
);

async function load(): Promise<void> {
  loading.value = true;
  loadError.value = null;
  try {
    state.value = await getQueue();
  } catch (error) {
    loadError.value = error;
  } finally {
    loading.value = false;
  }
}

onMounted(load);

function open(id: string): void {
  void router.push({ name: 'queue', params: { id } });
}

function close(): void {
  void router.push('/app/beheer/wachtrij');
}

/** After retry or removal the job is gone from the failed list: reload the counts and close the panel. */
async function handled(): Promise<void> {
  close();
  await load();
}
</script>

<template>
  <SplitView :panel-open="selected !== null">
    <PageHeader title="Wachtrij" :subtitle="subtitle">
      <template #actions>
        <AppButton variant="secondary" :busy="loading" @click="load">Vernieuwen</AppButton>
      </template>
    </PageHeader>
    <NoticeMessage>
      Alle mail van de app gaat via deze wachtrij in de achtergrond weg. Een taak die na drie pogingen nog mislukt,
      staat hieronder en wordt na 30 dagen vanzelf verwijderd. Los eerst de oorzaak op (bijv. de mailserver onder
      Instellingen &gt; E-mail) en probeer de taak dan opnieuw.
    </NoticeMessage>
    <DataList
      :columns="columns"
      :rows="jobs"
      :row-key="(job) => job.id"
      caption="Mislukte taken"
      :selected-key="selectedId"
      :loading="loading"
      :error="loadError"
      :compact="selected !== null"
      empty-text="Geen mislukte taken"
      @select="open($event.id)"
      @retry="load"
    >
      <template #cell-job="{ row }">
        <strong class="queue-job">{{ row.job }}</strong>
      </template>
      <template #cell-error="{ row }">
        <span class="queue-error">{{ row.error }}</span>
      </template>
      <template #card="{ row }">
        <span class="queue-card">
          <strong class="queue-job">{{ row.job }}</strong>
          <span class="queue-error">{{ formatDateTime(row.failed_at) }}</span>
        </span>
      </template>
    </DataList>
    <template #panel>
      <FailedJobPanel v-if="selected" :key="selected.id" :job="selected" @handled="handled" @close="close" />
    </template>
  </SplitView>
</template>

<style scoped>
.queue-job {
  color: var(--av-ink);
  font-weight: 600;
}
.queue-error {
  display: block;
  max-width: 60ch;
  white-space: normal;
  font-size: 13px;
  color: var(--av-muted);
  overflow-wrap: anywhere;
}
.queue-card {
  display: grid;
  gap: 0.15rem;
}
</style>
