<script setup lang="ts">
import { onMounted, ref, useId } from 'vue';
import AppIcon from './AppIcon.vue';

// Detail and edit panel next to a list (layout B). From 1024px it sits beside the list; below that SplitView makes it
// fill the screen and the "back" link replaces the close button. Escape closes it. Slots: badge (next to the title),
// tabs, default (content) and actions (an ActionBar).
const { backLabel = 'Terug naar de lijst' } = defineProps<{
  title: string;
  subtitle?: string | undefined;
  backLabel?: string;
}>();

const emit = defineEmits<{ close: [] }>();

const titleId = useId();
const heading = ref<HTMLHeadingElement | null>(null);

// Move focus to the title when the panel opens, so keyboard and screen-reader users land in the panel.
onMounted(() => heading.value?.focus());
</script>

<template>
  <section class="side-panel" :aria-labelledby="titleId" @keydown.esc="emit('close')">
    <header class="side-panel__head">
      <button class="side-panel__back" type="button" @click="emit('close')">
        <AppIcon name="back" />{{ backLabel }}
      </button>
      <div class="side-panel__titles">
        <h2 :id="titleId" ref="heading" class="side-panel__title" tabindex="-1">{{ title }}</h2>
        <p v-if="subtitle" class="side-panel__subtitle">{{ subtitle }}</p>
      </div>
      <slot name="badge" />
      <button class="side-panel__close" type="button" @click="emit('close')">
        <AppIcon name="close" /><span class="visually-hidden">Sluiten</span>
      </button>
    </header>
    <slot name="tabs" />
    <div class="side-panel__body"><slot /></div>
    <slot name="actions" />
  </section>
</template>

<style scoped>
.side-panel {
  display: flex;
  flex-direction: column;
  height: 100%;
  background: var(--av-surface);
}
.side-panel__head {
  display: flex;
  align-items: flex-start;
  gap: 0.75rem;
  padding: 1rem 1.25rem 0.75rem;
  border-bottom: 1px solid var(--av-line);
}
.side-panel__titles {
  flex: 1;
  min-width: 0;
}
.side-panel__title {
  font-size: 1.2rem;
  overflow-wrap: anywhere;
}
.side-panel__title:focus {
  outline: none;
}
.side-panel__subtitle {
  margin: 0.15rem 0 0;
  font-size: 14px;
  color: var(--av-muted);
}
.side-panel__close {
  display: grid;
  place-items: center;
  flex: none;
  width: 40px;
  height: 40px;
  border: 0;
  border-radius: var(--av-radius);
  background: var(--av-surface);
  color: var(--av-ink);
  box-shadow: inset 0 0 0 1px var(--av-line-strong);
  cursor: pointer;
}
.side-panel__back {
  display: none;
}
.side-panel__body {
  flex: 1;
  overflow-y: auto;
  padding: 1rem 1.25rem 1.5rem;
}
@media (max-width: 1023px) {
  .side-panel__head {
    flex-wrap: wrap;
  }
  .side-panel__close {
    display: none;
  }
  .side-panel__back {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    width: 100%;
    min-height: 40px;
    padding: 0;
    border: 0;
    background: none;
    color: var(--av-accent);
    font: 600 14px var(--av-font);
    cursor: pointer;
  }
}
@media (max-width: 719px) {
  .side-panel__head {
    padding: 0.5rem 0.75rem 0.75rem;
  }
  .side-panel__body {
    padding: 1rem 0.75rem 1.5rem;
  }
}
</style>
