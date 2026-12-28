<script setup lang="ts">
import { computed, ref } from 'vue';
import type { BlockCatalogResponse } from '@/api/blocks';
import type { PageDetail, PageState } from '@/api/pages';
import { BlockEditor, PhotoField, TextArea, TextInput, type PhotoLoader, type PhotoTile } from '@/components';
import { loadLibraryTiles, photoTile } from '@/composables/photoLibrary';
import { richTextPhotos } from '@/composables/richTextPhotos';

// The content of a page in the form: the head of the page (pretitle, title, introduction and photo) and the blocks.
// Changes stay in the form until the panel saves them as the concept.
const form = defineModel<PageState>({ required: true });
const { page, catalog, fieldError } = defineProps<{
  page: PageDetail;
  catalog: BlockCatalogResponse;
  fieldError: (key: string) => string | undefined;
}>();

const picked = ref<Record<string, PhotoTile>>({});
const tiles = computed(() =>
  Object.fromEntries(Object.entries(page.photos).map(([id, photo]) => [id, photoTile(photo)])),
);
const headPhoto = computed(() => {
  const id = form.value.image_media_id;
  return id === null
    ? null
    : (picked.value[id] ??
        tiles.value[id] ?? { id, title: 'Deze foto bestaat niet meer', alt: '', thumbnailUrl: null });
});

const loadHeadPhotos: PhotoLoader = async (search, page) => {
  const found = await loadLibraryTiles(search, page);
  picked.value = { ...picked.value, ...Object.fromEntries(found.tiles.map((tile) => [tile.id, tile])) };
  return found;
};
</script>

<template>
  <div class="page-content">
    <TextInput v-model="form.title" label="Titel" required :maxlength="200" :error="fieldError('title')" />
    <TextInput
      v-model="form.pretitle"
      label="Bovenkop"
      help="Korte regel boven de titel."
      :maxlength="200"
      :error="fieldError('pretitle')"
    />
    <TextArea v-model="form.intro" label="Inleiding" :maxlength="2000" :error="fieldError('intro')" />
    <PhotoField
      label="Kopfoto"
      :photo="headPhoto"
      :load="loadHeadPhotos"
      :error="fieldError('image_media_id')"
      @change="form.image_media_id = $event"
    />
    <BlockEditor
      v-model="form.blocks"
      :catalog="catalog"
      :homepage="page.homepage"
      :photos="tiles"
      :load="loadLibraryTiles"
      :text-photos="richTextPhotos"
      :field-error="fieldError"
    />
  </div>
</template>

<style scoped>
.page-content {
  display: grid;
  gap: 1rem;
}
</style>
