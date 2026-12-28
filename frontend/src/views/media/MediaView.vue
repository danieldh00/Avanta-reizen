<script setup lang="ts">
import { computed, onUnmounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { ApiError, ApiValidationError } from '@/api/errors';
import { listMedia, listMediaCountries, MEDIA_PAGE_SIZE, uploadMedia, type MediaPage } from '@/api/media';
import {
  EmptyState,
  ErrorState,
  FileInput,
  FilterBar,
  ListPagination,
  LoadingState,
  PageHeader,
  PhotoGrid,
  SelectInput,
  SplitView,
  showToast,
  type PhotoTile,
  type SelectOption,
} from '@/components';
import { existingPage } from '@/composables/existingPage';
import MediaPanel from './MediaPanel.vue';

// Fotobibliotheek: upload, search and browse the photos; an open photo shows its texts in the side panel. A new
// upload is "processing" until the queue has made the variants, so the list checks again while any photo is busy.
const route = useRoute();
const router = useRouter();

const BASE = '/app/fotobibliotheek';
const POLL_MS = 3000;
const MAX_POLLS = 40;

const result = ref<MediaPage | null>(null);
const loadError = ref<unknown>(null);
const search = ref('');
const page = ref(1);
const country = ref('');
const countries = ref<SelectOption[]>([]);
const uploading = ref(false);
const uploadError = ref<string | undefined>(undefined);
let pollTimer: ReturnType<typeof setTimeout> | undefined;
let searchTimer: ReturnType<typeof setTimeout> | undefined;
let polls = 0;
let listTicket = 0;

const openId = computed(() => (typeof route.params.id === 'string' ? route.params.id : null));
const tiles = computed<PhotoTile[]>(() =>
  (result.value?.items ?? []).map((item) => ({
    id: item.id,
    title: item.title === '' ? 'Zonder titel' : item.title,
    alt: item.alt_text,
    thumbnailUrl: item.thumbnail_url,
    ...(item.status === 'ready' ? {} : { status: item.status === 'failed' ? 'Mislukt' : 'Wordt verwerkt' }),
  })),
);
const subtitle = computed(() => (result.value ? `${String(result.value.total)} foto's` : undefined));

async function load(): Promise<void> {
  clearTimeout(pollTimer);
  const ticket = ++listTicket;
  loadError.value = null;
  try {
    const loaded = await listMedia({ search: search.value.trim(), page: page.value, country: country.value });
    if (ticket !== listTicket) return;
    result.value = loaded;
    page.value = existingPage(page.value, loaded);
    if (loaded.items.some((item) => item.status === 'processing') && polls < MAX_POLLS) {
      polls += 1;
      pollTimer = setTimeout(() => void load(), POLL_MS);
    }
  } catch (caught) {
    if (ticket === listTicket) loadError.value = caught;
  }
}

function reload(): void {
  polls = 0;
  void load();
}

function firstPage(): void {
  if (page.value === 1) reload();
  else page.value = 1;
}

watch(page, reload, { immediate: true });
watch(country, firstPage);
watch(search, () => {
  clearTimeout(searchTimer);
  searchTimer = setTimeout(firstPage, 300);
});
// The filter is only a help for finding: without the list of countries the library still works.
listMediaCountries()
  .then((found) => {
    countries.value = found.map((item) => ({ value: item.id, label: item.name }));
  })
  .catch(() => undefined);
onUnmounted(() => {
  // A list request that is still under way must not start a new round after leaving.
  listTicket += 1;
  clearTimeout(pollTimer);
  clearTimeout(searchTimer);
});

const open = (id: string) => router.push(`${BASE}/${id}`);
const close = () => router.push(BASE);

/**
 * Uploads the chosen photos one by one; stops at the first refusal and shows its reason at the field. A single new
 * photo opens in the panel, so the office can give it a title and description right away.
 */
async function upload(files: File[]): Promise<void> {
  if (uploading.value) return;
  uploading.value = true;
  uploadError.value = undefined;
  let added = 0;
  let lastId: string | null = null;
  try {
    for (const file of files) {
      lastId = (await uploadMedia(file)).id;
      added += 1;
    }
  } catch (caught) {
    const fieldMessage = caught instanceof ApiValidationError ? caught.fieldErrors.file?.[0] : undefined;
    const message = fieldMessage ?? (caught instanceof ApiError ? caught.message : 'Uploaden is niet gelukt.');
    uploadError.value = files.length > 1 ? `${files[added]?.name ?? ''}: ${message}` : message;
  } finally {
    uploading.value = false;
  }
  if (added > 0) {
    showToast(
      added === 1 ? 'Foto toegevoegd; hij wordt verwerkt.' : `${String(added)} foto's toegevoegd; ze worden verwerkt.`,
    );
    firstPage();
    if (files.length === 1 && lastId !== null) await open(lastId);
  }
}

function removed(): void {
  void close();
  reload();
}
</script>

<template>
  <SplitView :panel-open="openId !== null">
    <PageHeader title="Fotobibliotheek" :subtitle="subtitle" />
    <div class="media">
      <FileInput
        label="Foto's toevoegen"
        accept="image/jpeg,image/png,image/webp"
        multiple
        help="JPEG, PNG of WebP, tot 15 MB per foto."
        :error="uploadError"
        :disabled="uploading"
        @select="upload"
      />
      <FilterBar
        v-model:search="search"
        search-label="Zoek op titel, beschrijving of land"
        :collapsed="openId !== null"
        :active-count="country === '' ? 0 : 1"
      >
        <template #more>
          <SelectInput v-model="country" label="Land" hide-label placeholder="Alle landen" :options="countries" />
        </template>
      </FilterBar>
      <ErrorState v-if="loadError" :error="loadError" @retry="reload" />
      <LoadingState v-else-if="!result" />
      <EmptyState v-else-if="result.items.length === 0" title="Geen foto's gevonden" />
      <template v-else>
        <PhotoGrid label="Foto's" :items="tiles" :selected-id="openId" @select="open" />
        <ListPagination v-model:page="page" :total="result.total" :page-size="MEDIA_PAGE_SIZE" />
      </template>
    </div>
    <template #panel>
      <MediaPanel v-if="openId" :id="openId" :key="openId" @close="close" @changed="reload" @removed="removed" />
    </template>
  </SplitView>
</template>

<style scoped>
.media {
  display: grid;
  gap: 1rem;
}
</style>
