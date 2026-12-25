<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import {
  createBooking,
  listBookableTrips,
  manualSources,
  type BookableTrip,
  type Booking,
  type NewBooking,
} from '@/api/bookings';
import { BLOCK_FIELDS } from '@/api/persons';
import {
  ActionBar,
  AppButton,
  CheckboxInput,
  EmailInput,
  ErrorState,
  formatDate,
  LoadingState,
  NoticeMessage,
  RadioGroup,
  SelectInput,
  showToast,
  SidePanel,
  TextArea,
  TextInput,
} from '@/components';
import { useSubmit } from '@/composables/useSubmit';
import { useUnsavedChanges } from '@/composables/useUnsavedChanges';
import { can } from '@/permissions';
import { useSession } from '@/session';
import PersonBlockFields from '../persons/PersonBlockFields.vue';

// Side panel "Aanmelding invoeren" (/app/aanmeldingen/nieuw): office enters a booking that came in by phone, on paper,
// by mail or in person, with the same fields and consents as the booking form. The server checks every rule again
// (rights, capacity, consents, parent or guardian under 16); this form only shows the parts that apply.
const emit = defineEmits<{ saved: [booking: Booking]; close: [] }>();

const GUARDIAN_AGE = 16;
const YES_NO = [
  { value: 'ja', label: 'Ja' },
  { value: 'nee', label: 'Nee' },
] as const;
const GENDERS = [
  { value: 'man', label: 'Man' },
  { value: 'vrouw', label: 'Vrouw' },
] as const;
const PAYMENT = [
  { value: 'aanbetaling', label: 'Eerst de aanbetaling' },
  { value: 'totaal', label: 'In één keer het totaal' },
] as const;

const { user } = useSession();
const mayRecordReligion = computed(() => can(user.value, 'gegevens.religie'));

const trips = ref<BookableTrip[] | null>(null);
const loadError = ref<unknown>(null);

const form = ref<NewBooking>({
  trip_id: '',
  source: 'telefoon',
  note: '',
  allow_existing: false,
  gender: '',
  first_names: '',
  call_name: '',
  last_name: '',
  email: '',
  mobile: '',
  phone: '',
  street: '',
  postal_code: '',
  city: '',
  occupation: '',
  blocks: {},
  consent_religion: false,
  consent_health: false,
  consent_guardian: false,
  travel_with: '',
  earlier_trip: '',
  credit_card: '',
  driver_interest: '',
  driver_before: '',
  driver_when: '',
  payment_choice: 'aanbetaling',
  consent: false,
});

const untouched = JSON.stringify(form.value);
const release = useUnsavedChanges(() => JSON.stringify(form.value) !== untouched);

async function load(): Promise<void> {
  loadError.value = null;
  try {
    trips.value = await listBookableTrips();
  } catch (caught) {
    loadError.value = caught;
  }
}
onMounted(load);

const tripOptions = computed(() =>
  (trips.value ?? []).map((trip) => ({
    value: trip.id,
    label: `${trip.title} · ${formatDate(trip.departure_date)}${trip.full ? ' (vol)' : trip.places_left === null ? '' : ` (${String(trip.places_left)} vrij)`}`,
  })),
);
const chosenTrip = computed(() => trips.value?.find((trip) => trip.id === form.value.trip_id) ?? null);

/** Age today from yyyy-mm-dd, or null while the date is incomplete. */
function ageOf(date: string): number | null {
  const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(date);
  if (!match) return null;
  const today = new Date();
  const age = today.getFullYear() - Number(match[1]);
  const beforeBirthday =
    today.getMonth() + 1 < Number(match[2]) ||
    (today.getMonth() + 1 === Number(match[2]) && today.getDate() < Number(match[3]));
  return beforeBirthday ? age - 1 : age;
}
const minor = computed(() => {
  const age = ageOf(form.value.blocks.birth_date ?? '');
  return age !== null && age < GUARDIAN_AGE;
});

const save = useSubmit(async () => {
  const booking = await createBooking(form.value);
  showToast(`Aanmelding ${booking.reference} ingevoerd`);
  release();
  emit('saved', booking);
});
const blockErrors = computed(() =>
  Object.fromEntries(Object.entries(save.fieldErrors.value).map(([field, messages]) => [`fields.${field}`, messages])),
);
</script>

<template>
  <SidePanel title="Aanmelding invoeren" back-label="Terug naar Aanmeldingen" @close="emit('close')">
    <ErrorState v-if="loadError" :error="loadError" @retry="load" />
    <LoadingState v-else-if="!trips" />
    <form v-else class="booking-create" novalidate @submit.prevent="save.submit">
      <NoticeMessage v-if="save.error.value" tone="error">{{ save.error.value }}</NoticeMessage>

      <fieldset class="booking-create__group">
        <legend>Reis</legend>
        <SelectInput
          v-model="form.trip_id"
          label="Vertrek"
          placeholder="Kies een vertrek"
          required
          :options="tripOptions"
          :help="trips.length === 0 ? 'Er zijn geen vertrekken vanaf vandaag.' : undefined"
          :error="save.fieldError('trip_id')"
        />
        <NoticeMessage v-if="chosenTrip?.full" tone="warning"
          >Dit vertrek is vol; de aanmelding wordt geweigerd.</NoticeMessage
        >
        <RadioGroup
          v-model="form.source"
          label="Binnengekomen"
          required
          :options="manualSources"
          :error="save.fieldError('source')"
        />
        <TextArea
          v-model="form.note"
          label="Notitie voor de historie"
          :rows="2"
          :maxlength="1000"
          :error="save.fieldError('note')"
        />
      </fieldset>

      <fieldset class="booking-create__group">
        <legend>Deelnemer</legend>
        <RadioGroup
          v-model="form.gender"
          label="Geslacht"
          required
          :options="GENDERS"
          :error="save.fieldError('gender')"
        />
        <TextInput
          v-model="form.first_names"
          label="Voornamen (volgens paspoort)"
          required
          :maxlength="120"
          :error="save.fieldError('first_names')"
        />
        <TextInput
          v-model="form.call_name"
          label="Roepnaam"
          required
          :maxlength="60"
          :error="save.fieldError('call_name')"
        />
        <TextInput
          v-model="form.last_name"
          label="Achternaam"
          required
          :maxlength="120"
          :error="save.fieldError('last_name')"
        />
        <EmailInput v-model="form.email" required :error="save.fieldError('email')" />
        <TextInput
          v-model="form.mobile"
          label="Mobiel"
          type="tel"
          required
          :maxlength="30"
          :error="save.fieldError('mobile')"
        />
        <TextInput v-model="form.phone" label="Telefoon" type="tel" :maxlength="30" :error="save.fieldError('phone')" />
        <TextInput
          v-model="form.street"
          label="Straat en huisnummer"
          required
          :maxlength="160"
          :error="save.fieldError('street')"
        />
        <TextInput
          v-model="form.postal_code"
          label="Postcode"
          required
          :maxlength="12"
          :error="save.fieldError('postal_code')"
        />
        <TextInput v-model="form.city" label="Woonplaats" required :maxlength="100" :error="save.fieldError('city')" />
        <TextInput
          v-model="form.occupation"
          label="Beroep"
          required
          :maxlength="120"
          :error="save.fieldError('occupation')"
        />
      </fieldset>

      <fieldset class="booking-create__group">
        <legend>Reisdocument en noodnummer</legend>
        <PersonBlockFields
          v-model="form.blocks"
          :fields="[...BLOCK_FIELDS.identiteit, ...BLOCK_FIELDS.noodnummer]"
          :errors="blockErrors"
          :error="null"
        />
      </fieldset>

      <fieldset class="booking-create__group">
        <legend>Bijzondere gegevens</legend>
        <template v-if="mayRecordReligion">
          <PersonBlockFields v-model="form.blocks" :fields="BLOCK_FIELDS.religie" :errors="blockErrors" :error="null" />
          <CheckboxInput
            v-model="form.consent_religion"
            label="De deelnemer geeft toestemming om het kerkgenootschap vast te leggen"
            :error="save.fieldError('consent_religion')"
          />
        </template>
        <PersonBlockFields
          v-model="form.blocks"
          :fields="BLOCK_FIELDS.gezondheid"
          :errors="blockErrors"
          :error="null"
        />
        <CheckboxInput
          v-model="form.consent_health"
          label="De deelnemer geeft toestemming om de bijzonderheden vast te leggen"
          :error="save.fieldError('consent_health')"
        />
      </fieldset>

      <fieldset v-if="minor" class="booking-create__group">
        <legend>Ouder of voogd (deelnemer onder 16)</legend>
        <PersonBlockFields v-model="form.blocks" :fields="BLOCK_FIELDS.ouder" :errors="blockErrors" :error="null" />
        <CheckboxInput
          v-model="form.consent_guardian"
          label="De ouder of voogd geeft toestemming voor deze aanmelding"
          :error="save.fieldError('consent_guardian')"
        />
      </fieldset>

      <fieldset class="booking-create__group">
        <legend>Vragen</legend>
        <TextInput
          v-model="form.travel_with"
          label="Reist samen met"
          :maxlength="200"
          :error="save.fieldError('travel_with')"
        />
        <RadioGroup
          v-model="form.earlier_trip"
          label="Eerder met Avanta gereisd"
          required
          :options="YES_NO"
          :error="save.fieldError('earlier_trip')"
        />
        <RadioGroup
          v-model="form.credit_card"
          label="Heeft een creditcard"
          required
          :options="YES_NO"
          :error="save.fieldError('credit_card')"
        />
        <RadioGroup
          v-model="form.driver_interest"
          label="Wil chauffeur zijn"
          required
          :options="YES_NO"
          :error="save.fieldError('driver_interest')"
        />
        <RadioGroup
          v-model="form.driver_before"
          label="Eerder chauffeur geweest"
          required
          :options="YES_NO"
          :error="save.fieldError('driver_before')"
        />
        <TextInput
          v-if="form.driver_before === 'ja'"
          v-model="form.driver_when"
          label="Wanneer chauffeur geweest"
          :maxlength="200"
          :error="save.fieldError('driver_when')"
        />
      </fieldset>

      <fieldset class="booking-create__group">
        <legend>Betalen en akkoord</legend>
        <RadioGroup
          v-model="form.payment_choice"
          label="Betaling"
          required
          :options="PAYMENT"
          :error="save.fieldError('payment_choice')"
        />
        <CheckboxInput
          v-model="form.consent"
          label="De deelnemer gaat akkoord met de voorwaarden en de privacyverklaring"
          required
          :error="save.fieldError('consent')"
        />
        <CheckboxInput
          v-model="form.allow_existing"
          label="Ook invoeren als deze deelnemer al een aanmelding voor dit vertrek heeft"
        />
      </fieldset>

      <ActionBar>
        <AppButton variant="secondary" @click="emit('close')">Annuleren</AppButton>
        <AppButton type="submit" :busy="save.busy.value">Aanmelding opslaan</AppButton>
      </ActionBar>
    </form>
  </SidePanel>
</template>

<style scoped>
.booking-create,
.booking-create__group {
  display: grid;
  gap: 1rem;
}
.booking-create__group {
  margin: 0;
  padding: 0;
  border: 0;
  min-width: 0;
}
.booking-create__group legend {
  margin: 0 0 0.25rem;
  padding: 0;
  font-weight: 700;
  color: var(--av-ink);
}
</style>
