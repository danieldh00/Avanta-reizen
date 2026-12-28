<script setup lang="ts">
import { computed, watch } from 'vue';
import { TRIP_GALLERY_MAX, setTripGallery, setTripPhoto, type TripDetail, type TripPhotoKind } from '@/api/trips';
import { PhotoField, PhotoListField } from '@/components';
import { loadLibraryTiles, photoTile } from '@/composables/photoLibrary';
import { useSubmit } from '@/composables/useSubmit';

// The photos of a trip: header photo, card photo and the gallery, all from the library. Each change is saved at once.
const { trip, locked } = defineProps<{ trip: TripDetail; locked?: boolean }>();
// Every save names the version it starts from, so the panel must not save while a photo is being saved (and `locked`
// the other way around).
const saving = defineModel<boolean>('saving', { default: false });
const emit = defineEmits<{ changed: [trip: TripDetail] }>();

const hero = computed(() => (trip.hero ? photoTile(trip.hero) : null));
const card = computed(() => (trip.card ? photoTile(trip.card) : null));
const gallery = computed(() => trip.gallery.map(photoTile));

let photoKind: TripPhotoKind = 'kop';
let photoId: string | null = null;
let galleryIds: string[] = [];

const savePhoto = useSubmit(async () => {
  emit('changed', await setTripPhoto(trip.id, photoKind, photoId, trip.updated_at));
});
const saveGallery = useSubmit(async () => {
  emit('changed', await setTripGallery(trip.id, galleryIds, trip.updated_at));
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

async function changePhoto(kind: TripPhotoKind, id: string | null): Promise<void> {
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
const photoError = (kind: TripPhotoKind): string | undefined =>
  savePhoto.error.value && photoKind === kind ? (savePhoto.fieldError('media_id') ?? savePhoto.error.value) : undefined;
const galleryError = computed(() =>
  saveGallery.error.value ? (saveGallery.fieldError('media_ids') ?? saveGallery.error.value) : undefined,
);
</script>

<template>
  <div class="trip-photos">
    <PhotoField
      label="Kopfoto"
      :photo="hero"
      :load="loadLibraryTiles"
      :busy="busy"
      :error="photoError('kop')"
      @change="changePhoto('kop', $event)"
    />
    <PhotoField
      label="Foto in overzichten"
      :photo="card"
      :load="loadLibraryTiles"
      :busy="busy"
      :error="photoError('kaart')"
      @change="changePhoto('kaart', $event)"
    />
    <PhotoListField
      label="Galerij"
      :photos="gallery"
      :max="TRIP_GALLERY_MAX"
      :load="loadLibraryTiles"
      :busy="busy"
      :error="galleryError"
      @change="changeGallery"
    />
  </div>
</template>

<style scoped>
.trip-photos {
  display: grid;
  gap: 1.25rem;
  padding-top: 1rem;
  border-top: 1px solid var(--av-line);
}
</style>
