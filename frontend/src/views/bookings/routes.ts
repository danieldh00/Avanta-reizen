import type { RouteRecordRaw } from 'vue-router';

// Aanmeldingen: the list with the selected booking in the side panel (/app/aanmeldingen/<id>).
export const routes: RouteRecordRaw[] = [
  {
    path: 'aanmeldingen/:id?',
    name: 'bookings',
    component: () => import('./BookingsView.vue'),
    meta: { permission: 'aanmeldingen', title: 'Aanmeldingen' },
  },
];
