<script setup lang="ts">
import FormField from './FormField.vue';

// Calendar date as "YYYY-MM-DD" (the native date picker); empty string when no date is chosen. A date without time is
// a calendar day in Amsterdam, so no time-zone conversion happens here.
const model = defineModel<string>({ default: '' });

defineProps<{
  label: string;
  help?: string | undefined;
  error?: string | undefined;
  required?: boolean;
  min?: string | undefined;
  max?: string | undefined;
}>();
</script>

<template>
  <FormField :label="label" :help="help" :error="error" :required="required">
    <template #default="field">
      <input
        :id="field.id"
        v-model="model"
        class="av-input"
        type="date"
        :min="min"
        :max="max"
        :required="required"
        :aria-invalid="field.invalid || undefined"
        :aria-describedby="field.describedBy"
      />
    </template>
  </FormField>
</template>
