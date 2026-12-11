import type { RouteRecordRaw } from 'vue-router';

// User management under the CRM shell; /app/gebruikers/:id opens the side panel (layout B), /nieuw the invite form.
export const routes: RouteRecordRaw[] = [
  {
    path: 'gebruikers/:id?',
    name: 'users',
    component: () => import('./UsersView.vue'),
    meta: { permission: 'gebruikers', title: 'Gebruikers' },
  },
];
