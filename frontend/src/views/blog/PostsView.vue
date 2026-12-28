<script setup lang="ts">
import { computed, onUnmounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { listPosts, POSTS_PAGE_SIZE, type PostList, type PostStatus, type PostSummary } from '@/api/posts';
import {
  AppButton,
  DataList,
  FilterBar,
  FilterChips,
  formatDate,
  ListPagination,
  PageHeader,
  SplitView,
  StatusBadge,
  type DataColumn,
} from '@/components';
import { existingPage } from '@/composables/existingPage';
import PostPanel from './PostPanel.vue';

// Blog (right `content`): the posts newest first, with a search on title and address and quick filters on status.
// The panel follows the URL: /app/blog/<id> or /app/blog/nieuw.
const route = useRoute();
const router = useRouter();
const BASE = '/app/blog';

const result = ref<PostList | null>(null);
const loading = ref(true);
const loadError = ref<unknown>(null);
const search = ref('');
const status = ref<PostStatus>('alle');
const page = ref(1);
let searchTimer: ReturnType<typeof setTimeout> | undefined;
let ticket = 0;

const chips = [
  { value: 'alle', label: 'Alle' },
  { value: 'online', label: 'Online' },
  { value: 'ingepland', label: 'Ingepland' },
  { value: 'offline', label: 'Offline' },
  { value: 'concept', label: 'Met concept' },
];
const columns: DataColumn<PostSummary>[] = [
  { key: 'title', label: 'Bericht' },
  {
    key: 'post_date',
    label: 'Datum',
    priority: 'low',
    value: (post) => (post.post_date ? formatDate(post.post_date) : ''),
  },
  { key: 'published', label: 'Status' },
];

const selectedId = computed(() => (typeof route.params.id === 'string' ? route.params.id : null));
const isNew = computed(() => selectedId.value === 'nieuw');
const panelOpen = computed(() => selectedId.value !== null);
const subtitle = computed(() => (result.value ? `${String(result.value.total)} berichten` : undefined));
const statusText = (post: PostSummary) => (post.scheduled ? 'Ingepland' : post.published ? 'Online' : 'Offline');
const statusTone = (post: PostSummary) => (post.scheduled ? 'info' : post.published ? 'success' : 'neutral');

async function load(): Promise<void> {
  const current = ++ticket;
  loading.value = true;
  loadError.value = null;
  try {
    const loaded = await listPosts({ search: search.value.trim(), status: status.value, page: page.value });
    if (current !== ticket) return;
    result.value = loaded;
    page.value = existingPage(page.value, loaded);
  } catch (caught) {
    if (current === ticket) loadError.value = caught;
  } finally {
    if (current === ticket) loading.value = false;
  }
}

function firstPage(): void {
  if (page.value === 1) void load();
  else page.value = 1;
}

watch(page, load, { immediate: true });
watch(status, firstPage);
watch(search, () => {
  clearTimeout(searchTimer);
  searchTimer = setTimeout(firstPage, 300);
});
onUnmounted(() => {
  clearTimeout(searchTimer);
});

const open = (id: string) => router.push(`${BASE}/${id}`);
const close = () => router.push(BASE);

/** After a change: reload the list (title, date and status may change) and show the post. */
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
    <PageHeader title="Blog" :subtitle="subtitle">
      <template #actions>
        <AppButton icon="plus" @click="open('nieuw')">Nieuw bericht</AppButton>
      </template>
    </PageHeader>
    <FilterBar v-model:search="search" search-label="Zoek op titel of adres" :collapsed="panelOpen" />
    <FilterChips v-model="status" :chips="chips" label="Toon" />
    <DataList
      :columns="columns"
      :rows="result?.items ?? []"
      :row-key="(post) => post.id"
      caption="Blogberichten"
      :selected-key="selectedId"
      :loading="loading && !result"
      :error="loadError"
      :compact="panelOpen"
      empty-text="Geen berichten gevonden"
      @select="open($event.id)"
      @retry="load"
    >
      <template #cell-title="{ row }">
        <strong class="posts-title">{{ row.title }}</strong>
        <span class="posts-sub">/{{ row.slug }}/</span>
      </template>
      <template #cell-published="{ row }">
        <span class="posts-badges">
          <StatusBadge :tone="statusTone(row)">{{ statusText(row) }}</StatusBadge>
          <StatusBadge v-if="row.featured" tone="info">Uitgelicht</StatusBadge>
          <StatusBadge v-if="row.has_draft" tone="warning">Concept</StatusBadge>
        </span>
      </template>
      <template #card="{ row }">
        <strong class="posts-title">{{ row.title }}</strong>
        <span class="posts-sub">
          {{ statusText(row) }}{{ row.has_draft ? ' · concept' : ''
          }}{{ row.post_date ? ` · ${formatDate(row.post_date)}` : '' }}
        </span>
      </template>
      <template #footer>
        <ListPagination v-if="result" v-model:page="page" :total="result.total" :page-size="POSTS_PAGE_SIZE" />
      </template>
    </DataList>
    <template #panel>
      <PostPanel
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
.posts-title {
  display: block;
  color: var(--av-ink);
  font-weight: 600;
}
.posts-sub {
  display: block;
  font-size: 13px;
  color: var(--av-muted);
  overflow-wrap: anywhere;
}
.posts-badges {
  display: inline-flex;
  flex-wrap: wrap;
  gap: 0.3rem;
}
</style>
