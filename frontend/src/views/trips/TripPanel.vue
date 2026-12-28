<script setup lang="ts">
import { computed, ref } from 'vue';
import { KIND_LABELS, listCategories } from '@/api/categories';
import { ApiError } from '@/api/errors';
import { listGuides } from '@/api/guides';
import { copyTrip, createTrip, deleteTrip, getTrip, updateTrip, type TripDetail } from '@/api/trips';
import {
  ActionBar,
  AppButton,
  ConfirmDialog,
  DateInput,
  ErrorState,
  formatDate,
  LoadingState,
  NoticeMessage,
  SidePanel,
  StatusBadge,
  TextInput,
  showToast,
  type SelectOption,
} from '@/components';
import { useSubmit } from '@/composables/useSubmit';
import { differsFromStart, useUnsavedChanges } from '@/composables/useUnsavedChanges';
import { can } from '@/permissions';
import { useSession } from '@/session';
import TripFields from './TripFields.vue';
import TripPhotos from './TripPhotos.vue';
import {
  AMOUNT_FIELDS,
  changedFields,
  emptyTripForm,
  noInvalidAmounts,
  tripForm,
  placesText,
  type TripForm,
} from './tripForm';

// Side panel of Reizen: a new trip (id = null: title, departure date and address only) or an existing one with all
// fields, the photos, a copy for a new departure and delete. Saving sends only the changed fields.
const { id } = defineProps<{ id: string | null }>();
const emit = defineEmits<{ saved: [id: string]; removed: []; close: [] }>();

const trip = ref<TripDetail | null>(null);
// What the form was filled from; a photo change refreshes `trip` but must not make old texts look edited.
const baseline = ref<TripDetail | null>(null);
const loadError = ref<unknown>(null);
const form = ref<TripForm>(emptyTripForm());
const guideOptions = ref<SelectOption[]>([]);
const categoryOptions = ref<SelectOption[]>([]);
const confirmDelete = ref(false);
const photosSaving = ref(false);
// Amounts that cannot be read, by field: the form keeps the last valid amount, so saving must wait for a correction.
const invalidAmounts = ref(noInvalidAmounts());
const unreadable = computed(() =>
  AMOUNT_FIELDS.filter(({ key }) => invalidAmounts.value[key]).map(({ label }) => label),
);
const copyOpen = ref(false);
const copyDate = ref('');
// useSubmit keeps the error of the last try; the dialog shows it only after a try since it was opened.
const copyTried = ref(false);
const copyError = computed(() => (copyTried.value ? copy.error.value : null));
const copyDateError = computed(() => (copyTried.value ? copy.fieldError('departure_date') : undefined));

const { user } = useSession();
const canSeeBookings = computed(() => can(user.value, 'aanmeldingen'));
const title = computed(() => (id === null ? 'Nieuwe reis' : (trip.value?.title ?? 'Reis')));
const subtitle = computed(() =>
  trip.value ? `${formatDate(trip.value.departure_date)} · /reis/${trip.value.slug}/` : undefined,
);

function show(loaded: TripDetail): void {
  trip.value = loaded;
  baseline.value = loaded;
  form.value = tripForm(loaded);
}

/** The guides and categories to choose from; a guide no longer in the list still shows by name. */
async function loadOptions(): Promise<void> {
  const [guides, categories] = await Promise.all([listGuides(), listCategories()]);
  guideOptions.value = guides.map((guide) => ({
    value: guide.id,
    label: [guide.name, guide.surname].filter(Boolean).join(' '),
  }));
  categoryOptions.value = categories.map((category) => ({
    value: category.id,
    label: `${category.name} (${KIND_LABELS[category.kind]})`,
  }));
}

async function load(): Promise<void> {
  if (id === null) return;
  loadError.value = null;
  try {
    const [loaded] = await Promise.all([getTrip(id), loadOptions()]);
    show(loaded);
  } catch (caught) {
    loadError.value = caught;
  }
}
void load();

const typed = differsFromStart(() => form.value);
const release = useUnsavedChanges(() =>
  baseline.value === null
    ? typed()
    : unreadable.value.length > 0 || Object.keys(changedFields(form.value, baseline.value)).length > 0,
);

const save = useSubmit(async () => {
  const current = trip.value;
  if (current === null) {
    const { title: name, departure_date, slug } = form.value;
    const created = await createTrip({ title: name.trim(), departure_date, slug: slug.trim() });
    showToast('Reis aangemaakt.');
    release();
    emit('saved', created.id);
    return;
  }
  if (unreadable.value.length > 0) {
    throw new ApiError(
      422,
      `Niet opgeslagen: verbeter eerst ${unreadable.value.join(', ')}. Schrijf een bedrag als 1.250 of 1.250,00.`,
    );
  }
  const changed = changedFields(form.value, baseline.value ?? current);
  if (Object.keys(changed).length > 0) show(await updateTrip(current.id, changed, current.updated_at));
  showToast('Reis opgeslagen.');
  emit('saved', current.id);
});

const copy = useSubmit(async () => {
  if (trip.value === null) return;
  const created = await copyTrip(trip.value.id, copyDate.value);
  copyOpen.value = false;
  showToast('Reis gekopieerd. De kopie staat offline.');
  emit('saved', created.id);
});

const remove = useSubmit(async () => {
  confirmDelete.value = false;
  if (id === null) return;
  await deleteTrip(id);
  showToast('Reis verwijderd.');
  release();
  emit('removed');
});

function openCopy(): void {
  copyDate.value = '';
  copyTried.value = false;
  copyOpen.value = true;
}

async function submitCopy(): Promise<void> {
  copyTried.value = true;
  await copy.submit();
}

const error = computed(() => save.error.value ?? remove.error.value);
</script>

<template>
  <SidePanel :title="title" :subtitle="subtitle" @close="emit('close')">
    <ErrorState v-if="loadError" :error="loadError" @retry="load" />
    <LoadingState v-else-if="id !== null && !trip" />
    <div v-else class="trip-panel">
      <NoticeMessage v-if="error" tone="error">{{ error }}</NoticeMessage>
      <p v-if="trip" class="trip-panel__places">
        <span>{{ placesText(trip) }}</span>
        <StatusBadge v-if="trip.full" tone="warning">Volgeboekt</StatusBadge>
        <RouterLink v-if="canSeeBookings" :to="`/app/aanmeldingen?reis=${trip.id}`">Aanmeldingen bekijken</RouterLink>
      </p>
      <form id="trip-form" class="trip-panel__form" novalidate @submit.prevent="save.submit">
        <TripFields
          v-if="trip"
          v-model="form"
          v-model:invalid-amounts="invalidAmounts"
          :field-error="save.fieldError"
          :guide-options="guideOptions"
          :category-options="categoryOptions"
        />
        <template v-else>
          <TextInput v-model="form.title" label="Titel" required :maxlength="200" :error="save.fieldError('title')" />
          <DateInput
            v-model="form.departure_date"
            label="Vertrekdatum"
            required
            :error="save.fieldError('departure_date')"
          />
          <TextInput
            v-model="form.slug"
            label="Adres"
            help="De pagina wordt /reis/<adres>/. Leeg laten maakt het uit de titel."
            :maxlength="80"
            :error="save.fieldError('slug')"
          />
          <p class="trip-panel__note">De reis start offline; de rest vul je na het aanmaken in.</p>
        </template>
      </form>
      <TripPhotos
        v-if="trip"
        v-model:saving="photosSaving"
        :trip="trip"
        :locked="save.busy.value"
        @changed="trip = $event"
      />
    </div>
    <template #actions>
      <ActionBar>
        <template v-if="trip" #start>
          <AppButton variant="danger" icon="trash" :busy="remove.busy.value" @click="confirmDelete = true">
            Verwijderen
          </AppButton>
          <AppButton variant="secondary" icon="calendar" @click="openCopy">Kopiëren</AppButton>
        </template>
        <AppButton type="submit" form="trip-form" :busy="save.busy.value || photosSaving">Opslaan</AppButton>
      </ActionBar>
    </template>
  </SidePanel>
  <ConfirmDialog
    :open="confirmDelete"
    title="Reis verwijderen?"
    confirm-label="Verwijderen"
    danger
    @confirm="remove.submit"
    @cancel="confirmDelete = false"
  >
    {{ title }} wordt definitief verwijderd. De foto's blijven in de fotobibliotheek.
  </ConfirmDialog>
  <ConfirmDialog
    v-if="trip"
    :open="copyOpen"
    title="Reis kopiëren"
    confirm-label="Kopiëren"
    @confirm="submitCopy"
    @cancel="copyOpen = false"
  >
    <div class="trip-panel">
      <p class="trip-panel__note">
        De kopie krijgt dezelfde gegevens, reisleider, reistypes en foto's, en staat offline tot je hem online zet. Een
        aanbieding, de statustekst en gegarandeerd vertrek gaan niet mee.
      </p>
      <NoticeMessage v-if="copyError && !copyDateError" tone="error">
        {{ copyError }}
      </NoticeMessage>
      <DateInput v-model="copyDate" label="Nieuwe vertrekdatum" required :error="copyDateError" />
    </div>
  </ConfirmDialog>
</template>

<style scoped>
.trip-panel,
.trip-panel__form {
  display: grid;
  gap: 1rem;
}
.trip-panel__places {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.35rem 0.75rem;
  margin: 0;
}
.trip-panel__note {
  margin: 0;
  color: var(--av-muted);
  font-size: 14px;
}
</style>
