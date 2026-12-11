<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { KIND_LABELS, listCategories, type CategoryKind, type CategorySummary } from '@/api/categories';
import {
  AppButton,
  DataList,
  FilterBar,
  FilterChips,
  PageHeader,
  SplitView,
  StatusBadge,
  type DataColumn,
  type FilterChip,
} from '@/components';
import CategoryPanel from './CategoryPanel.vue';

// Reistypes en landen (right `reizen`): all categories in one list with a quick filter per kind and a search on
// name, slug and ISO code. The panel follows the URL: /app/reistypes-en-landen/<id> or /app/reistypes-en-landen/nieuw.
const route = useRoute();
const router = useRouter();
const BASE = '/app/reistypes-en-landen';

const categories = ref<CategorySummary[]>([]);
const loading = ref(true);
const loadError = ref<unknown>(null);
const search = ref('');
const kind = ref<CategoryKind | 'alle'>('type');

const columns: DataColumn<CategorySummary>[] = [
  { key: 'name', label: 'Naam' },
  { key: 'kind', label: 'Soort', value: (category) => KIND_LABELS[category.kind] },
  { key: 'photo_count', label: "Foto's", align: 'end', priority: 'low', value: (category) => category.photo_count },
  { key: 'show_on_home', label: 'Homepage', priority: 'low' },
];

const selectedId = computed(() => (typeof route.params.id === 'string' ? route.params.id : null));
const isNew = computed(() => selectedId.value === 'nieuw');
const panelOpen = computed(() => selectedId.value !== null);

const chips = computed<FilterChip[]>(() => {
  const count = (value: CategoryKind) => categories.value.filter((category) => category.kind === value).length;
  return [
    { value: 'type', label: 'Reistypes', count: count('type') },
    { value: 'bestemming', label: 'Landen', count: count('bestemming') },
    { value: 'overig', label: 'Overig', count: count('overig') },
    { value: 'alle', label: 'Alle', count: categories.value.length },
  ];
});

const rows = computed(() => {
  const term = search.value.trim().toLowerCase();
  return categories.value.filter(
    (category) =>
      (kind.value === 'alle' || category.kind === kind.value) &&
      (term === '' || `${category.name} ${category.slug} ${category.iso_code ?? ''}`.toLowerCase().includes(term)),
  );
});

async function load(): Promise<void> {
  loading.value = true;
  loadError.value = null;
  try {
    categories.value = await listCategories();
  } catch (error) {
    loadError.value = error;
  } finally {
    loading.value = false;
  }
}

onMounted(load);

const open = (id: string) => router.push(`${BASE}/${id}`);
const close = () => router.push(BASE);

/** After a save: reload the list (order and counts may change) and show the saved category. */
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
    <PageHeader title="Reistypes en landen" :subtitle="`${String(rows.length)} van ${String(categories.length)}`">
      <template #actions>
        <AppButton icon="plus" @click="open('nieuw')">Nieuwe categorie</AppButton>
      </template>
    </PageHeader>
    <div class="categories-filters">
      <FilterChips v-model="kind" :chips="chips" label="Soort" />
      <FilterBar v-model:search="search" search-label="Zoek op naam, slug of landcode" :collapsed="panelOpen" />
    </div>
    <DataList
      :columns="columns"
      :rows="rows"
      :row-key="(category) => category.id"
      caption="Reistypes en landen"
      :selected-key="selectedId"
      :loading="loading"
      :error="loadError"
      :compact="panelOpen"
      empty-text="Geen categorieën gevonden"
      @select="open($event.id)"
      @retry="load"
    >
      <template #cell-name="{ row }">
        <strong class="categories-name">{{ row.name }}</strong>
        <span class="categories-sub">{{ row.iso_code ? `${row.iso_code} · ` : '' }}/{{ row.slug }}/</span>
      </template>
      <template #cell-show_on_home="{ row }">
        <StatusBadge v-if="row.show_on_home" tone="info">Op homepage</StatusBadge>
      </template>
      <template #card="{ row }">
        <span class="categories-card">
          <strong class="categories-name">{{ row.name }}</strong>
          <span class="categories-sub">{{ KIND_LABELS[row.kind] }} · /{{ row.slug }}/</span>
        </span>
      </template>
    </DataList>
    <template #panel>
      <CategoryPanel
        v-if="panelOpen && selectedId"
        :id="isNew ? null : selectedId"
        :key="selectedId"
        :categories="categories"
        @saved="saved"
        @removed="removed"
        @close="close"
      />
    </template>
  </SplitView>
</template>

<style scoped>
.categories-filters {
  display: grid;
  gap: 0.75rem;
}
.categories-name {
  display: block;
  color: var(--av-ink);
  font-weight: 600;
}
.categories-sub {
  display: block;
  font-size: 13px;
  color: var(--av-muted);
  overflow-wrap: anywhere;
}
.categories-card {
  display: grid;
  gap: 0.15rem;
}
</style>
