<script setup lang="ts">
import { computed } from 'vue';
import { RouterLink, RouterView, useRoute, useRouter } from 'vue-router';
import { logout } from '@/api/auth';
import { ApiError } from '@/api/errors';
import { AppButton, AppShell, NoticeMessage, SearchField, type Crumb } from '@/components';
import { useSubmit } from '@/composables/useSubmit';
import { confirmLeave } from '@/composables/useUnsavedChanges';
import { buildNav, visibleNav, type DomainNav } from '@/permissions';
import { domainNav } from '@/router/domains';
import { LOGIN_ROUTE } from '@/router/guard';
import { clearSession, useSession } from '@/session';
import SessionDialog from './SessionDialog.vue';

// Frame of every CRM and Beheer screen (layout route /app): the menu from the nav.ts files of the domains, filtered
// on the user's rights, a breadcrumb trail from meta.title, and the screen of the child route in the middle.
const { navParts = domainNav } = defineProps<{ navParts?: readonly DomainNav[] }>();

const OVERVIEW: DomainNav = { order: 0, items: [{ label: 'Overzicht', to: '/app', icon: 'home' }] };

const route = useRoute();
const router = useRouter();
const { user } = useSession();

const groups = computed(() => visibleNav(buildNav([OVERVIEW, ...navParts]), user.value));

const crumbs = computed<Crumb[]>(() => {
  const titled = route.matched.filter((record) => record.meta.title !== undefined && record.path !== '/app');
  const trail: Crumb[] = [{ label: 'Overzicht', to: '/app' }];
  for (const record of titled) {
    // A link needs the filled-in URL (record.path is the pattern, e.g. /app/reizen/:id); records without a name get none.
    const to = record.name === undefined ? undefined : router.resolve({ name: record.name, params: route.params }).href;
    trail.push(to === undefined ? { label: record.meta.title ?? '' } : { label: record.meta.title ?? '', to });
  }
  const last = trail.at(-1);
  if (last) delete last.to;
  return trail;
});

const shellUser = computed(() => ({ name: user.value?.name ?? '', role: user.value?.role_label ?? 'Geen rol' }));

const signOut = useSubmit(async () => {
  if (!(await confirmLeave())) return;
  try {
    await logout();
  } catch (error) {
    // The session had already ended: then logging out is done, and the data must leave the screen.
    if (!(error instanceof ApiError) || error.status !== 401) throw error;
  }
  clearSession();
  await router.push({ name: LOGIN_ROUTE });
});
</script>

<template>
  <AppShell v-if="user" :groups="groups" :crumbs="crumbs" :user="shellUser" site-href="/">
    <template #search><SearchField /></template>
    <template #user-menu>
      <NoticeMessage v-if="signOut.error.value" tone="error">{{ signOut.error.value }}</NoticeMessage>
      <RouterLink class="crm-layout__account" to="/app/account">Mijn account</RouterLink>
      <AppButton variant="outline" :busy="signOut.busy.value" @click="signOut.submit">Uitloggen</AppButton>
    </template>
    <RouterView />
    <SessionDialog :email="user.email" />
  </AppShell>
</template>

<style scoped>
.crm-layout__account {
  display: block;
  padding: 0.5rem 0;
}
</style>
