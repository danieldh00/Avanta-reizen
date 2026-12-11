<script setup lang="ts">
import { computed, useId } from 'vue';

// Label, help text and error message around one input, with the aria links between them. The input itself comes
// through the slot, which receives the id, the describedby list and whether the field is invalid.
const { label, help, error } = defineProps<{
  label: string;
  help?: string | undefined;
  error?: string | undefined;
  required?: boolean;
  hideLabel?: boolean;
}>();

const id = useId();
const helpId = `${id}-help`;
const errorId = `${id}-error`;
const describedBy = computed(
  () => [error ? errorId : null, help ? helpId : null].filter(Boolean).join(' ') || undefined,
);
</script>

<template>
  <div class="form-field">
    <label class="form-field__label" :class="{ 'visually-hidden': hideLabel }" :for="id">
      {{ label }}<span v-if="required" class="form-field__required" aria-hidden="true"> *</span>
    </label>
    <slot :id="id" :described-by="describedBy" :invalid="Boolean(error)" />
    <p v-if="error" :id="errorId" class="form-field__error">{{ error }}</p>
    <p v-if="help" :id="helpId" class="form-field__help">{{ help }}</p>
  </div>
</template>

<style scoped>
.form-field {
  min-width: 0;
}
.form-field__label {
  display: block;
  margin: 0 0 0.3rem;
  font-size: 14px;
  font-weight: 600;
  color: var(--av-ink);
}
.form-field__required {
  color: var(--av-accent);
}
.form-field__help,
.form-field__error {
  margin: 0.3rem 0 0;
  font-size: 13px;
}
.form-field__help {
  color: var(--av-muted);
}
.form-field__error {
  color: var(--av-danger);
  font-weight: 600;
}
</style>
