<script setup lang="ts">
import { ref } from 'vue';
import FormField from './FormField.vue';

// File choice with label, help and error. Emits the chosen files and empties the input, so the same file can be
// chosen again after a failed upload. `accept` limits the dialog; the server still checks the content.
defineProps<{
  label: string;
  accept?: string;
  multiple?: boolean;
  help?: string | undefined;
  error?: string | undefined;
  disabled?: boolean;
}>();

const emit = defineEmits<{ select: [files: File[]] }>();

const input = ref<HTMLInputElement | null>(null);

function choose(): void {
  const element = input.value;
  if (!element?.files || element.files.length === 0) return;
  emit('select', Array.from(element.files));
  element.value = '';
}
</script>

<template>
  <FormField :label="label" :help="help" :error="error">
    <template #default="field">
      <input
        :id="field.id"
        ref="input"
        class="av-input file-input"
        type="file"
        :accept="accept"
        :multiple="multiple"
        :disabled="disabled"
        :aria-invalid="field.invalid || undefined"
        :aria-describedby="field.describedBy"
        @change="choose"
      />
    </template>
  </FormField>
</template>

<style scoped>
.file-input {
  padding: 0.45rem;
  cursor: pointer;
}
.file-input::file-selector-button {
  margin-right: 0.75rem;
  padding: 0.35rem 0.8rem;
  border: 1px solid var(--av-line-strong);
  border-radius: var(--av-radius);
  background: var(--av-surface-alt);
  color: var(--av-ink);
  font: inherit;
  font-weight: 600;
  cursor: pointer;
}
</style>
