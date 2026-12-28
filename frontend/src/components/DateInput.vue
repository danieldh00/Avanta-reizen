<script setup lang="ts">
import { computed, ref } from 'vue';
import FormField from './FormField.vue';
import { INCOMPLETE_DATE } from './format';

// Calendar date as "YYYY-MM-DD" (the native date picker); empty string when no date is chosen. A date without time is
// a calendar day in Amsterdam, so no time-zone conversion happens here. A half-filled date looks empty to the browser
// (value '' with validity.badInput): the model then holds INCOMPLETE_DATE, so it counts as a change, the server refuses
// it next to this field and an existing date is never wiped by accident.
const model = defineModel<string>({ default: '' });

const { error } = defineProps<{
  label: string;
  help?: string | undefined;
  error?: string | undefined;
  required?: boolean;
  min?: string | undefined;
  max?: string | undefined;
}>();

const typing = ref(false);
const incomplete = computed(() => model.value === INCOMPLETE_DATE);
// Not while someone is still typing the date.
const shownError = computed(() =>
  incomplete.value ? (typing.value ? undefined : 'Vul de datum helemaal in.') : error,
);

function read(event: Event): void {
  const input = event.target as HTMLInputElement;
  typing.value = event.type === 'input';
  model.value = input.validity.badInput ? INCOMPLETE_DATE : input.value;
}
</script>

<template>
  <FormField :label="label" :help="help" :error="shownError" :required="required">
    <template #default="field">
      <input
        :id="field.id"
        :value="incomplete ? '' : model"
        class="av-input"
        type="date"
        :min="min"
        :max="max"
        :required="required"
        :aria-invalid="field.invalid || undefined"
        :aria-describedby="field.describedBy"
        @input="read"
        @blur="read"
        @keydown.enter="read"
      />
    </template>
  </FormField>
</template>
