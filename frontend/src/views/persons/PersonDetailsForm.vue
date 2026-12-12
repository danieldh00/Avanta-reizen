<script setup lang="ts">
import { ref } from 'vue';
import { updatePerson, type Person, type PlainFields } from '@/api/persons';
import { ActionBar, AppButton, EmailInput, NoticeMessage, SelectInput, showToast, TextInput } from '@/components';
import { useSubmit } from '@/composables/useSubmit';

// Name, address and contact of a person. Read-only without the right deelnemers.wijzigen (the server decides:
// person.can_edit) and after the person has been erased.
const { person } = defineProps<{ person: Person }>();
const emit = defineEmits<{ saved: [person: Person] }>();

const GENDERS = [
  { value: 'man', label: 'Man' },
  { value: 'vrouw', label: 'Vrouw' },
] as const;

function fieldsOf(source: Person): PlainFields {
  const { gender, first_names, call_name, last_name, email, mobile, phone, street, postal_code, city, occupation } =
    source;
  return { gender, first_names, call_name, last_name, email, mobile, phone, street, postal_code, city, occupation };
}

const form = ref<PlainFields>(fieldsOf(person));

const save = useSubmit(async () => {
  const result = await updatePerson(person.id, form.value);
  form.value = fieldsOf(result);
  showToast('Deelnemer opgeslagen');
  emit('saved', result);
});
</script>

<template>
  <form class="person-form" @submit.prevent="save.submit">
    <NoticeMessage v-if="!person.can_edit" tone="info">Je kunt deze gegevens alleen inzien.</NoticeMessage>
    <NoticeMessage v-if="save.error.value" tone="error">{{ save.error.value }}</NoticeMessage>
    <fieldset class="person-form__fields" :disabled="!person.can_edit">
      <legend class="visually-hidden">Naam, adres en contact</legend>
      <SelectInput
        v-model="form.gender"
        label="Geslacht"
        placeholder="Onbekend"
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
      <TextInput v-model="form.call_name" label="Roepnaam" :maxlength="60" :error="save.fieldError('call_name')" />
      <TextInput
        v-model="form.last_name"
        label="Achternaam"
        required
        :maxlength="120"
        :error="save.fieldError('last_name')"
      />
      <EmailInput v-model="form.email" required :error="save.fieldError('email')" />
      <TextInput v-model="form.mobile" label="Mobiel" type="tel" :maxlength="30" :error="save.fieldError('mobile')" />
      <TextInput v-model="form.phone" label="Telefoon" type="tel" :maxlength="30" :error="save.fieldError('phone')" />
      <TextInput
        v-model="form.street"
        label="Straat en huisnummer"
        :maxlength="160"
        :error="save.fieldError('street')"
      />
      <TextInput v-model="form.postal_code" label="Postcode" :maxlength="12" :error="save.fieldError('postal_code')" />
      <TextInput v-model="form.city" label="Woonplaats" :maxlength="100" :error="save.fieldError('city')" />
      <TextInput v-model="form.occupation" label="Beroep" :maxlength="120" :error="save.fieldError('occupation')" />
    </fieldset>
    <ActionBar v-if="person.can_edit">
      <AppButton variant="secondary" @click="form = fieldsOf(person)">Herstellen</AppButton>
      <AppButton type="submit" :busy="save.busy.value">Opslaan</AppButton>
    </ActionBar>
  </form>
</template>

<style scoped>
.person-form,
.person-form__fields {
  display: grid;
  gap: 1rem;
}
.person-form__fields {
  margin: 0;
  padding: 0;
  border: 0;
  min-width: 0;
}
</style>
