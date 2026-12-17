<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { getHostTasks, markHostTask, type HostTask, type HostTasks } from '@/api/host-tasks';
import {
  AppButton,
  DataList,
  ErrorState,
  LoadingState,
  NoticeMessage,
  PageContainer,
  PageHeader,
  StatusBadge,
  formatDateTime,
  showToast,
  type DataColumn,
} from '@/components';

// Beheer > Servertaken: what must happen on the server that the automatic update cannot do itself. One fixed command
// for the Proxmox host runs every open task and ticks it off here; a task can also be ticked off by hand (audited).
const result = ref<HostTasks | null>(null);
const loadError = ref<unknown>(null);
const busyId = ref<string | null>(null);

const columns: DataColumn<HostTask>[] = [
  { key: 'title', label: 'Taak', value: (task) => task.title },
  { key: 'state', label: 'Stand', value: (task) => stateText(task) },
  { key: 'action', label: 'Actie', align: 'end' },
];

function stateText(task: HostTask): string {
  if (task.done_by === 'server') {
    return task.done_at === null ? 'Gedaan door de server' : `Gedaan door de server (${formatDateTime(task.done_at)})`;
  }
  return task.done_by === 'handmatig' ? 'Met de hand afgevinkt' : 'Open';
}

async function load(): Promise<void> {
  loadError.value = null;
  try {
    result.value = await getHostTasks();
  } catch (caught) {
    loadError.value = caught;
  }
}

async function toggle(task: HostTask): Promise<void> {
  if (busyId.value !== null) return;
  busyId.value = task.id;
  try {
    result.value = await markHostTask(task.id, !task.done);
    showToast(task.done ? 'Taak weer opengezet.' : 'Taak afgevinkt.');
  } catch (caught) {
    showToast(caught instanceof Error ? caught.message : 'Wijzigen is niet gelukt.', 'error');
  } finally {
    busyId.value = null;
  }
}

onMounted(load);
</script>

<template>
  <PageContainer>
    <PageHeader title="Servertaken" />
    <ErrorState v-if="loadError" :error="loadError" @retry="load" />
    <LoadingState v-else-if="!result" />
    <div v-else class="host-tasks">
      <p class="host-tasks__text">
        Sommige wijzigingen vragen iets op de server dat de automatische update niet zelf kan doen. Die taken staan
        hieronder. Je hoeft nooit losse commando's te typen: één vast commando voert alle openstaande taken uit en vinkt
        ze hier af.
      </p>
      <NoticeMessage :tone="result.pending === 0 ? 'success' : 'warning'">
        {{
          result.pending === 0
            ? 'Alle servertaken zijn gedaan.'
            : result.pending === 1
              ? 'Er staat 1 taak open.'
              : `Er staan ${String(result.pending)} taken open.`
        }}
      </NoticeMessage>
      <h2 class="host-tasks__title">Het vaste commando</h2>
      <p class="host-tasks__text">
        Plak dit als <strong>root</strong> in de shell van de Proxmox-host (pve). Het haalt het script op de nieuwste
        commit van main op, toont wat er openstaat en vraagt bevestiging voordat het iets doet.
      </p>
      <pre class="host-tasks__command"><code>{{ result.command }}</code></pre>
      <p class="host-tasks__help">
        Alleen kijken (verandert niets): vervang <code>openstaand</code> aan het eind door <code>status</code>. Laatste
        melding van de server: {{ result.checked_at === null ? 'nog geen' : formatDateTime(result.checked_at) }}.
      </p>
      <p class="host-tasks__help">
        Iemand beheerder maken in dit CRM (of weer toegang geven): vervang <code>openstaand</code> door
        <code>nieuw-crm-beheerder</code> gevolgd door het e-mailadres. Het tijdelijke wachtwoord staat alleen in de
        terminal; tweestapsverificatie en sessies van dat account gaan uit.
      </p>
      <h2 class="host-tasks__title">Taken</h2>
      <DataList
        :columns="columns"
        :rows="result.tasks"
        :row-key="(task) => task.id"
        caption="Servertaken"
        empty-text="Geen servertaken"
        readonly
      >
        <template #cell-title="{ row }">
          <span class="host-tasks__task">
            <strong>{{ row.title }}</strong>
            <span class="host-tasks__meta"> ({{ row.id }}, toegevoegd {{ row.added_at }})</span>
            <span class="host-tasks__description">{{ row.description }}</span>
          </span>
        </template>
        <template #cell-state="{ row }">
          <StatusBadge :tone="row.done ? 'success' : 'warning'">{{ stateText(row) }}</StatusBadge>
        </template>
        <template #cell-action="{ row }">
          <AppButton v-if="row.done_by !== 'server'" variant="outline" :busy="busyId === row.id" @click="toggle(row)">
            {{ row.done ? 'Weer openzetten' : 'Afvinken' }}
            <span class="visually-hidden">: {{ row.title }}</span>
          </AppButton>
        </template>
      </DataList>
    </div>
  </PageContainer>
</template>

<style scoped>
.host-tasks {
  display: grid;
  gap: 0.75rem;
  max-width: 1100px;
}
.host-tasks__title {
  margin: 0.5rem 0 0;
  font-size: 18px;
  color: var(--av-ink);
}
.host-tasks__text,
.host-tasks__help {
  margin: 0;
  color: var(--av-text);
}
.host-tasks__help,
.host-tasks__meta {
  font-size: 14px;
  color: var(--av-muted);
}
.host-tasks__command {
  margin: 0;
  padding: 0.75rem;
  overflow-x: auto;
  border-radius: var(--av-radius-large);
  background: var(--av-surface-alt);
  font-size: 13px;
  white-space: pre-wrap;
  word-break: break-all;
}
/* List cells do not wrap; the description of a task is a sentence or more, so this cell does. */
.host-tasks__task {
  display: block;
  min-width: 16rem;
  white-space: normal;
}
.host-tasks__description {
  display: block;
  margin-top: 0.25rem;
}
</style>
