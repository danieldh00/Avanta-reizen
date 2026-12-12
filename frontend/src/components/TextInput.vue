<script setup lang="ts">
import FormField from './FormField.vue';

// One-line text input with label, help and error (from useSubmit().fieldError).
const model = defineModel<string>({ default: '' });

const { type = 'text' } = defineProps<{
  label: string;
  type?: 'text' | 'email' | 'tel' | 'search' | 'password' | 'url';
  help?: string | undefined;
  error?: string | undefined;
  required?: boolean;
  disabled?: boolean;
  autocomplete?: string;
  placeholder?: string;
  maxlength?: number | undefined;
  /** Keyboard on phones, e.g. `numeric` for a code of digits. */
  inputmode?: 'text' | 'numeric';
}>();
</script>

<template>
  <FormField :label="label" :help="help" :error="error" :required="required">
    <template #default="field">
      <input
        :id="field.id"
        v-model="model"
        class="av-input"
        :type="type"
        :required="required"
        :disabled="disabled"
        :autocomplete="autocomplete"
        :placeholder="placeholder"
        :maxlength="maxlength"
        :inputmode="inputmode"
        :aria-invalid="field.invalid || undefined"
        :aria-describedby="field.describedBy"
      />
    </template>
  </FormField>
</template>
