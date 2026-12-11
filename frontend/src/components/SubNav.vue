<script setup lang="ts">
import { RouterLink } from 'vue-router';
import type { SubNavGroup } from './types';

// Second-level menu inside a screen, for example the groups and sections of Instellingen. On wide screens it stands
// left of the content; below 1024px it lies above it. The active link gets aria-current="page".
defineProps<{ label: string; groups: readonly SubNavGroup[] }>();
</script>

<template>
  <nav class="sub-nav" :aria-label="label">
    <div v-for="group in groups" :key="group.title" class="sub-nav__group">
      <p class="sub-nav__title">{{ group.title }}</p>
      <ul class="sub-nav__list">
        <li v-for="item in group.items" :key="item.to">
          <RouterLink :to="item.to" class="sub-nav__link" exact-active-class="sub-nav__link--active">
            {{ item.label }}
          </RouterLink>
        </li>
      </ul>
    </div>
  </nav>
</template>

<style scoped>
.sub-nav {
  display: flex;
  flex-direction: column;
  gap: 1rem;
  min-width: 0;
}
.sub-nav__title {
  margin: 0 0 0.3rem;
  font-size: 12px;
  font-weight: 700;
  letter-spacing: 0.04em;
  text-transform: uppercase;
  color: var(--av-muted);
}
.sub-nav__list {
  margin: 0;
  padding: 0;
  list-style: none;
}
.sub-nav__link {
  display: block;
  padding: 0.45rem 0.6rem;
  border-radius: var(--av-radius);
  color: var(--av-ink);
  font-size: 14px;
  text-decoration: none;
}
.sub-nav__link:hover {
  background: var(--av-accent-soft);
}
.sub-nav__link:focus-visible {
  outline: 2px solid var(--av-accent);
  outline-offset: 1px;
}
.sub-nav__link--active {
  font-weight: 600;
  background: var(--av-accent-soft);
  box-shadow: inset 3px 0 0 var(--av-accent);
}
</style>
