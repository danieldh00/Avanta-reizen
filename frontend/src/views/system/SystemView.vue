<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { getSystem, runChecks, type Incident, type SystemState } from '@/api/monitoring';
import {
  AppButton,
  ErrorState,
  formatDateTime,
  LoadingState,
  NoticeMessage,
  PageHeader,
  showToast,
  SplitView,
  StatusBadge,
} from '@/components';
import { useSubmit } from '@/composables/useSubmit';
import { CHECK_STATES } from './states';

// Beheer > Systeem (right `systeem`): the last round of the monitoring (every 5 minutes in the background), the open
// and recently closed incidents and the software versions. "Nu controleren" runs a round at once. Alerts by mail,
// webhook and heartbeat are set under Instellingen > Systeem.
const state = ref<SystemState | null>(null);
const loading = ref(true);
const loadError = ref<unknown>(null);

const subtitle = computed(() => {
  const round = state.value?.monitoring;
  if (state.value === null) return undefined;
  return round ? `Laatste controle ${formatDateTime(round.checked_at)}` : 'Nog niet gecontroleerd';
});

const software = computed(() => {
  const system = state.value;
  if (system === null) return [];
  return [
    { label: 'Versie', value: system.version ?? '–' },
    { label: 'Omgeving', value: system.environment },
    { label: 'PHP', value: system.php },
    { label: 'Laravel', value: system.laravel },
    { label: 'PostgreSQL', value: system.database ?? '–' },
    { label: 'Laatste migratie', value: system.last_migration ?? '–' },
  ];
});

async function load(): Promise<void> {
  loading.value = true;
  loadError.value = null;
  try {
    state.value = await getSystem();
  } catch (error) {
    loadError.value = error;
  } finally {
    loading.value = false;
  }
}

const check = useSubmit(async () => {
  const round = await runChecks();
  if (state.value !== null) state.value = { ...state.value, ...round };
  showToast('Controle uitgevoerd');
});

function period(incident: Incident): string {
  const opened = formatDateTime(incident.opened_at);
  return incident.closed_at ? `${opened} tot ${formatDateTime(incident.closed_at)}` : `Sinds ${opened}`;
}

onMounted(load);
</script>

<template>
  <SplitView :panel-open="false">
    <div class="system">
      <PageHeader title="Systeem" :subtitle="subtitle">
        <template #actions>
          <AppButton :busy="check.busy.value" :disabled="state === null" @click="check.submit"
            >Nu controleren</AppButton
          >
        </template>
      </PageHeader>
      <LoadingState v-if="loading" />
      <ErrorState v-else-if="loadError" :error="loadError" @retry="load" />
      <template v-else-if="state">
        <NoticeMessage v-if="check.error.value" tone="error">{{ check.error.value }}</NoticeMessage>
        <NoticeMessage>
          De achtergrond controleert elke 5 minuten. Een nieuw probleem gaat per mail (en eventueel webhook) naar het
          meldadres onder Instellingen &gt; Systeem; daar zet je de bewaking ook aan of uit.
        </NoticeMessage>

        <section class="system__section" aria-labelledby="system-checks">
          <h2 id="system-checks" class="system__heading">Controles</h2>
          <p v-if="!state.monitoring" class="system__empty">Nog geen controle gedaan. Klik op Nu controleren.</p>
          <ul v-else class="system__list">
            <li v-for="item in state.monitoring.checks" :key="item.key" class="system__item">
              <span class="system__name">{{ item.label }}</span>
              <StatusBadge :tone="CHECK_STATES[item.state].tone">{{ CHECK_STATES[item.state].label }}</StatusBadge>
              <span class="system__message">{{ item.message }}</span>
            </li>
          </ul>
        </section>

        <section class="system__section" aria-labelledby="system-open">
          <h2 id="system-open" class="system__heading">Open meldingen</h2>
          <p v-if="state.incidents.open.length === 0" class="system__empty">Geen open meldingen.</p>
          <ul v-else class="system__list">
            <li v-for="incident in state.incidents.open" :key="incident.id" class="system__item">
              <span class="system__name">{{ incident.check }}</span>
              <StatusBadge :tone="CHECK_STATES[incident.severity].tone">{{
                CHECK_STATES[incident.severity].label
              }}</StatusBadge>
              <span class="system__message">{{ incident.message }} · {{ period(incident) }}</span>
            </li>
          </ul>
        </section>

        <section class="system__section" aria-labelledby="system-closed">
          <h2 id="system-closed" class="system__heading">Opgeloste meldingen</h2>
          <p v-if="state.incidents.closed.length === 0" class="system__empty">Nog geen opgeloste meldingen.</p>
          <ul v-else class="system__list">
            <li v-for="incident in state.incidents.closed" :key="incident.id" class="system__item">
              <span class="system__name">{{ incident.check }}</span>
              <StatusBadge tone="outline">Opgelost</StatusBadge>
              <span class="system__message">{{ incident.message }} · {{ period(incident) }}</span>
            </li>
          </ul>
        </section>

        <section class="system__section" aria-labelledby="system-software">
          <h2 id="system-software" class="system__heading">Software</h2>
          <dl class="system__software">
            <template v-for="row in software" :key="row.label">
              <dt>{{ row.label }}</dt>
              <dd>{{ row.value }}</dd>
            </template>
          </dl>
        </section>
      </template>
    </div>
  </SplitView>
</template>

<style scoped>
.system {
  display: grid;
  gap: 1.25rem;
}
.system__section {
  display: grid;
  gap: 0.6rem;
}
.system__heading {
  margin: 0;
  font-size: 18px;
  color: var(--av-ink);
}
.system__empty {
  margin: 0;
  color: var(--av-muted);
}
.system__list {
  display: grid;
  margin: 0;
  padding: 0;
  list-style: none;
  border: 1px solid var(--av-line);
  border-radius: 8px;
  background: #fff;
}
.system__item {
  display: grid;
  grid-template-columns: minmax(10rem, 14rem) max-content 1fr;
  align-items: center;
  gap: 0.4rem 1rem;
  padding: 0.7rem 1rem;
}
.system__item + .system__item {
  border-top: 1px solid var(--av-line);
}
.system__name {
  color: var(--av-ink);
  font-weight: 600;
}
.system__message {
  color: var(--av-muted);
  font-size: 14px;
  overflow-wrap: anywhere;
}
.system__software {
  display: grid;
  grid-template-columns: max-content 1fr;
  gap: 0.5rem 1.25rem;
  margin: 0;
}
.system__software dt {
  color: var(--av-muted);
  font-weight: 600;
}
.system__software dd {
  margin: 0;
  color: var(--av-ink);
  overflow-wrap: anywhere;
}
@media (max-width: 799px) {
  .system__item {
    grid-template-columns: 1fr max-content;
  }
  .system__message {
    grid-column: 1 / -1;
  }
}
</style>
