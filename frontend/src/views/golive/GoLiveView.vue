<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { RouterLink } from 'vue-router';
import { getGoLiveCheck, type GoLiveLine, type GoLiveResult } from '@/api/golive';
import {
  DataList,
  ErrorState,
  LoadingState,
  NoticeMessage,
  PageContainer,
  PageHeader,
  StatusBadge,
  type BadgeTone,
  type DataColumn,
} from '@/components';

// Beheer > Livegang-controle: per group the steps of the go-live that the application can check itself, with their
// state and a link to where they are arranged. Read only; the steps themselves are in docs/GO-LIVE.md.
const result = ref<GoLiveResult | null>(null);
const loadError = ref<unknown>(null);

const TONES: Record<GoLiveLine['state'], BadgeTone> = {
  klaar: 'success',
  open: 'warning',
  handmatig: 'info',
  later: 'neutral',
};

const columns: DataColumn<GoLiveLine>[] = [
  { key: 'label', label: 'Stap', value: (line) => line.label },
  { key: 'state', label: 'Stand', value: (line) => line.state_label },
  { key: 'detail', label: 'Toelichting', wrap: true, value: (line) => line.detail },
];

async function load(): Promise<void> {
  loadError.value = null;
  result.value = null;
  try {
    result.value = await getGoLiveCheck();
  } catch (caught) {
    loadError.value = caught;
  }
}

onMounted(load);
</script>

<template>
  <PageContainer>
    <PageHeader title="Livegang-controle" />
    <ErrorState v-if="loadError" :error="loadError" @retry="load" />
    <LoadingState v-else-if="!result" />
    <div v-else class="go-live">
      <NoticeMessage :tone="result.open === 0 ? 'success' : 'warning'">
        {{
          result.open === 0
            ? 'Alles wat de app kan controleren is klaar voor de livegang.'
            : result.open === 1
              ? 'Er staat nog 1 stap open voor de livegang.'
              : `Er staan nog ${String(result.open)} stappen open voor de livegang.`
        }}
      </NoticeMessage>
      <p class="go-live__intro">
        Wat hier staat, controleert de app zelf op de huidige instellingen. De volledige lijst met stappen voor de dag
        van de overstap staat in het draaiboek voor de livegang.
      </p>
      <section v-for="group in result.groups" :key="group.title" class="go-live__group">
        <h2 class="go-live__title">{{ group.title }}</h2>
        <DataList
          :columns="columns"
          :rows="group.checks"
          :row-key="(line) => line.label"
          :caption="`Livegang-controle: ${group.title}`"
          readonly
        >
          <template #cell-state="{ row }">
            <StatusBadge :tone="TONES[row.state]">{{ row.state_label }}</StatusBadge>
          </template>
          <template #cell-detail="{ row }">
            {{ row.detail }}
            <RouterLink v-if="row.href" :to="row.href" class="go-live__link">Regelen</RouterLink>
          </template>
        </DataList>
      </section>
    </div>
  </PageContainer>
</template>

<style scoped>
.go-live {
  display: grid;
  gap: 1rem;
  max-width: 1100px;
}
.go-live__intro {
  margin: 0;
  color: var(--av-text);
}
.go-live__group {
  display: grid;
  gap: 0.5rem;
}
.go-live__title {
  margin: 0.5rem 0 0;
  font-size: 18px;
  color: var(--av-ink);
}
.go-live__link {
  margin-left: 0.25rem;
  white-space: nowrap;
}
</style>
