<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { listListHeaders, type ListHeader } from '@/api/cms';
import { DataList, PageHeader, SplitView, StatusBadge, type DataColumn } from '@/components';
import ListHeaderPanel from './ListHeaderPanel.vue';

// Lijstpagina's (right `content`): the header (pretitle, title, introduction, photo) above Reizen, Reisleiders,
// Blog, Veelgestelde vragen and the booking form. The five pages are fixed; the panel follows /app/lijstpaginas/<key>.
const route = useRoute();
const router = useRouter();
const BASE = '/app/lijstpaginas';

const headers = ref<ListHeader[]>([]);
const loading = ref(true);
const loadError = ref<unknown>(null);

const columns: DataColumn<ListHeader>[] = [
  { key: 'label', label: 'Pagina' },
  { key: 'title', label: 'Titel', value: (row) => row.title },
  { key: 'image', label: 'Foto', priority: 'low' },
];

const selectedKey = computed(() => (typeof route.params.key === 'string' ? route.params.key : null));
const selected = computed(() => headers.value.find((header) => header.key === selectedKey.value) ?? null);

async function load(): Promise<void> {
  loading.value = true;
  loadError.value = null;
  try {
    headers.value = await listListHeaders();
  } catch (error) {
    loadError.value = error;
  } finally {
    loading.value = false;
  }
}

onMounted(load);

function changed(header: ListHeader): void {
  headers.value = headers.value.map((item) => (item.key === header.key ? header : item));
}
</script>

<template>
  <SplitView :panel-open="selectedKey !== null">
    <PageHeader title="Lijstpagina's" subtitle="De kop boven de overzichtspagina's van de site" />
    <DataList
      :columns="columns"
      :rows="headers"
      :row-key="(row) => row.key"
      caption="Lijstpagina's"
      :selected-key="selectedKey"
      :loading="loading"
      :error="loadError"
      :compact="selectedKey !== null"
      @select="router.push(`${BASE}/${$event.key}`)"
      @retry="load"
    >
      <template #cell-label="{ row }">
        <strong class="list-header-label">{{ row.label }}</strong>
        <span class="list-header-sub">{{ row.path || 'Bij elke reis' }}</span>
      </template>
      <template #cell-image="{ row }">
        <StatusBadge v-if="row.image" tone="info">Met foto</StatusBadge>
      </template>
      <template #card="{ row }">
        <span class="list-header-card">
          <strong class="list-header-label">{{ row.label }}</strong>
          <span class="list-header-sub">{{ row.title }}</span>
        </span>
      </template>
    </DataList>
    <template #panel>
      <ListHeaderPanel
        v-if="selected"
        :key="selected.key"
        :header="selected"
        @changed="changed"
        @close="router.push(BASE)"
      />
    </template>
  </SplitView>
</template>

<style scoped>
.list-header-label {
  display: block;
  color: var(--av-ink);
  font-weight: 600;
}
.list-header-sub {
  display: block;
  font-size: 13px;
  color: var(--av-muted);
}
.list-header-card {
  display: grid;
  gap: 0.15rem;
}
</style>
