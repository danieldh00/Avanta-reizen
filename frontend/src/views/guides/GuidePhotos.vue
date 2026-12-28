<script setup lang="ts">
import { computed, watch } from 'vue';
import { GALLERY_MAX, setGuideGallery, setGuidePhoto, type GuideDetail, type GuidePhotoKind } from '@/api/guides';
import { PhotoField, PhotoListField } from '@/components';
import { loadLibraryTiles, photoTile } from '@/composables/photoLibrary';
import { useSubmit } from '@/composables/useSubmit';

// The photos of a guide: portrait, second photo and the gallery, all from the library. Each change is saved at once.
const { guide, locked } = defineProps<{ guide: GuideDetail; locked?: boolean }>();
// Every save names the version it starts from, so the panel must not save while a photo is being saved (and `locked`
// the other way around).
const saving = defineModel<boolean>('saving', { default: false });
const emit = defineEmits<{ changed: [guide: GuideDetail] }>();

const portrait = computed(() => (guide.portrait ? photoTile(guide.portrait) : null));
const header = computed(() => (guide.header ? photoTile(guide.header) : null));
const gallery = computed(() => guide.gallery.map(photoTile));

let photoKind: GuidePhotoKind = 'portret';
let photoId: string | null = null;
let galleryIds: string[] = [];

const savePhoto = useSubmit(async () => {
  emit('changed', await setGuidePhoto(guide.id, photoKind, photoId, guide.updated_at));
});
const saveGallery = useSubmit(async () => {
  emit('changed', await setGuideGallery(guide.id, galleryIds, guide.updated_at));
});

// One request at a time for all photo fields: every answer is the whole record, so a slower older answer must not
// replace a newer one (for example the old gallery after a quick photo change).
const busy = computed(() => locked || savePhoto.busy.value || saveGallery.busy.value);
watch(
  [savePhoto.busy, saveGallery.busy],
  ([photo, list]) => {
    saving.value = photo || list;
  },
  { flush: 'sync' },
);

async function changePhoto(kind: GuidePhotoKind, id: string | null): Promise<void> {
  if (busy.value) return;
  photoKind = kind;
  photoId = id;
  await savePhoto.submit();
}

async function changeGallery(ids: string[]): Promise<void> {
  if (busy.value) return;
  galleryIds = ids;
  await saveGallery.submit();
}

/** The error of the last photo change, shown at the field it belongs to. */
const photoError = (kind: GuidePhotoKind): string | undefined =>
  savePhoto.error.value && photoKind === kind ? (savePhoto.fieldError('media_id') ?? savePhoto.error.value) : undefined;
const galleryError = computed(() =>
  saveGallery.error.value ? (saveGallery.fieldError('media_ids') ?? saveGallery.error.value) : undefined,
);
</script>

<template>
  <div class="guide-photos">
    <PhotoField
      label="Portret"
      :photo="portrait"
      :load="loadLibraryTiles"
      :busy="busy"
      :error="photoError('portret')"
      @change="changePhoto('portret', $event)"
    />
    <PhotoField
      label="Tweede foto"
      :photo="header"
      :load="loadLibraryTiles"
      :busy="busy"
      :error="photoError('kopfoto')"
      @change="changePhoto('kopfoto', $event)"
    />
    <PhotoListField
      label="Galerij"
      :photos="gallery"
      :max="GALLERY_MAX"
      :load="loadLibraryTiles"
      :busy="busy"
      :error="galleryError"
      @change="changeGallery"
    />
  </div>
</template>

<style scoped>
.guide-photos {
  display: grid;
  gap: 1.25rem;
  padding-top: 1rem;
  border-top: 1px solid var(--av-line);
}
</style>
