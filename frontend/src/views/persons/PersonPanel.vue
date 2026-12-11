<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { getPerson, type Person } from '@/api/persons';
import { ErrorState, LoadingState, PanelTabs, SidePanel, StatusBadge, type PanelTab } from '@/components';
import PersonBlockItem from './PersonBlockItem.vue';
import PersonConsents from './PersonConsents.vue';
import PersonDetailsForm from './PersonDetailsForm.vue';

// Side panel of Deelnemers: name, address and contact; the shielded blocks (each opened separately, audited); the
// consents. After every change the panel shows the person as the server returned it and tells the list to reload.
const { id } = defineProps<{ id: string }>();
const emit = defineEmits<{ close: []; changed: [] }>();

const person = ref<Person | null>(null);
const loadError = ref<unknown>(null);
const tab = ref('gegevens');

const tabs = computed<PanelTab[]>(() => [
  { key: 'gegevens', label: 'Gegevens' },
  {
    key: 'bijzonder',
    label: 'Bijzondere gegevens',
    count: person.value?.blocks.filter((block) => block.filled).length ?? 0,
  },
  { key: 'toestemmingen', label: 'Toestemmingen', count: person.value?.consents.length ?? 0 },
]);

async function load(): Promise<void> {
  loadError.value = null;
  try {
    person.value = await getPerson(id);
  } catch (caught) {
    loadError.value = caught;
  }
}

onMounted(load);

function updated(next: Person): void {
  person.value = next;
  emit('changed');
}
</script>

<template>
  <SidePanel
    :title="person?.name ?? 'Deelnemer'"
    :subtitle="person?.email"
    back-label="Terug naar Deelnemers"
    @close="emit('close')"
  >
    <template v-if="person && (person.duplicate_of || person.anonymized_at)" #badge>
      <StatusBadge v-if="person.anonymized_at" tone="cancelled">Gewist</StatusBadge>
      <StatusBadge v-else tone="warning">Mogelijk dubbel</StatusBadge>
    </template>
    <template v-if="person" #tabs>
      <PanelTabs v-model="tab" :tabs="tabs" label="Onderdelen van de deelnemer" />
    </template>
    <ErrorState v-if="loadError" :error="loadError" @retry="load" />
    <LoadingState v-else-if="!person" />
    <PersonDetailsForm v-else-if="tab === 'gegevens'" :person="person" @saved="updated" />
    <div v-else-if="tab === 'bijzonder'" class="person-blocks">
      <PersonBlockItem
        v-for="block in person.blocks"
        :key="block.slug"
        :person-id="person.id"
        :block="block"
        @saved="updated"
      />
    </div>
    <PersonConsents v-else :person="person" @changed="updated" />
  </SidePanel>
</template>

<style scoped>
.person-blocks {
  display: grid;
  gap: 0.75rem;
}
</style>
