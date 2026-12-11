<script setup lang="ts">
import { RouterLink } from 'vue-router';
import AppIcon from './AppIcon.vue';
import type { Crumb, ShellUser } from './navigation';

// White header bar: menu button (below 720px), breadcrumbs, link to the public site and the user menu. The user menu
// is a <details> so it works without extra state; its items (Mijn account, Uitloggen) come through the slot.
defineProps<{ crumbs: readonly Crumb[]; user: ShellUser; siteHref?: string | undefined; menuOpen: boolean }>();

const emit = defineEmits<{ 'open-menu': [] }>();

const initials = (name: string): string =>
  name
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part.charAt(0).toUpperCase())
    .join('');
</script>

<template>
  <header class="app-header">
    <button
      class="app-header__menu"
      type="button"
      aria-controls="app-nav"
      :aria-expanded="menuOpen"
      @click="emit('open-menu')"
    >
      <AppIcon name="menu" /><span class="visually-hidden">Menu openen</span>
    </button>
    <nav class="app-header__crumbs" aria-label="Kruimelpad">
      <ol>
        <li v-for="(crumb, index) in crumbs" :key="index">
          <RouterLink v-if="crumb.to" :to="crumb.to">{{ crumb.label }}</RouterLink>
          <span v-else :aria-current="index === crumbs.length - 1 ? 'page' : undefined">{{ crumb.label }}</span>
        </li>
      </ol>
    </nav>
    <slot name="search" />
    <a v-if="siteHref" class="app-header__site" :href="siteHref">Naar de site</a>
    <details class="app-header__user">
      <summary>
        <span class="app-header__avatar" aria-hidden="true">{{ initials(user.name) }}</span>
        <span class="app-header__name">{{ user.name }}</span>
        <span class="app-header__role">{{ user.role }}</span>
      </summary>
      <div class="app-header__user-menu"><slot name="user-menu" /></div>
    </details>
  </header>
</template>

<style scoped src="./app-header.css"></style>
