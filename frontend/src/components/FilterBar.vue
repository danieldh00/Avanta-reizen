<script setup lang="ts">
import { ref, useId } from 'vue';
import AppIcon from './AppIcon.vue';

// Search and filters above a list. The default slot holds FilterChips; slot "more" holds extra filters (SelectInput).
// When `collapsed` (side panel open, or a small screen) the extra filters move behind a "Filters" button.
const search = defineModel<string>('search', { default: '' });

const { searchLabel = 'Zoeken' } = defineProps<{
  searchLabel?: string;
  collapsed?: boolean;
  /** Number of active extra filters, shown on the Filters button. */
  activeCount?: number;
}>();

const searchId = useId();
const moreId = useId();
const moreOpen = ref(false);
</script>

<template>
  <div class="filter-bar" :class="{ 'filter-bar--collapsed': collapsed }">
    <div class="filter-bar__search">
      <label :for="searchId" class="visually-hidden">{{ searchLabel }}</label>
      <AppIcon name="search" />
      <input
        :id="searchId"
        v-model="search"
        class="av-input filter-bar__input"
        type="search"
        :placeholder="searchLabel"
      />
    </div>
    <button
      v-if="$slots.more"
      class="filter-bar__toggle"
      type="button"
      :aria-expanded="moreOpen"
      :aria-controls="moreId"
      @click="moreOpen = !moreOpen"
    >
      <AppIcon name="filter" />Filters<template v-if="activeCount"> ({{ activeCount }})</template>
    </button>
    <div v-if="$slots.default" class="filter-bar__chips"><slot /></div>
    <div v-if="$slots.more" :id="moreId" class="filter-bar__more" :class="{ 'filter-bar__more--open': moreOpen }">
      <slot name="more" />
    </div>
  </div>
</template>

<style scoped>
.filter-bar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.5rem 0.75rem;
  margin: 0 0 1rem;
  padding: 0.6rem 0.75rem;
  border: 1px solid var(--av-line);
  border-radius: var(--av-radius-large);
  background: var(--av-surface);
}
.filter-bar__search {
  position: relative;
  flex: 1 1 14rem;
  max-width: 22rem;
}
.filter-bar__search > .app-icon {
  position: absolute;
  top: 11px;
  left: 10px;
  color: var(--av-muted);
}
.filter-bar__input {
  min-height: 40px;
  padding-left: 32px;
}
.filter-bar__more {
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem;
  margin-left: auto;
}
.filter-bar__toggle {
  display: none;
  align-items: center;
  gap: 0.4rem;
  min-height: 40px;
  padding: 0.5rem 0.9rem;
  border: 0;
  border-radius: var(--av-radius);
  background: var(--av-surface);
  color: var(--av-ink);
  box-shadow: inset 0 0 0 1px var(--av-line-strong);
  font: 600 14px var(--av-font);
  cursor: pointer;
}
.filter-bar--collapsed .filter-bar__toggle {
  display: inline-flex;
}
.filter-bar--collapsed .filter-bar__more {
  display: none;
  flex-basis: 100%;
  margin-left: 0;
}
.filter-bar--collapsed .filter-bar__more--open {
  display: flex;
}
@media (max-width: 719px) {
  .filter-bar {
    padding: 0.5rem;
  }
  .filter-bar__search {
    flex: 1 1 10rem;
    max-width: none;
  }
  .filter-bar__toggle {
    display: inline-flex;
  }
  .filter-bar__chips {
    order: 2;
    width: 100%;
    min-width: 0;
  }
  .filter-bar__more {
    display: none;
    flex-basis: 100%;
    margin-left: 0;
  }
  .filter-bar__more--open {
    display: flex;
    order: 3;
  }
}
</style>
