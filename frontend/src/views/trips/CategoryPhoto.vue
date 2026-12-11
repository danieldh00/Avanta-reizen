<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { setCategoryImage, type CategoryDetail } from '@/api/categories';
import { listMedia, type MediaSummary } from '@/api/media';
import { AppButton, ConfirmDialog, EmptyState, ErrorState, FilterBar, LoadingState, PhotoGrid } from '@/components';
import { useSubmit } from '@/composables/useSubmit';

// The photo of a category: shows the current one, and picks another from the library (ready photos only, first
// page of a search) or removes it. The choice is saved at once.
const { category } = defineProps<{ category: CategoryDetail }>();
const emit = defineEmits<{ changed: [category: CategoryDetail] }>();

const picking = ref(false);
const search = ref('');
const photos = ref<MediaSummary[] | null>(null);
const pickError = ref<unknown>(null);
const chosen = ref<string | null>(null);
let searchTimer: ReturnType<typeof setTimeout> | undefined;
let ticket = 0;

const tiles = computed(() =>
  (photos.value ?? [])
    .filter((photo) => photo.status === 'ready')
    .map((photo) => ({
      id: photo.id,
      title: photo.title === '' ? 'Zonder titel' : photo.title,
      alt: photo.alt_text,
      thumbnailUrl: photo.thumbnail_url,
    })),
);

async function loadPhotos(): Promise<void> {
  const current = ++ticket;
  pickError.value = null;
  try {
    const page = await listMedia(search.value.trim(), 1);
    if (current === ticket) photos.value = page.items;
  } catch (caught) {
    if (current === ticket) pickError.value = caught;
  }
}

function startPicking(): void {
  chosen.value = category.image?.id ?? null;
  picking.value = true;
  void loadPhotos();
}

watch(search, () => {
  clearTimeout(searchTimer);
  searchTimer = setTimeout(() => void loadPhotos(), 300);
});
// The panel is keyed on the category: a pending search or answer must not run on a component that is gone.
onBeforeUnmount(() => {
  clearTimeout(searchTimer);
  ticket += 1;
});

const save = useSubmit(async () => {
  emit('changed', await setCategoryImage(category.id, chosen.value));
});

/** Saves the photo chosen in the dialog; nothing chosen or the same photo sends nothing (removing is "Geen foto"). */
async function choose(): Promise<void> {
  picking.value = false;
  if (chosen.value === null || chosen.value === category.image?.id) return;
  await save.submit();
}

async function clear(): Promise<void> {
  chosen.value = null;
  await save.submit();
}
</script>

<template>
  <section class="category-photo" aria-labelledby="category-photo-title">
    <h3 id="category-photo-title" class="category-photo__title">Foto</h3>
    <img
      v-if="category.image?.thumbnail_url"
      class="category-photo__image"
      :src="category.image.thumbnail_url"
      :alt="category.image.title"
    />
    <p v-else class="category-photo__none">Nog geen foto.</p>
    <p v-if="save.error.value" class="category-photo__error" role="alert">
      {{ save.fieldError('media_id') ?? save.error.value }}
    </p>
    <div class="category-photo__buttons">
      <AppButton variant="secondary" icon="image" :busy="save.busy.value" @click="startPicking">Foto kiezen</AppButton>
      <AppButton v-if="category.image" variant="secondary" :busy="save.busy.value" @click="clear">Geen foto</AppButton>
    </div>
    <ConfirmDialog
      :open="picking"
      title="Foto kiezen"
      confirm-label="Kiezen"
      @confirm="choose"
      @cancel="picking = false"
    >
      <FilterBar v-model:search="search" search-label="Zoek in de fotobibliotheek" />
      <ErrorState v-if="pickError" :error="pickError" @retry="loadPhotos" />
      <LoadingState v-else-if="!photos" />
      <EmptyState v-else-if="tiles.length === 0" title="Geen foto's gevonden" />
      <div v-else class="category-photo__grid">
        <PhotoGrid label="Foto's" :items="tiles" :selected-id="chosen" @select="chosen = $event" />
      </div>
    </ConfirmDialog>
  </section>
</template>

<style scoped>
.category-photo {
  display: grid;
  gap: 0.6rem;
  padding-top: 1rem;
  border-top: 1px solid var(--av-line);
}
.category-photo__title {
  font-size: 1rem;
}
.category-photo__image {
  width: 100%;
  max-height: 220px;
  object-fit: cover;
  border-radius: var(--av-radius);
}
.category-photo__none {
  color: var(--av-muted);
}
.category-photo__error {
  color: var(--av-danger);
}
.category-photo__buttons {
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem;
}
.category-photo__grid {
  max-height: 50vh;
  overflow-y: auto;
  margin-top: 0.75rem;
}
</style>
