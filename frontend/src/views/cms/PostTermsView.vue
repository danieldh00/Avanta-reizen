<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { listPostTerms, POST_TERM_LABELS, type PostTermKind, type PostTermSummary } from '@/api/cms';
import {
  AppButton,
  DataList,
  FilterBar,
  FilterChips,
  PageHeader,
  SplitView,
  type DataColumn,
  type FilterChip,
} from '@/components';
import PostTermPanel from './PostTermPanel.vue';

// Blogcategorieën en tags (right `content`): categories and tags of the blog with a quick filter per kind and a
// search on name and slug. The panel follows the URL: /app/blog/categorieen-en-tags/<id> or …/nieuw.
const route = useRoute();
const router = useRouter();
const BASE = '/app/blog/categorieen-en-tags';

const terms = ref<PostTermSummary[]>([]);
const loading = ref(true);
const loadError = ref<unknown>(null);
const search = ref('');
const kind = ref<PostTermKind>('categorie');

const columns: DataColumn<PostTermSummary>[] = [
  { key: 'name', label: 'Naam' },
  { key: 'path', label: 'Adres' },
  { key: 'sort_order', label: 'Volgorde', align: 'end', priority: 'low', value: (row) => row.sort_order },
];

const selectedId = computed(() => (typeof route.params.id === 'string' ? route.params.id : null));
const panelOpen = computed(() => selectedId.value !== null);

const chips = computed<FilterChip[]>(() => [
  { value: 'categorie', label: 'Categorieën', count: terms.value.filter((term) => term.kind === 'categorie').length },
  { value: 'tag', label: 'Tags', count: terms.value.filter((term) => term.kind === 'tag').length },
]);

const rows = computed(() => {
  const text = search.value.trim().toLowerCase();
  return terms.value.filter(
    (term) => term.kind === kind.value && (text === '' || `${term.name} ${term.slug}`.toLowerCase().includes(text)),
  );
});

async function load(): Promise<void> {
  loading.value = true;
  loadError.value = null;
  try {
    terms.value = await listPostTerms();
  } catch (error) {
    loadError.value = error;
  } finally {
    loading.value = false;
  }
}

onMounted(load);

const open = (id: string) => router.push(`${BASE}/${id}`);
const close = () => router.push(BASE);

async function saved(id: string): Promise<void> {
  await load();
  const term = terms.value.find((candidate) => candidate.id === id);
  if (term) kind.value = term.kind;
  if (id !== selectedId.value) await open(id);
}

async function removed(): Promise<void> {
  await close();
  await load();
}
</script>

<template>
  <SplitView :panel-open="panelOpen">
    <PageHeader
      title="Blogcategorieën en tags"
      :subtitle="`${String(rows.length)} ${kind === 'tag' ? 'tags' : 'categorieën'}`"
    >
      <template #actions>
        <AppButton icon="plus" @click="open('nieuw')">Nieuwe {{ POST_TERM_LABELS[kind].toLowerCase() }}</AppButton>
      </template>
    </PageHeader>
    <div class="post-terms-filters">
      <FilterChips v-model="kind" :chips="chips" label="Soort" />
      <FilterBar v-model:search="search" search-label="Zoek op naam of slug" :collapsed="panelOpen" />
    </div>
    <DataList
      :columns="columns"
      :rows="rows"
      :row-key="(row) => row.id"
      caption="Blogcategorieën en tags"
      :selected-key="selectedId"
      :loading="loading"
      :error="loadError"
      :compact="panelOpen"
      empty-text="Geen categorieën of tags gevonden"
      @select="open($event.id)"
      @retry="load"
    >
      <template #cell-name="{ row }">
        <strong class="post-term-name">{{ row.name }}</strong>
      </template>
      <template #cell-path="{ row }">
        <span class="post-term-sub">{{ row.path }}</span>
      </template>
      <template #card="{ row }">
        <span class="post-term-card">
          <strong class="post-term-name">{{ row.name }}</strong>
          <span class="post-term-sub">{{ row.path }}</span>
        </span>
      </template>
    </DataList>
    <template #panel>
      <PostTermPanel
        v-if="panelOpen && selectedId"
        :id="selectedId === 'nieuw' ? null : selectedId"
        :key="selectedId"
        :default-kind="kind"
        @saved="saved"
        @removed="removed"
        @close="close"
      />
    </template>
  </SplitView>
</template>

<style scoped>
.post-terms-filters {
  display: grid;
  gap: 0.75rem;
}
.post-term-name {
  display: block;
  color: var(--av-ink);
  font-weight: 600;
}
.post-term-sub {
  display: block;
  font-size: 13px;
  color: var(--av-muted);
  overflow-wrap: anywhere;
}
.post-term-card {
  display: grid;
  gap: 0.15rem;
}
</style>
