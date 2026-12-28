<script setup lang="ts">
import { computed, ref } from 'vue';
import type { BlockCatalogResponse } from '@/api/blocks';
import type { PostDetail } from '@/api/posts';
import {
  BlockEditor,
  DateInput,
  PhotoField,
  TextArea,
  TextInput,
  type PhotoLoader,
  type PhotoTile,
} from '@/components';
import { loadLibraryTiles, photoTile } from '@/composables/photoLibrary';
import { richTextPhotos } from '@/composables/richTextPhotos';
import type { PostForm } from './postForm';

// The content of a blog post in the form: title, date, introduction, summary for the overview, featured photo and the
// blocks. Changes stay in the form until the panel saves them as the concept.
const form = defineModel<PostForm>({ required: true });
const { post, catalog, fieldError } = defineProps<{
  post: PostDetail;
  catalog: BlockCatalogResponse;
  fieldError: (key: string) => string | undefined;
}>();

const picked = ref<Record<string, PhotoTile>>({});
const tiles = computed(() =>
  Object.fromEntries(Object.entries(post.photos).map(([id, photo]) => [id, photoTile(photo)])),
);
const photo = computed(() => {
  const id = form.value.image_media_id;
  return id === null
    ? null
    : (picked.value[id] ??
        tiles.value[id] ?? { id, title: 'Deze foto bestaat niet meer', alt: '', thumbnailUrl: null });
});

const loadPhotos: PhotoLoader = async (search, page) => {
  const found = await loadLibraryTiles(search, page);
  picked.value = { ...picked.value, ...Object.fromEntries(found.tiles.map((tile) => [tile.id, tile])) };
  return found;
};
</script>

<template>
  <div class="post-content">
    <TextInput v-model="form.title" label="Titel" required :maxlength="200" :error="fieldError('title')" />
    <div class="post-content__date">
      <DateInput
        v-model="form.day"
        label="Publicatiedatum"
        help="Leeg: het moment van publiceren. In de toekomst: het bericht verschijnt dan pas."
        :error="fieldError('post_date')"
      />
      <TextInput v-model="form.time" label="Tijd" help="Bijvoorbeeld 09:30." :maxlength="5" />
    </div>
    <TextArea v-model="form.intro" label="Inleiding" :maxlength="2000" :error="fieldError('intro')" />
    <TextArea
      v-model="form.excerpt"
      label="Samenvatting"
      help="Korte tekst in het overzicht van de blog."
      :rows="3"
      :maxlength="400"
      :error="fieldError('excerpt')"
    />
    <PhotoField
      label="Uitgelichte afbeelding"
      :photo="photo"
      :load="loadPhotos"
      :error="fieldError('image_media_id')"
      @change="form.image_media_id = $event"
    />
    <BlockEditor
      v-model="form.blocks"
      :catalog="catalog"
      :photos="tiles"
      :load="loadLibraryTiles"
      :text-photos="richTextPhotos"
      :field-error="fieldError"
    />
  </div>
</template>

<style scoped>
.post-content {
  display: grid;
  gap: 1rem;
}
.post-content__date {
  display: grid;
  grid-template-columns: minmax(0, 2fr) minmax(0, 1fr);
  gap: 0.75rem;
  align-items: start;
}
</style>
