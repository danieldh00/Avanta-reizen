<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import {
  getMergePreview,
  markNotDuplicate,
  mergePersons,
  PLAIN_LABELS,
  type MergePreview,
  type Person,
} from '@/api/persons';
import {
  ActionBar,
  AppButton,
  ConfirmDialog,
  ErrorState,
  formatDate,
  formatDateTime,
  LoadingState,
  NoticeMessage,
  RadioGroup,
  showToast,
} from '@/components';
import { useSubmit } from '@/composables/useSubmit';

// Tab "Dubbel" of a possible duplicate: per differing field which value stays, per filled block what happens to it
// (only with the right of the block; otherwise the empty fields are filled). When a block differs there is no default:
// the user chooses, and without the right of that block somebody else has to merge. The content of blocks stays behind
// *Toon* on each person. Merging deletes this duplicate, so it asks for confirmation first.
const { person } = defineProps<{ person: Person }>();
const emit = defineEmits<{ merged: [kept: Person]; changed: [person: Person] }>();

const preview = ref<MergePreview | null>(null);
const loadError = ref<unknown>(null);
const fieldChoices = ref<Record<string, string>>({});
const blockChoices = ref<Record<string, string>>({});
const confirming = ref(false);

const shown = (value: string) => (value === '' ? '(leeg)' : value);
const differing = computed(() =>
  (preview.value?.fields ?? []).filter(
    (field) => field.original.trim().toLowerCase() !== field.duplicate.trim().toLowerCase(),
  ),
);
const filledBlocks = computed(() =>
  (preview.value?.blocks ?? []).filter(
    (block) => block.duplicate_filled || (block.consent_ended && block.original_filled),
  ),
);
type MergeBlock = MergePreview['blocks'][number];
const refused = computed(() => (preview.value?.blocks ?? []).filter((block) => block.differs && !block.can_choose));
const unchosen = computed(() =>
  (preview.value?.blocks ?? []).filter((block) => block.differs && block.can_choose && !blockChoices.value[block.slug]),
);
const mayMerge = computed(
  () => preview.value?.unreadable === false && refused.value.length === 0 && unchosen.value.length === 0,
);

function blockLabel(block: MergeBlock): string {
  if (block.differs) return `${block.label}: verschilt, kies wat blijft`;
  return `${block.label} (blijft: ${block.original_filled ? 'ingevuld' : 'leeg'})`;
}
const BLOCK_OPTIONS = [
  {
    value: 'fill',
    label:
      'Aanvullen: bestaande waarden houden, lege velden van het dubbel overnemen (een paspoort of ID-kaart als geheel)',
  },
  { value: 'keep', label: 'Alleen de bestaande gegevens houden' },
  { value: 'remove', label: 'De gegevens van het dubbel overnemen' },
];

async function load(): Promise<void> {
  loadError.value = null;
  try {
    const loaded = await getMergePreview(person.id);
    // Default: the filled value of the person that stays; when that is empty, the duplicate's.
    fieldChoices.value = Object.fromEntries(
      loaded.fields.map((field) => [field.name, field.original === '' ? 'remove' : 'keep']),
    );
    blockChoices.value = Object.fromEntries(
      loaded.blocks.filter((block) => !block.differs).map((block) => [block.slug, 'fill']),
    );
    preview.value = loaded;
  } catch (caught) {
    loadError.value = caught;
  }
}

onMounted(load);

const merge = useSubmit(async () => {
  confirming.value = false;
  if (preview.value === null) return;
  const kept = await mergePersons(person.id, {
    with: preview.value.original.id,
    fields: fieldChoices.value,
    blocks: blockChoices.value,
  });
  showToast('Samengevoegd; het dubbel is verwijderd');
  emit('merged', kept);
});

const notDuplicate = useSubmit(async () => {
  const result = await markNotDuplicate(person.id);
  showToast('Markering mogelijk dubbel weggehaald');
  emit('changed', result);
});
</script>

<template>
  <ErrorState v-if="loadError" :error="loadError" @retry="load" />
  <LoadingState v-else-if="!preview" />
  <div v-else class="person-merge">
    <NoticeMessage v-if="merge.error.value || notDuplicate.error.value" tone="error">{{
      merge.error.value ?? notDuplicate.error.value
    }}</NoticeMessage>
    <p class="merge-intro">
      Dit dubbel (aangemaakt {{ formatDateTime(preview.duplicate.created_at) }},
      {{ preview.duplicate.consents }} toestemming(en)) wordt samengevoegd met
      <strong>{{ preview.original.name }}</strong>. Toestemmingen gaan mee; het dubbel wordt daarna verwijderd.
    </p>
    <NoticeMessage v-if="preview.unreadable" tone="warning">
      De bijzondere gegevens van een van beide deelnemers zijn niet te openen, dus samenvoegen kan nu niet. Meld dit bij
      de beheerder. Is dit iemand anders, kies dan Geen dubbel.
    </NoticeMessage>
    <NoticeMessage v-for="trip in preview.same_trips" :key="trip.title + trip.departure_date" tone="warning">
      Beide deelnemers staan op {{ trip.title }} ({{ formatDate(trip.departure_date) }}). Na het samenvoegen heeft één
      persoon twee aanmeldingen op deze reis; annuleer er een:
      <template v-for="(booking, index) in trip.bookings" :key="booking.id">
        <template v-if="index > 0">, </template>
        <RouterLink :to="`/app/aanmeldingen/${booking.id}`">{{ booking.reference }}</RouterLink>
      </template>
    </NoticeMessage>
    <section class="merge-section" aria-labelledby="merge-fields">
      <h3 id="merge-fields" class="merge-heading">Gegevens</h3>
      <p v-if="differing.length === 0" class="merge-note">Alle gegevens zijn gelijk.</p>
      <RadioGroup
        v-for="field in differing"
        :key="field.name"
        :model-value="fieldChoices[field.name] ?? 'keep'"
        :label="PLAIN_LABELS[field.name] ?? field.name"
        :options="[
          { value: 'keep', label: `Blijft: ${shown(field.original)}` },
          { value: 'remove', label: `Dubbel: ${shown(field.duplicate)}` },
        ]"
        @update:model-value="fieldChoices[field.name] = $event"
      />
    </section>
    <section v-if="!preview.unreadable" class="merge-section" aria-labelledby="merge-blocks">
      <h3 id="merge-blocks" class="merge-heading">Bijzondere gegevens</h3>
      <p class="merge-note">De inhoud staat hier niet; bekijk die zo nodig met Toon bij elke deelnemer.</p>
      <p v-if="filledBlocks.length === 0" class="merge-note">Het dubbel heeft geen bijzondere gegevens.</p>
      <template v-for="block in filledBlocks" :key="block.slug">
        <p v-if="block.consent_ended" class="merge-note">
          <strong>{{ block.label }}</strong>: de toestemming is ingetrokken, deze gegevens worden gewist.
        </p>
        <RadioGroup
          v-else-if="block.can_choose"
          :model-value="blockChoices[block.slug] ?? ''"
          :label="blockLabel(block)"
          :options="BLOCK_OPTIONS"
          @update:model-value="blockChoices[block.slug] = $event"
        />
        <NoticeMessage v-else-if="block.differs" tone="warning">
          <strong>{{ block.label }}</strong> verschilt en je hebt geen recht op deze gegevens. Laat iemand met dat recht
          samenvoegen.
        </NoticeMessage>
        <p v-else class="merge-note">
          <strong>{{ block.label }}</strong>: zonder recht op deze gegevens worden alleen lege velden aangevuld.
        </p>
      </template>
    </section>
    <p v-if="unchosen.length > 0" class="merge-note">Kies eerst wat er blijft bij de gegevens die verschillen.</p>
    <ActionBar>
      <template #start>
        <AppButton variant="outline" :busy="notDuplicate.busy.value" @click="notDuplicate.submit"
          >Geen dubbel</AppButton
        >
      </template>
      <AppButton :busy="merge.busy.value" :disabled="!mayMerge" @click="confirming = true">Samenvoegen</AppButton>
    </ActionBar>
    <ConfirmDialog
      :open="confirming"
      title="Samenvoegen?"
      confirm-label="Samenvoegen"
      danger
      @confirm="merge.submit"
      @cancel="confirming = false"
    >
      De gekozen gegevens komen bij {{ preview.original.name }} en dit dubbel wordt verwijderd. Dit kan niet ongedaan
      worden gemaakt.
    </ConfirmDialog>
  </div>
</template>

<style scoped>
.person-merge,
.merge-section {
  display: grid;
  gap: 1rem;
}
.merge-intro,
.merge-note,
.merge-heading {
  margin: 0;
}
.merge-heading {
  font-size: 16px;
  color: var(--av-ink);
}
.merge-note {
  color: var(--av-muted);
}
</style>
