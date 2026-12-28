<script setup lang="ts">
import { computed, onUnmounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import {
  listMessages,
  MESSAGES_PAGE_SIZE,
  messageStatuses,
  type MessagePage,
  type MessageStatus,
  type MessageSummary,
} from '@/api/messages';
import {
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
import MessagePanel from './MessagePanel.vue';

// Berichten (right `berichten`): the messages from the contact form, new ones first in the filter, search on sender,
// subject and text, the selected message in the side panel.
const route = useRoute();
const router = useRouter();
const BASE = '/app/berichten';

const result = ref<MessagePage | null>(null);
const loading = ref(true);
const loadError = ref<unknown>(null);
const search = ref('');
const status = ref('nieuw');
const page = ref(1);
let searchTimer: ReturnType<typeof setTimeout> | undefined;
let ticket = 0;

const columns: DataColumn<MessageSummary>[] = [
  { key: 'sender', label: 'Afzender' },
  { key: 'subject', label: 'Onderwerp' },
  { key: 'status', label: 'Status' },
  { key: 'created_at', label: 'Ontvangen', priority: 'low', value: (row) => formatDate(row.created_at) },
];

const openId = computed(() => (typeof route.params.id === 'string' ? route.params.id : null));
const chips = computed(() => [
  ...(result.value?.counts ?? []).map((count) => ({ value: count.value, label: count.label, count: count.total })),
  { value: 'alle', label: 'Alle' },
]);
const subtitle = computed(() => (result.value ? `${String(result.value.total)} berichten` : undefined));

function chosenStatus(): MessageStatus | '' {
  return (messageStatuses as readonly string[]).includes(status.value) ? (status.value as MessageStatus) : '';
}

async function load(): Promise<void> {
  const current = ++ticket;
  loading.value = true;
  loadError.value = null;
  try {
    const loaded = await listMessages({ status: chosenStatus(), search: search.value, page: page.value });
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

function deleted(): void {
  void load();
  void close();
}
</script>

<template>
  <SplitView :panel-open="openId !== null">
    <PageHeader title="Berichten" :subtitle="subtitle" />
    <FilterBar v-model:search="search" search-label="Zoek op naam, e-mail of tekst" :collapsed="openId !== null" />
    <FilterChips v-model="status" :chips="chips" label="Status" />
    <DataList
      :columns="columns"
      :rows="result?.items ?? []"
      :row-key="(message) => message.id"
      caption="Berichten"
      :selected-key="openId"
      :loading="loading && !result"
      :error="loadError"
      :compact="openId !== null"
      empty-text="Geen berichten gevonden"
      @select="open($event.id)"
      @retry="load"
    >
      <template #cell-sender="{ row }">
        <strong class="messages-name">{{ row.name }}</strong>
        <span class="messages-sub">{{ row.email }}</span>
      </template>
      <template #cell-subject="{ row }">
        <span class="messages-subject">{{ row.subject || '(geen onderwerp)' }}</span>
        <span v-if="row.trip" class="messages-sub">{{ row.trip.title }}</span>
      </template>
      <template #cell-status="{ row }">
        <StatusBadge :tone="row.status === 'nieuw' ? 'info' : 'success'">{{ row.status_label }}</StatusBadge>
      </template>
      <template #card="{ row }">
        <span class="messages-card">
          <strong class="messages-name">{{ row.name }}</strong>
          <StatusBadge :tone="row.status === 'nieuw' ? 'info' : 'success'">{{ row.status_label }}</StatusBadge>
          <span class="messages-sub">{{ row.subject || '(geen onderwerp)' }} · {{ formatDate(row.created_at) }}</span>
        </span>
      </template>
      <template #footer>
        <ListPagination v-if="result" v-model:page="page" :total="result.total" :page-size="MESSAGES_PAGE_SIZE" />
      </template>
    </DataList>
    <template #panel>
      <MessagePanel v-if="openId" :id="openId" :key="openId" @close="close" @changed="load" @deleted="deleted" />
    </template>
  </SplitView>
</template>

<style scoped>
.messages-name {
  display: block;
  color: var(--av-ink);
  font-weight: 600;
}
.messages-subject {
  display: block;
  overflow-wrap: anywhere;
}
.messages-sub {
  display: block;
  font-size: 13px;
  color: var(--av-muted);
  overflow-wrap: anywhere;
}
.messages-card {
  display: grid;
  grid-template-columns: 1fr auto;
  align-items: start;
  gap: 0.15rem 0.75rem;
}
.messages-card .messages-sub {
  grid-column: 1 / -1;
}
</style>
