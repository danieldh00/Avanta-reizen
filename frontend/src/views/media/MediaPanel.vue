<script setup lang="ts">
import { computed, onUnmounted, ref } from 'vue';
import { ApiError } from '@/api/errors';
import {
  deleteMedia,
  getMedia,
  listMediaCountries,
  updateMedia,
  type MediaChange,
  type MediaDetail,
} from '@/api/media';
import {
  ActionBar,
  AppButton,
  ConfirmDialog,
  ErrorState,
  LoadingState,
  MultiSelect,
  NoticeMessage,
  SidePanel,
  StatusBadge,
  TextInput,
  formatDateTime,
  showToast,
  type BadgeTone,
  type SelectOption,
} from '@/components';
import { useSubmit } from '@/composables/useSubmit';
import { useUnsavedChanges } from '@/composables/useUnsavedChanges';

// One photo in the side panel: a preview, the facts, the four texts and the countries on it. Saving sends only what
// changed; deleting asks first and removes the photo and its files for good.
const { id } = defineProps<{ id: string }>();
const emit = defineEmits<{ close: []; changed: []; removed: [] }>();

type TextKey = 'title' | 'alt_text' | 'caption' | 'photographer';
const TEXT_KEYS: TextKey[] = ['title', 'alt_text', 'caption', 'photographer'];
const POLL_MS = 3000;
const MAX_POLLS = 40;

const photo = ref<MediaDetail | null>(null);
const loadError = ref<unknown>(null);
const texts = ref<Record<TextKey, string>>({ title: '', alt_text: '', caption: '', photographer: '' });
const countryIds = ref<string[]>([]);
const allCountries = ref<SelectOption[]>([]);
const confirming = ref(false);
const deleting = ref(false);
// The refusal of the server names the places where the photo is still used.
const deleteError = ref<string | null>(null);
let pollTimer: ReturnType<typeof setTimeout> | undefined;
let polls = 0;
let closed = false;

const STATUS: Record<MediaDetail['status'], { label: string; tone: BadgeTone }> = {
  processing: { label: 'Wordt verwerkt', tone: 'info' },
  ready: { label: 'Klaar', tone: 'success' },
  failed: { label: 'Mislukt', tone: 'danger' },
};

const countryOptions = computed<SelectOption[]>(() => {
  const known = new Set(allCountries.value.map((option) => option.value));
  const saved = (photo.value?.countries ?? [])
    .filter((country) => !known.has(country.id))
    .map((country) => ({ value: country.id, label: country.name }));
  return [...allCountries.value, ...saved];
});
const preview = computed(() => {
  const variants = photo.value?.variants ?? [];
  return (variants.find((variant) => variant.width >= 800) ?? variants.at(-1))?.url ?? null;
});
const facts = computed(() => {
  const current = photo.value;
  if (!current) return '';
  const size = current.width && current.height ? `${String(current.width)} × ${String(current.height)} px` : null;
  const source = current.source === 'import' ? 'Uit de oude site' : 'Geüpload';
  return [size, source, `toegevoegd ${formatDateTime(current.created_at)}`].filter(Boolean).join(' · ');
});

function show(loaded: MediaDetail): void {
  photo.value = loaded;
  for (const key of TEXT_KEYS) texts.value[key] = loaded[key];
  countryIds.value = loaded.countries.map((country) => country.id);
}

/** True when the chosen countries differ from the saved ones (order does not matter). */
function countriesChanged(current: MediaDetail): boolean {
  const saved = new Set(current.countries.map((country) => country.id));
  return saved.size !== countryIds.value.length || countryIds.value.some((countryId) => !saved.has(countryId));
}

/** Only what differs from the saved photo. */
function changes(current: MediaDetail): MediaChange {
  const changed: MediaChange = {};
  for (const key of TEXT_KEYS) {
    const value = texts.value[key].trim();
    if (value !== current[key]) changed[key] = value;
  }
  if (countriesChanged(current)) changed.country_ids = [...countryIds.value];
  return changed;
}
const release = useUnsavedChanges(() => photo.value !== null && Object.keys(changes(photo.value)).length > 0);

async function load(): Promise<void> {
  loadError.value = null;
  try {
    const loaded = await getMedia(id);
    if (closed) return;
    // While the photo is being processed someone may already be typing: then only the photo itself is refreshed.
    const current = photo.value;
    if (current !== null && Object.keys(changes(current)).length > 0) photo.value = loaded;
    else show(loaded);
    if (photo.value?.status === 'processing' && polls < MAX_POLLS) {
      polls += 1;
      pollTimer = setTimeout(() => void load(), POLL_MS);
    }
  } catch (caught) {
    loadError.value = caught;
  }
}
void load();
// The list of countries is only a help for choosing: when it does not load, the saved countries still show.
listMediaCountries()
  .then((countries) => {
    allCountries.value = countries.map((country) => ({ value: country.id, label: country.name }));
  })
  .catch(() => undefined);
onUnmounted(() => {
  closed = true;
  clearTimeout(pollTimer);
});

const save = useSubmit(async () => {
  const current = photo.value;
  if (!current) return;
  const changed = changes(current);
  if (Object.keys(changed).length > 0) {
    show(await updateMedia(current.id, changed));
    emit('changed');
  }
  showToast('Foto opgeslagen.');
});

async function remove(): Promise<void> {
  confirming.value = false;
  deleting.value = true;
  deleteError.value = null;
  try {
    await deleteMedia(id);
    showToast('Foto verwijderd.');
    release();
    emit('removed');
  } catch (caught) {
    deleteError.value = caught instanceof ApiError ? caught.message : 'Verwijderen is niet gelukt.';
  } finally {
    deleting.value = false;
  }
}
</script>

<template>
  <SidePanel :title="photo?.title || 'Foto'" :subtitle="facts" @close="emit('close')">
    <template v-if="photo" #badge>
      <StatusBadge :tone="STATUS[photo.status].tone">{{ STATUS[photo.status].label }}</StatusBadge>
    </template>
    <ErrorState v-if="loadError" :error="loadError" @retry="load" />
    <LoadingState v-else-if="!photo" />
    <form v-else id="media-form" class="media-panel" novalidate @submit.prevent="save.submit">
      <img v-if="preview" class="media-panel__preview" :src="preview" :alt="photo.alt_text" />
      <NoticeMessage v-if="photo.status === 'failed'" tone="error">
        Deze foto kon niet worden verwerkt. {{ photo.failure_reason || 'Verwijder hem en upload hem opnieuw.' }}
      </NoticeMessage>
      <NoticeMessage v-if="deleteError" tone="error">{{ deleteError }}</NoticeMessage>
      <NoticeMessage v-if="save.error.value" tone="error">{{ save.error.value }}</NoticeMessage>
      <TextInput v-model="texts.title" label="Titel" :maxlength="200" :error="save.fieldError('title')" />
      <TextInput
        v-model="texts.alt_text"
        label="Beschrijving (alt-tekst)"
        help="Wat staat er op de foto? Voor schermlezers en zoekmachines."
        :maxlength="300"
        :error="save.fieldError('alt_text')"
      />
      <TextInput v-model="texts.caption" label="Bijschrift" :maxlength="500" :error="save.fieldError('caption')" />
      <TextInput
        v-model="texts.photographer"
        label="Fotograaf"
        :maxlength="100"
        :error="save.fieldError('photographer')"
      />
      <MultiSelect
        v-model="countryIds"
        label="Landen op deze foto"
        help="Zo vindt u de foto terug bij een reis of land."
        placeholder="Zoek een land…"
        :options="countryOptions"
        :max="50"
        :error="save.fieldError('country_ids')"
      />
    </form>
    <template v-if="photo" #actions>
      <ActionBar>
        <template #start>
          <AppButton variant="danger" icon="trash" :busy="deleting" @click="confirming = true">Verwijderen</AppButton>
        </template>
        <AppButton type="submit" form="media-form" :busy="save.busy.value">Opslaan</AppButton>
      </ActionBar>
    </template>
  </SidePanel>
  <ConfirmDialog
    :open="confirming"
    title="Foto verwijderen?"
    confirm-label="Verwijderen"
    danger
    @confirm="remove"
    @cancel="confirming = false"
  >
    De foto en alle formaten ervan worden definitief verwijderd. Een foto die nog ergens op de site staat, blijft
    bewaard; je ziet dan waar hij wordt gebruikt.
  </ConfirmDialog>
</template>

<style scoped>
.media-panel {
  display: grid;
  gap: 1rem;
}
.media-panel__preview {
  width: 100%;
  max-height: 320px;
  object-fit: contain;
  border-radius: var(--av-radius);
  background: var(--av-surface-alt);
}
</style>
