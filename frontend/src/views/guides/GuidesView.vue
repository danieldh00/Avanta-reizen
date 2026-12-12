<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { listGuides, type GuideSummary } from '@/api/guides';
import { AppButton, DataList, FilterBar, PageHeader, SplitView, StatusBadge, type DataColumn } from '@/components';
import GuidePanel from './GuidePanel.vue';

// Reisleiders (right `reizen`): all guides in the order of the site with a search on name. The panel follows the
// URL: /app/reisleiders/<id> or /app/reisleiders/nieuw.
const route = useRoute();
const router = useRouter();
const BASE = '/app/reisleiders';

const guides = ref<GuideSummary[]>([]);
const loading = ref(true);
const loadError = ref<unknown>(null);
const search = ref('');

const fullName = (guide: GuideSummary) => [guide.name, guide.surname].filter(Boolean).join(' ');
const columns: DataColumn<GuideSummary>[] = [
  { key: 'name', label: 'Naam' },
  { key: 'published', label: 'Status' },
  { key: 'sort_order', label: 'Volgorde', align: 'end', priority: 'low', value: (guide) => guide.sort_order },
];

const selectedId = computed(() => (typeof route.params.id === 'string' ? route.params.id : null));
const isNew = computed(() => selectedId.value === 'nieuw');
const panelOpen = computed(() => selectedId.value !== null);
const rows = computed(() => {
  const term = search.value.trim().toLocaleLowerCase('nl');
  return guides.value.filter((guide) => term === '' || fullName(guide).toLocaleLowerCase('nl').includes(term));
});

async function load(): Promise<void> {
  loading.value = true;
  loadError.value = null;
  try {
    guides.value = await listGuides();
  } catch (error) {
    loadError.value = error;
  } finally {
    loading.value = false;
  }
}

onMounted(load);

const open = (id: string) => router.push(`${BASE}/${id}`);
const close = () => router.push(BASE);

/** After a save: reload the list (name, order and status may change) and show the saved guide. */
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
    <PageHeader title="Reisleiders" :subtitle="`${String(rows.length)} van ${String(guides.length)}`">
      <template #actions>
        <AppButton icon="plus" @click="open('nieuw')">Nieuwe reisleider</AppButton>
      </template>
    </PageHeader>
    <FilterBar v-model:search="search" search-label="Zoek op naam" :collapsed="panelOpen" />
    <DataList
      :columns="columns"
      :rows="rows"
      :row-key="(guide) => guide.id"
      caption="Reisleiders"
      :selected-key="selectedId"
      :loading="loading"
      :error="loadError"
      :compact="panelOpen"
      empty-text="Geen reisleiders gevonden"
      @select="open($event.id)"
      @retry="load"
    >
      <template #cell-name="{ row }">
        <span class="guides-row">
          <img v-if="row.portrait?.thumbnail_url" class="guides-portrait" :src="row.portrait.thumbnail_url" alt="" />
          <span v-else class="guides-portrait" aria-hidden="true"></span>
          <span>
            <strong class="guides-name">{{ fullName(row) }}</strong>
            <span class="guides-sub">/reisleider/{{ row.slug }}/</span>
          </span>
        </span>
      </template>
      <template #cell-published="{ row }">
        <StatusBadge :tone="row.published ? 'success' : 'neutral'">{{
          row.published ? 'Online' : 'Offline'
        }}</StatusBadge>
      </template>
      <template #card="{ row }">
        <span class="guides-row">
          <img v-if="row.portrait?.thumbnail_url" class="guides-portrait" :src="row.portrait.thumbnail_url" alt="" />
          <span v-else class="guides-portrait" aria-hidden="true"></span>
          <span>
            <strong class="guides-name">{{ fullName(row) }}</strong>
            <span class="guides-sub">{{ row.published ? 'Online' : 'Offline' }} · /reisleider/{{ row.slug }}/</span>
          </span>
        </span>
      </template>
    </DataList>
    <template #panel>
      <GuidePanel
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
.guides-row {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  min-width: 0;
}
.guides-portrait {
  flex: none;
  width: 40px;
  height: 40px;
  border-radius: 50%;
  object-fit: cover;
  background: var(--av-surface-alt);
}
.guides-name {
  display: block;
  color: var(--av-ink);
  font-weight: 600;
}
.guides-sub {
  display: block;
  font-size: 13px;
  color: var(--av-muted);
  overflow-wrap: anywhere;
}
</style>
