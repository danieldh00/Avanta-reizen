<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { createInfobrief, listInfobriefTrips, type InfobriefTrip } from '@/api/infobrief';
import { ErrorState, formatDate, LoadingState, NoticeMessage, SelectInput, showToast, TextInput } from '@/components';
import { useSubmit } from '@/composables/useSubmit';
import { differsFromStart, useUnsavedChanges } from '@/composables/useUnsavedChanges';

// The form of a new infobrief: the departure and the subject. The draft starts empty; the panel then opens it.
const emit = defineEmits<{ created: [id: string] }>();

const trips = ref<InfobriefTrip[] | null>(null);
const loadError = ref<unknown>(null);
const form = ref({ trip_id: '', subject: '' });
const release = useUnsavedChanges(differsFromStart(() => form.value));

async function load(): Promise<void> {
  loadError.value = null;
  try {
    trips.value = await listInfobriefTrips();
  } catch (caught) {
    loadError.value = caught;
  }
}
onMounted(load);

const create = useSubmit(async () => {
  const created = await createInfobrief({ trip_id: form.value.trip_id, subject: form.value.subject.trim() });
  showToast('Concept aangemaakt.');
  release();
  emit('created', created.id);
});

defineExpose({ busy: create.busy });
</script>

<template>
  <ErrorState v-if="loadError" :error="loadError" @retry="load" />
  <LoadingState v-else-if="trips === null" />
  <form v-else id="infobrief-new" class="infobrief-new" novalidate @submit.prevent="create.submit">
    <NoticeMessage v-if="create.error.value" tone="error">{{ create.error.value }}</NoticeMessage>
    <SelectInput
      v-model="form.trip_id"
      label="Reis"
      required
      placeholder="Kies een vertrek"
      :options="trips.map((trip) => ({ value: trip.id, label: `${trip.title} · ${formatDate(trip.departure_date)}` }))"
      :error="create.fieldError('trip_id')"
    />
    <TextInput v-model="form.subject" label="Onderwerp" :maxlength="200" :error="create.fieldError('subject')" />
  </form>
</template>

<style scoped>
.infobrief-new {
  display: grid;
  gap: 1rem;
}
</style>
