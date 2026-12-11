import type { RouteRecordRaw } from 'vue-router';

// Beheer > Instellingen. Without group and section the screen opens the first section it may show.
export const routes: RouteRecordRaw[] = [
  {
    path: 'beheer/instellingen/:group?/:section?',
    name: 'settings',
    component: () => import('./SettingsView.vue'),
    meta: { permission: 'systeem', title: 'Instellingen' },
  },
];
