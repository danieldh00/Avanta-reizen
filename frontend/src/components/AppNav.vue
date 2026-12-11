<script setup lang="ts">
import { RouterLink } from 'vue-router';
import AppIcon from './AppIcon.vue';
import logo from './styles/logo-light.png';
import type { NavGroup, NavItem } from './navigation';

// Dark main menu on the left. Wide screens: fixed, can shrink to an icon bar (`compact`). Below 720px: a drawer that
// AppShell opens with the menu button. Links come from the route table filtered by permissions (frontend only hides).
defineProps<{ groups: readonly NavGroup[]; footer: readonly NavItem[]; compact: boolean; open: boolean }>();

const emit = defineEmits<{ 'toggle-compact': []; close: [] }>();
</script>

<template>
  <nav
    id="app-nav"
    class="app-nav"
    :class="{ 'app-nav--compact': compact, 'app-nav--open': open }"
    aria-label="Hoofdmenu"
  >
    <div class="app-nav__head">
      <img :src="logo" alt="Avanta reizen" width="68" height="40" />
      <span class="app-nav__label app-nav__app">CRM</span>
      <button class="app-nav__close" type="button" @click="emit('close')">
        <AppIcon name="close" /><span class="visually-hidden">Menu sluiten</span>
      </button>
    </div>
    <template v-for="(group, index) in groups" :key="group.title ?? index">
      <p v-if="group.title" class="app-nav__group">
        <span class="app-nav__label">{{ group.title }}</span>
      </p>
      <RouterLink v-for="item in group.items" :key="item.label" class="app-nav__item" :to="item.to" :title="item.label">
        <AppIcon :name="item.icon" />
        <span class="app-nav__label">{{ item.label }}</span>
        <span v-if="item.count" class="app-nav__count">
          <span aria-hidden="true">{{ item.count > 99 ? '99+' : item.count }}</span>
          <span class="visually-hidden">, {{ item.count }} nieuw</span>
        </span>
      </RouterLink>
    </template>
    <div class="app-nav__spacer"></div>
    <div class="app-nav__footer">
      <RouterLink v-for="item in footer" :key="item.label" class="app-nav__item" :to="item.to" :title="item.label">
        <AppIcon :name="item.icon" /><span class="app-nav__label">{{ item.label }}</span>
      </RouterLink>
      <button
        class="app-nav__item app-nav__collapse"
        type="button"
        :aria-pressed="compact"
        @click="emit('toggle-compact')"
      >
        <AppIcon name="back" /><span class="app-nav__label">Inklappen</span>
      </button>
    </div>
  </nav>
</template>

<style scoped src="./app-nav.css"></style>
