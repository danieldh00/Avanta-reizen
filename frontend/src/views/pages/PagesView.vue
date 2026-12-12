<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { listPages, type PageSummary } from '@/api/pages';
import { AppButton, DataList, FilterBar, PageHeader, SplitView, StatusBadge, type DataColumn } from '@/components';
import PagePanel from './PagePanel.vue';

// Pagina's (right `content`): all pages of the site by address, with a search on address and title. The panel
// follows the URL: /app/paginas/<id> or /app/paginas/nieuw.
const route = useRoute();
const router = useRouter();
const BASE = '/app/paginas';

const pages = ref<PageSummary[]>([]);
const loading = ref(true);
const loadError = ref<unknown>(null);
const search = ref('');

const columns: DataColumn<PageSummary>[] = [
  { key: 'title', label: 'Pagina' },
  { key: 'published', label: 'Status' },
];

const selectedId = computed(() => (typeof route.params.id === 'string' ? route.params.id : null));
const isNew = computed(() => selectedId.value === 'nieuw');
const panelOpen = computed(() => selectedId.value !== null);
const rows = computed(() => {
  const term = search.value.trim().toLocaleLowerCase('nl');
  return pages.value.filter(
    (page) => term === '' || `${page.title} ${page.path}`.toLocaleLowerCase('nl').includes(term),
  );
});

async function load(): Promise<void> {
  loading.value = true;
  loadError.value = null;
  try {
    pages.value = await listPages();
  } catch (error) {
    loadError.value = error;
  } finally {
    loading.value = false;
  }
}

onMounted(load);

const open = (id: string) => router.push(`${BASE}/${id}`);
const close = () => router.push(BASE);

/** After a change: reload the list (title, address and status may change) and show the page. */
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
    <PageHeader title="Pagina's" :subtitle="`${String(rows.length)} van ${String(pages.length)}`">
      <template #actions>
        <AppButton icon="plus" @click="open('nieuw')">Nieuwe pagina</AppButton>
      </template>
    </PageHeader>
    <FilterBar v-model:search="search" search-label="Zoek op titel of adres" :collapsed="panelOpen" />
    <DataList
      :columns="columns"
      :rows="rows"
      :row-key="(page) => page.id"
      caption="Pagina's"
      :selected-key="selectedId"
      :loading="loading"
      :error="loadError"
      :compact="panelOpen"
      empty-text="Geen pagina's gevonden"
      @select="open($event.id)"
      @retry="load"
    >
      <template #cell-title="{ row }">
        <strong class="pages-title">{{ row.title }}</strong>
        <span class="pages-sub">{{ row.path }}</span>
      </template>
      <template #cell-published="{ row }">
        <span class="pages-badges">
          <StatusBadge :tone="row.published ? 'success' : 'neutral'">{{
            row.published ? 'Online' : 'Offline'
          }}</StatusBadge>
          <StatusBadge v-if="row.has_draft" tone="warning">Concept</StatusBadge>
        </span>
      </template>
      <template #card="{ row }">
        <strong class="pages-title">{{ row.title }}</strong>
        <span class="pages-sub">
          {{ row.published ? 'Online' : 'Offline' }}{{ row.has_draft ? ' · concept' : '' }} · {{ row.path }}
        </span>
      </template>
    </DataList>
    <template #panel>
      <PagePanel
        v-if="panelOpen && selectedId"
        :id="isNew ? null : selectedId"
        :key="selectedId"
        :pages="pages"
        @saved="saved"
        @removed="removed"
        @close="close"
      />
    </template>
  </SplitView>
</template>

<style scoped>
.pages-title {
  display: block;
  color: var(--av-ink);
  font-weight: 600;
}
.pages-sub {
  display: block;
  font-size: 13px;
  color: var(--av-muted);
  overflow-wrap: anywhere;
}
.pages-badges {
  display: inline-flex;
  flex-wrap: wrap;
  gap: 0.3rem;
}
</style>
