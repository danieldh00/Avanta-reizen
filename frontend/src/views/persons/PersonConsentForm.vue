<script setup lang="ts">
import { computed, ref } from 'vue';
import { CONSENT_VIA, recordConsent, type BlockState, type Person } from '@/api/persons';
import { ActionBar, AppButton, DateInput, NoticeMessage, RadioGroup, SelectInput, showToast } from '@/components';
import { useSubmit } from '@/composables/useSubmit';

// Toestemming vastleggen: an art. 9 consent the participant gave after the booking (by phone, by mail …). Only for a
// kind without a valid consent; afterwards the block can be filled under Bijzondere gegevens.
const { person } = defineProps<{ person: Person }>();
const emit = defineEmits<{ saved: [person: Person] }>();

const KINDS: Partial<Record<BlockState['slug'], string>> = {
  religie: 'art9_religie',
  gezondheid: 'art9_gezondheid',
};
const missing = computed(() =>
  person.blocks
    .filter((block) => block.needs_consent && !block.consent_active)
    .map((block) => ({ value: KINDS[block.slug] ?? '', label: block.label })),
);
const GIVEN_BY = [
  { value: 'deelnemer', label: 'De deelnemer' },
  { value: 'ouder_voogd', label: 'Een ouder of voogd' },
];

/** Today in the Netherlands as yyyy-mm-dd. */
const today = new Intl.DateTimeFormat('sv-SE', { timeZone: 'Europe/Amsterdam' }).format(new Date());

const editing = ref(false);
const kind = ref('');
const givenBy = ref('deelnemer');
const givenVia = ref('');
const givenOn = ref(today);

function start(): void {
  kind.value = missing.value.length === 1 ? (missing.value[0]?.value ?? '') : '';
  givenBy.value = 'deelnemer';
  givenVia.value = '';
  givenOn.value = today;
  editing.value = true;
}

const save = useSubmit(async () => {
  const result = await recordConsent(person.id, {
    kind: kind.value,
    given_by: givenBy.value,
    given_via: givenVia.value,
    given_on: givenOn.value,
  });
  editing.value = false;
  showToast('Toestemming vastgelegd');
  emit('saved', result);
});
</script>

<template>
  <div v-if="person.can_edit && missing.length > 0" class="consent-form">
    <AppButton v-if="!editing" variant="outline" @click="start">Toestemming vastleggen</AppButton>
    <form v-else class="consent-form__fields" novalidate @submit.prevent="save.submit">
      <NoticeMessage v-if="save.error.value" tone="error">{{ save.error.value }}</NoticeMessage>
      <p class="consent-form__note">
        Leg alleen vast wat de deelnemer (of bij jonger dan 16 een ouder of voogd) echt heeft gezegd of geschreven.
      </p>
      <RadioGroup
        v-model="kind"
        label="Toestemming voor"
        :options="missing"
        :error="save.fieldError('kind')"
        required
      />
      <RadioGroup
        v-model="givenBy"
        label="Gegeven door"
        :options="GIVEN_BY"
        :error="save.fieldError('given_by')"
        required
      />
      <SelectInput
        v-model="givenVia"
        label="Hoe gegeven"
        placeholder="Kies"
        :options="CONSENT_VIA"
        :error="save.fieldError('given_via')"
        required
      />
      <DateInput v-model="givenOn" label="Gegeven op" :max="today" :error="save.fieldError('given_on')" required />
      <ActionBar>
        <AppButton variant="secondary" @click="editing = false">Annuleren</AppButton>
        <AppButton type="submit" :busy="save.busy.value">Vastleggen</AppButton>
      </ActionBar>
    </form>
  </div>
</template>

<style scoped>
.consent-form,
.consent-form__fields {
  display: grid;
  gap: 1rem;
}
.consent-form {
  justify-items: stretch;
}
.consent-form__note {
  margin: 0;
  color: var(--av-muted);
}
</style>
