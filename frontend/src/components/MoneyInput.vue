<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { formatAmount, parseEuroToCents } from './format';
import FormField from './FormField.vue';

// Amount in euros on screen, cents (integer) in the model (ADR 0005). The text is parsed when the field loses focus;
// input that is not an amount shows a message and sets `invalid` (v-model:invalid), so the form can block saving:
// the model then still holds the previous amount, which must not be saved silently.
const model = defineModel<number | null>({ default: null });
const invalid = defineModel<boolean>('invalid', { default: false });

const { error } = defineProps<{
  label: string;
  help?: string | undefined;
  error?: string | undefined;
  required?: boolean;
}>();

const text = ref(model.value === null ? '' : formatAmount(model.value));
const localError = ref<string | undefined>(undefined);
const shownError = computed(() => localError.value ?? error);

watch(model, (cents) => {
  if (cents === parseEuroToCents(text.value)) return;
  text.value = cents === null ? '' : formatAmount(cents);
  localError.value = undefined;
  invalid.value = false;
});

// The typed text disappears with the field (for example on a tab switch), so the flag must not outlive it.
onBeforeUnmount(() => {
  invalid.value = false;
});

function commit(): void {
  const cents = parseEuroToCents(text.value);
  if (Number.isNaN(cents)) {
    localError.value = 'Vul een bedrag in, bijvoorbeeld 1.245,00';
    invalid.value = true;
    return;
  }
  localError.value = undefined;
  invalid.value = false;
  model.value = cents;
  text.value = cents === null ? '' : formatAmount(cents);
}
</script>

<template>
  <FormField :label="label" :help="help" :error="shownError" :required="required">
    <template #default="field">
      <div class="money-input" :class="{ 'money-input--invalid': field.invalid }">
        <span class="money-input__sign" aria-hidden="true">€</span>
        <input
          :id="field.id"
          v-model="text"
          class="money-input__field"
          type="text"
          inputmode="decimal"
          :required="required"
          :aria-invalid="field.invalid || undefined"
          :aria-describedby="field.describedBy"
          @blur="commit"
          @keydown.enter="commit"
        />
      </div>
    </template>
  </FormField>
</template>

<style scoped>
.money-input {
  display: flex;
  min-height: 40px;
  overflow: hidden;
  border: 1px solid var(--av-line-strong);
  border-radius: var(--av-radius);
  background: var(--av-surface);
}
.money-input:focus-within {
  outline: 2px solid var(--av-accent);
  outline-offset: 2px;
}
.money-input--invalid {
  border-color: #b4412f;
  box-shadow: 0 0 0 1px #b4412f;
}
.money-input__sign {
  display: grid;
  place-items: center;
  padding: 0 0.7rem;
  background: var(--av-ground);
  border-right: 1px solid var(--av-line-strong);
  color: var(--av-muted);
  font-weight: 600;
}
.money-input__field {
  flex: 1;
  min-width: 0;
  padding: 0.45rem 0.7rem;
  border: 0;
  font: inherit;
  color: var(--av-ink);
  font-variant-numeric: tabular-nums;
  outline: none;
}
@media (max-width: 719px) {
  .money-input {
    min-height: 44px;
  }
  .money-input__field {
    font-size: 16px;
  }
}
</style>
