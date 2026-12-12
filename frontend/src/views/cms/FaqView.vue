<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { getFaqOverview, type FaqCategory, type FaqSummary } from '@/api/cms';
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
import FaqPanel from './FaqPanel.vue';

// Veelgestelde vragen (right `content`): all questions with a quick filter per category and a search on the
// question. The panel follows the URL: /app/faq/<id> or /app/faq/nieuw. Categories have their own screen.
const route = useRoute();
const router = useRouter();
const BASE = '/app/faq';

const categories = ref<FaqCategory[]>([]);
const questions = ref<FaqSummary[]>([]);
const loading = ref(true);
const loadError = ref<unknown>(null);
const search = ref('');
const category = ref('alle');

const categoryName = (id: string) => categories.value.find((item) => item.id === id)?.name ?? '';
const columns: DataColumn<FaqSummary>[] = [
  { key: 'question', label: 'Vraag' },
  { key: 'category_id', label: 'Categorie', value: (row) => categoryName(row.category_id) },
  { key: 'sort_order', label: 'Volgorde', align: 'end', priority: 'low', value: (row) => row.sort_order },
];

const selectedId = computed(() => (typeof route.params.id === 'string' ? route.params.id : null));
const panelOpen = computed(() => selectedId.value !== null);

const chips = computed<FilterChip[]>(() => [
  { value: 'alle', label: 'Alle', count: questions.value.length },
  ...categories.value.map((item) => ({ value: item.id, label: item.name, count: item.question_count })),
]);

const rows = computed(() => {
  const term = search.value.trim().toLowerCase();
  return questions.value.filter(
    (row) =>
      (category.value === 'alle' || row.category_id === category.value) &&
      (term === '' || row.question.toLowerCase().includes(term)),
  );
});

async function load(): Promise<void> {
  loading.value = true;
  loadError.value = null;
  try {
    const overview = await getFaqOverview();
    categories.value = overview.categories;
    questions.value = overview.questions;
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
  if (id !== selectedId.value) await open(id);
}

async function removed(): Promise<void> {
  await close();
  await load();
}
</script>

<template>
  <SplitView :panel-open="panelOpen">
    <PageHeader title="Veelgestelde vragen" :subtitle="`${String(rows.length)} van ${String(questions.length)}`">
      <template #actions>
        <AppButton variant="outline" icon="list" @click="router.push('/app/faq/categorieen')">Categorieën</AppButton>
        <AppButton icon="plus" @click="open('nieuw')">Nieuwe vraag</AppButton>
      </template>
    </PageHeader>
    <div class="faq-filters">
      <FilterChips v-model="category" :chips="chips" label="Categorie" />
      <FilterBar v-model:search="search" search-label="Zoek op vraag" :collapsed="panelOpen" />
    </div>
    <DataList
      :columns="columns"
      :rows="rows"
      :row-key="(row) => row.id"
      caption="Veelgestelde vragen"
      :selected-key="selectedId"
      :loading="loading"
      :error="loadError"
      :compact="panelOpen"
      empty-text="Geen vragen gevonden"
      @select="open($event.id)"
      @retry="load"
    >
      <template #cell-question="{ row }">
        <strong class="faq-question">{{ row.question }}</strong>
      </template>
      <template #card="{ row }">
        <span class="faq-card">
          <strong class="faq-question">{{ row.question }}</strong>
          <span class="faq-sub">{{ categoryName(row.category_id) }}</span>
        </span>
      </template>
    </DataList>
    <template #panel>
      <FaqPanel
        v-if="panelOpen && selectedId"
        :id="selectedId === 'nieuw' ? null : selectedId"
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
.faq-filters,
.faq-card {
  display: grid;
  gap: 0.75rem;
}
.faq-card {
  gap: 0.15rem;
}
.faq-question {
  display: block;
  color: var(--av-ink);
  font-weight: 600;
}
.faq-sub {
  font-size: 13px;
  color: var(--av-muted);
}
</style>
