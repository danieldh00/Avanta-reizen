<script setup lang="ts">
import { useId } from 'vue';

// A single yes/no choice with its text to the right; the error sits under it and is linked by aria-describedby.
const model = defineModel<boolean>({ default: false });

defineProps<{ label: string; help?: string | undefined; error?: string | undefined; required?: boolean }>();

const id = useId();
</script>

<template>
  <div class="checkbox-input">
    <label class="checkbox-input__row">
      <input
        :id="id"
        v-model="model"
        type="checkbox"
        :required="required"
        :aria-invalid="error ? true : undefined"
        :aria-describedby="error || help ? `${id}-note` : undefined"
      />
      <span>{{ label }}</span>
    </label>
    <p
      v-if="error || help"
      :id="`${id}-note`"
      class="checkbox-input__note"
      :class="{ 'checkbox-input__note--error': error }"
    >
      {{ error ?? help }}
    </p>
  </div>
</template>

<style scoped>
.checkbox-input__row {
  display: flex;
  align-items: flex-start;
  gap: 0.5rem;
  color: var(--av-ink);
  cursor: pointer;
}
.checkbox-input__row input {
  flex: none;
  width: 18px;
  height: 18px;
  margin: 0.15em 0 0;
  accent-color: var(--av-accent);
}
.checkbox-input__note {
  margin: 0.3rem 0 0 1.6rem;
  font-size: 13px;
  color: var(--av-muted);
}
.checkbox-input__note--error {
  color: var(--av-danger);
  font-weight: 600;
}
</style>
