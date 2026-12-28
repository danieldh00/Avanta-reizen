<script setup lang="ts">
import { computed, ref } from 'vue';
import AppIcon from './AppIcon.vue';
import FormField from './FormField.vue';
import type { SelectOption } from './types';

// Several choices from a long list (countries on a photo, categories of a trip). The chosen ones stand on top as
// chips with a remove button; under them a search field filters a short list of checkboxes. The model holds the
// values in the order they were chosen.
const model = defineModel<string[]>({ default: () => [] });

const {
  options,
  max,
  shown = 30,
} = defineProps<{
  label: string;
  options: readonly SelectOption[];
  help?: string | undefined;
  error?: string | undefined;
  placeholder?: string;
  /** The most values that can be chosen; further boxes are disabled. */
  max?: number | undefined;
  /** The most matches shown under the search field at once. */
  shown?: number;
}>();

const search = ref('');
const labels = computed(() => new Map(options.map((option) => [option.value, option.label])));
const chosen = computed(() => new Set(model.value));
const full = computed(() => max !== undefined && model.value.length >= max);
const found = computed(() => {
  const needle = search.value.trim().toLocaleLowerCase('nl');
  if (needle === '') return options;
  return options.filter((option) => option.label.toLocaleLowerCase('nl').includes(needle));
});
const matches = computed(() => found.value.slice(0, shown));
const hidden = computed(() => found.value.length - matches.value.length);

/** Enter in the search field chooses the first match that is not chosen yet; it never sends the form around it. */
function chooseFirst(): void {
  const first =
    search.value.trim() === '' ? undefined : matches.value.find((option) => !chosen.value.has(option.value));
  if (first === undefined || full.value) return;
  toggle(first.value, true);
  search.value = '';
}

/** Switch one value on or off. */
function toggle(value: string, on: boolean): void {
  if (on && !chosen.value.has(value) && !full.value) model.value = [...model.value, value];
  if (!on) model.value = model.value.filter((current) => current !== value);
}
</script>

<template>
  <FormField :label="label" :help="help" :error="error">
    <template #default="field">
      <div class="multi-select">
        <ul v-if="model.length > 0" class="multi-select__chosen" aria-label="Gekozen">
          <li v-for="value in model" :key="value" class="multi-select__chip">
            {{ labels.get(value) ?? value }}
            <button
              type="button"
              class="multi-select__remove"
              :aria-label="`${labels.get(value) ?? value} weghalen`"
              @click="toggle(value, false)"
            >
              <AppIcon name="close" :size="14" />
            </button>
          </li>
        </ul>
        <input
          :id="field.id"
          v-model="search"
          type="search"
          class="av-input"
          autocomplete="off"
          :placeholder="placeholder ?? 'Zoeken…'"
          :aria-invalid="field.invalid || undefined"
          :aria-describedby="field.describedBy"
          @keydown.enter.prevent="chooseFirst"
        />
        <ul class="multi-select__options" :aria-label="`Keuzes voor ${label}`">
          <li v-for="option in matches" :key="option.value">
            <label class="multi-select__option">
              <input
                type="checkbox"
                :checked="chosen.has(option.value)"
                :disabled="full && !chosen.has(option.value)"
                @change="toggle(option.value, !chosen.has(option.value))"
              />
              <span>{{ option.label }}</span>
            </label>
          </li>
          <li v-if="matches.length === 0" class="multi-select__note">Niets gevonden.</li>
          <li v-else-if="hidden > 0" class="multi-select__note">Nog {{ hidden }} meer; zoek verder.</li>
        </ul>
      </div>
    </template>
  </FormField>
</template>

<style scoped>
.multi-select {
  display: grid;
  gap: 0.5rem;
}
.multi-select__chosen {
  display: flex;
  flex-wrap: wrap;
  gap: 0.4rem;
  margin: 0;
  padding: 0;
  list-style: none;
}
.multi-select__chip {
  display: inline-flex;
  align-items: center;
  gap: 0.25rem;
  min-height: 30px;
  padding: 0.1rem 0.25rem 0.1rem 0.7rem;
  border-radius: 999px;
  background: var(--av-accent);
  color: #fff;
  font-size: 14px;
  font-weight: 600;
}
.multi-select__remove {
  display: inline-grid;
  place-items: center;
  width: 24px;
  height: 24px;
  border: 0;
  border-radius: 50%;
  background: transparent;
  color: inherit;
  cursor: pointer;
}
.multi-select__remove:hover,
.multi-select__remove:focus-visible {
  background: rgb(255 255 255 / 25%);
}
.multi-select__options {
  max-height: 220px;
  margin: 0;
  padding: 0.25rem 0;
  overflow-y: auto;
  border: 1px solid var(--av-line);
  border-radius: var(--av-radius);
  list-style: none;
}
.multi-select__option {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  min-height: 36px;
  padding: 0 0.75rem;
  color: var(--av-ink);
  cursor: pointer;
}
.multi-select__option:hover {
  background: var(--av-surface-alt);
}
.multi-select__option input {
  flex: none;
  width: 18px;
  height: 18px;
  margin: 0;
  accent-color: var(--av-accent);
}
.multi-select__note {
  padding: 0.4rem 0.75rem;
  font-size: 13px;
  color: var(--av-muted);
}
</style>
