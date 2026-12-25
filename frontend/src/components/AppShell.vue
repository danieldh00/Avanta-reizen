<script setup lang="ts">
import { ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { COMPACT_NAV_KEY } from '@/boot-shell';
import AppHeader from './AppHeader.vue';
import AppNav from './AppNav.vue';
import ToastHost from './ToastHost.vue';
import UnsavedDialog from './UnsavedDialog.vue';
import type { Crumb, NavGroup, NavItem, ShellUser } from './navigation';

// Frame of every CRM and Beheer screen: main menu, header and the screen in the default slot (usually a SplitView).
// The compact menu choice is remembered in this browser; the phone drawer closes on navigation and on Escape.
const { footer = [] } = defineProps<{
  groups: readonly NavGroup[];
  footer?: readonly NavItem[];
  crumbs: readonly Crumb[];
  user: ShellUser;
  siteHref?: string | undefined;
}>();

const COMPACT_KEY = COMPACT_NAV_KEY;
const compact = ref(localStorage.getItem(COMPACT_KEY) === '1');
const menuOpen = ref(false);

function toggleCompact(): void {
  compact.value = !compact.value;
  localStorage.setItem(COMPACT_KEY, compact.value ? '1' : '0');
}

const route = useRoute();
watch(
  () => route.fullPath,
  () => (menuOpen.value = false),
);
</script>

<template>
  <div class="app-shell" :class="{ 'app-shell--compact': compact }" @keydown.esc="menuOpen = false">
    <a class="app-shell__skip" href="#inhoud">Naar de inhoud</a>
    <AppNav
      :groups="groups"
      :footer="footer"
      :compact="compact"
      :open="menuOpen"
      @toggle-compact="toggleCompact"
      @close="menuOpen = false"
    />
    <div v-if="menuOpen" class="app-shell__backdrop" @click="menuOpen = false"></div>
    <div class="app-shell__page">
      <AppHeader :crumbs="crumbs" :user="user" :site-href="siteHref" :menu-open="menuOpen" @open-menu="menuOpen = true">
        <template #search><slot name="search" /></template>
        <template #user-menu><slot name="user-menu" /></template>
      </AppHeader>
      <main id="inhoud" class="app-shell__main" tabindex="-1"><slot /></main>
    </div>
    <ToastHost />
    <UnsavedDialog />
  </div>
</template>

<style scoped>
.app-shell__page {
  min-height: 100vh;
  padding-left: var(--av-nav-width);
}
.app-shell--compact .app-shell__page {
  padding-left: var(--av-nav-width-compact);
}
.app-shell__main:focus {
  outline: none;
}
.app-shell__skip {
  position: absolute;
  top: 0;
  left: -9999px;
  z-index: 100;
  padding: 0.5rem 1rem;
  background: var(--av-ink);
  color: #fff;
}
.app-shell__skip:focus {
  left: 0.75rem;
}
.app-shell__backdrop {
  display: none;
}
@media (max-width: 719px) {
  .app-shell__page,
  .app-shell--compact .app-shell__page {
    padding-left: 0;
  }
  .app-shell__backdrop {
    position: fixed;
    inset: 0;
    z-index: 35;
    display: block;
    background: rgba(47, 46, 51, 0.45);
  }
}
</style>
