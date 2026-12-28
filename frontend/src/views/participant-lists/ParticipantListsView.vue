<script setup lang="ts">
import { onMounted, reactive, ref, watch } from 'vue';
import {
  listParticipantLists,
  participantListUrl,
  type CategorySlug,
  type ParticipantListTrip,
  type ParticipantLists,
} from '@/api/participant-lists';
import {
  CheckboxInput,
  DataList,
  ErrorState,
  ExportButton,
  FilterChips,
  LoadingState,
  NoticeMessage,
  PageContainer,
  PageHeader,
  formatDate,
  type DataColumn,
} from '@/components';

// Deelnemerslijsten: per departure an Excel file with the participants (bookings that are not cancelled). Special data
// is chosen per category; the server refuses what the user has no right to (a trip leader only inside the window).
const result = ref<ParticipantLists | null>(null);
const loadError = ref<unknown>(null);
/** Office chooses a period; a trip leader only has their own departures. False until the first answer. */
const office = ref(false);
const period = ref('actueel');
const PERIODS = [
  { value: 'actueel', label: 'Komende en recente reizen' },
  { value: 'eerder', label: 'Eerdere reizen' },
];
const chosen = reactive<Record<string, Partial<Record<CategorySlug, boolean>>>>({});

const columns: DataColumn<ParticipantListTrip>[] = [
  { key: 'title', label: 'Reis', value: (trip) => (trip.code ? `${trip.title} (${trip.code})` : trip.title) },
  { key: 'departure_date', label: 'Vertrek', value: (trip) => formatDate(trip.departure_date) },
  { key: 'participant_count', label: 'Deelnemers', align: 'end', value: (trip) => trip.participant_count },
  { key: 'download', label: 'Exporteren' },
];

function chosenSlugs(trip: ParticipantListTrip): CategorySlug[] {
  return trip.categories.filter((slug) => chosen[trip.id]?.[slug] === true);
}

function labelOf(slug: CategorySlug): string {
  return result.value?.categories.find((category) => category.slug === slug)?.label ?? slug;
}

function setChoice(trip: ParticipantListTrip, slug: CategorySlug, value: boolean): void {
  chosen[trip.id] = { ...chosen[trip.id], [slug]: value };
}

async function load(): Promise<void> {
  const asked = period.value;
  loadError.value = null;
  result.value = null;
  try {
    const loaded = await listParticipantLists(asked === 'eerder');
    // Another period was chosen meanwhile: that answer counts.
    if (asked === period.value) {
      result.value = loaded;
      office.value = !loaded.limited;
    }
  } catch (caught) {
    loadError.value = caught;
  }
}

onMounted(load);
watch(period, load);
</script>

<template>
  <PageContainer>
    <PageHeader title="Deelnemerslijsten" />
    <FilterChips v-if="office" v-model="period" :chips="PERIODS" label="Periode" class="lists__period" />
    <ErrorState v-if="loadError" :error="loadError" @retry="load" />
    <LoadingState v-else-if="!result" />
    <div v-else>
      <p>
        Per vertrek een Excel-bestand met alle aanmeldingen die niet geannuleerd zijn. Kies alleen de bijzondere
        gegevens die je echt nodig hebt; elke export wordt gelogd.
      </p>
      <NoticeMessage v-if="result.limited" tone="info">
        Je ziet alleen je eigen vertrekken, met naam, mobiel en e-mail. Identiteit en gezondheid kun je kiezen
        {{ result.window }}.
      </NoticeMessage>
      <DataList
        :columns="columns"
        :rows="result.items"
        :row-key="(trip) => trip.id"
        caption="Deelnemerslijsten per vertrek"
        readonly
        :empty-text="
          result.limited
            ? 'Er zijn nog geen vertrekken met aanmeldingen waar jij reisleider van bent. Hangt je account niet aan je reisleidersprofiel, vraag dat dan aan de beheerder.'
            : period === 'eerder'
              ? 'Geen eerdere reizen met aanmeldingen.'
              : 'Nog geen reizen met aanmeldingen.'
        "
      >
        <template #cell-download="{ row }">
          <div class="lists__download">
            <CheckboxInput
              v-for="slug in row.categories"
              :key="slug"
              :model-value="chosen[row.id]?.[slug] === true"
              :label="labelOf(slug)"
              @update:model-value="setChoice(row, slug, $event)"
            />
            <ExportButton :href="participantListUrl(row.id, chosenSlugs(row))" label="Download (.xlsx)" />
          </div>
        </template>
      </DataList>
    </div>
  </PageContainer>
</template>

<style scoped>
.lists__period {
  margin-bottom: 1rem;
}
.lists__download {
  display: grid;
  gap: 0.5rem;
  justify-items: start;
}
</style>
