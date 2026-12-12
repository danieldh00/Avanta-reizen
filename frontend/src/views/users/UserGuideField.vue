<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { listGuides } from '@/api/guides';
import { SelectInput, type SelectOption } from '@/components';

// Choice of the guide profile of a trip leader: with it the trip leader sees the bookings of the own departures.
// Loading the guides needs the right `reizen`; without it the field says so instead of failing the form.
defineProps<{ error?: string | undefined }>();
const model = defineModel<string>({ default: '' });

const options = ref<SelectOption[]>([]);
const failed = ref(false);

onMounted(async () => {
  try {
    const guides = await listGuides();
    options.value = guides.map((guide) => ({ value: guide.id, label: `${guide.name} ${guide.surname}`.trim() }));
  } catch {
    failed.value = true;
  }
});
</script>

<template>
  <SelectInput
    v-model="model"
    label="Reisleidersprofiel"
    placeholder="Geen profiel (ziet geen aanmeldingen)"
    :options="options"
    :help="
      failed
        ? 'De reisleiders konden niet worden geladen (recht Reizen nodig).'
        : 'De reisleider ziet alleen de aanmeldingen van de eigen vertrekken.'
    "
    :error="error"
  />
</template>
