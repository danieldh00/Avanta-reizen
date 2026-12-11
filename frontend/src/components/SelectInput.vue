<script setup lang="ts">
import FormField from './FormField.vue';
import type { SelectOption } from './types';

// Choice from a fixed list. An empty value stands for "nothing chosen" and shows the placeholder.
const model = defineModel<string>({ default: '' });

defineProps<{
  label: string;
  options: readonly SelectOption[];
  placeholder?: string;
  help?: string | undefined;
  error?: string | undefined;
  required?: boolean;
  hideLabel?: boolean;
}>();
</script>

<template>
  <FormField :label="label" :help="help" :error="error" :required="required" :hide-label="hideLabel">
    <template #default="field">
      <select
        :id="field.id"
        v-model="model"
        class="av-input select-input"
        :required="required"
        :aria-invalid="field.invalid || undefined"
        :aria-describedby="field.describedBy"
      >
        <option v-if="placeholder !== undefined" value="">{{ placeholder }}</option>
        <option v-for="option in options" :key="option.value" :value="option.value">{{ option.label }}</option>
      </select>
    </template>
  </FormField>
</template>

<style scoped>
.select-input {
  padding-right: 2rem;
  appearance: none;
  background: var(--av-surface)
    url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 24 24' fill='none' stroke='%2355545b' stroke-width='2.4'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E")
    no-repeat right 0.7rem center;
}
</style>
