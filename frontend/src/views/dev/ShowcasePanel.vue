<script setup lang="ts">
import { ref } from 'vue';
import {
  ActionBar,
  AppButton,
  CheckboxInput,
  ConfirmDialog,
  DateInput,
  MoneyInput,
  NoticeMessage,
  PanelTabs,
  RadioGroup,
  SelectInput,
  showToast,
  SidePanel,
  StatusBadge,
  TextArea,
  TextInput,
  type PanelTab,
} from '@/components';
import { STATUS, TRIP_TYPES, type SampleTrip } from './showcase-data';

// Edit panel of the showcase: every form component once, with an error on Plaatsen to show the error state.
const props = defineProps<{ trip: SampleTrip }>();
const emit = defineEmits<{ close: [] }>();

const tab = ref('gegevens');
const tabs: PanelTab[] = [
  { key: 'gegevens', label: 'Gegevens' },
  { key: 'vertrekken', label: 'Vertrekken' },
  { key: 'aanmeldingen', label: 'Aanmeldingen', count: props.trip.booked },
];
const form = ref({
  ...props.trip,
  capacity: String(props.trip.capacity),
  visible: 'ja',
  description: '',
  featured: false,
});
const priceInvalid = ref(false);
const confirmOpen = ref(false);

function save(): void {
  showToast('Reis opgeslagen');
}

function remove(): void {
  confirmOpen.value = false;
  showToast('Reis verwijderd');
  emit('close');
}
</script>

<template>
  <SidePanel
    :title="trip.title"
    subtitle="Gewijzigd door Anne de Vries, gisteren 16:42"
    back-label="Terug naar Reizen"
    @close="emit('close')"
  >
    <template #badge
      ><StatusBadge :tone="STATUS[trip.status].tone">{{ STATUS[trip.status].label }}</StatusBadge></template
    >
    <template #tabs><PanelTabs v-model="tab" :tabs="tabs" label="Onderdelen van de reis" /></template>
    <div v-if="tab === 'gegevens'" class="showcase-form">
      <NoticeMessage tone="success">Reis opgeslagen. De site toont de wijziging direct.</NoticeMessage>
      <TextInput v-model="form.title" label="Titel" required />
      <div class="showcase-form__row">
        <SelectInput v-model="form.type" label="Reistype" :options="TRIP_TYPES" />
        <TextInput v-model="form.destination" label="Land" />
      </div>
      <div class="showcase-form__row">
        <DateInput v-model="form.departure" label="Vertrek" />
        <DateInput v-model="form.returnDate" label="Terugkomst" />
      </div>
      <div class="showcase-form__row">
        <MoneyInput
          v-model="form.priceCents"
          v-model:invalid="priceInvalid"
          label="Reissom"
          help="Opgeslagen in centen"
        />
        <TextInput v-model="form.capacity" label="Plaatsen" error="Minimaal 1 plaats" />
      </div>
      <RadioGroup
        v-model="form.visible"
        label="Zichtbaarheid"
        :options="[
          { value: 'ja', label: 'Gepubliceerd' },
          { value: 'nee', label: 'Concept' },
        ]"
      />
      <TextArea v-model="form.description" label="Korte omschrijving" />
      <CheckboxInput v-model="form.featured" label="Uitlichten op de homepage" />
    </div>
    <NoticeMessage v-else>Dit tabblad vult het domein zelf in.</NoticeMessage>
    <template #actions>
      <ActionBar>
        <template #start
          ><AppButton variant="danger" icon="trash" @click="confirmOpen = true">Verwijderen</AppButton></template
        >
        <AppButton variant="secondary" @click="emit('close')">Annuleren</AppButton>
        <AppButton :disabled="priceInvalid" @click="save">Opslaan</AppButton>
      </ActionBar>
    </template>
    <ConfirmDialog
      :open="confirmOpen"
      title="Reis verwijderen?"
      confirm-label="Verwijderen"
      danger
      @confirm="remove"
      @cancel="confirmOpen = false"
    >
      De reis verdwijnt van de site. Aanmeldingen blijven bewaard.
    </ConfirmDialog>
  </SidePanel>
</template>

<style scoped>
.showcase-form {
  display: grid;
  gap: 1rem;
}
.showcase-form__row {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 1rem;
}
@media (max-width: 719px) {
  .showcase-form__row {
    grid-template-columns: 1fr;
  }
}
</style>
