<script setup lang="ts">
import { useId } from 'vue';
import type { SelectOption } from './types';

// One choice out of a few, as a fieldset with a legend. Use SelectInput when there are more than about five options.
const model = defineModel<string>({ default: '' });

defineProps<{ label: string; options: readonly SelectOption[]; error?: string | undefined; required?: boolean }>();

const name = useId();
</script>

<template>
  <fieldset class="radio-group" :aria-describedby="error ? `${name}-error` : undefined">
    <legend class="radio-group__legend">{{ label }}</legend>
    <div class="radio-group__options">
      <label v-for="option in options" :key="option.value" class="radio-group__option">
        <input v-model="model" type="radio" :name="name" :value="option.value" :required="required" />
        <span>{{ option.label }}</span>
      </label>
    </div>
    <p v-if="error" :id="`${name}-error`" class="radio-group__error">{{ error }}</p>
  </fieldset>
</template>

<style scoped>
.radio-group {
  min-width: 0;
  margin: 0;
  padding: 0;
  border: 0;
}
.radio-group__legend {
  margin: 0 0 0.3rem;
  padding: 0;
  font-size: 14px;
  font-weight: 600;
  color: var(--av-ink);
}
.radio-group__options {
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem 1.25rem;
}
.radio-group__option {
  display: inline-flex;
  align-items: center;
  gap: 0.45rem;
  min-height: 32px;
  color: var(--av-ink);
  cursor: pointer;
}
.radio-group__option input {
  width: 18px;
  height: 18px;
  margin: 0;
  accent-color: var(--av-accent);
}
.radio-group__error {
  margin: 0.3rem 0 0;
  font-size: 13px;
  font-weight: 600;
  color: var(--av-danger);
}
</style>
