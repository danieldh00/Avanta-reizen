import type { RouteRecordRaw } from 'vue-router';

// Deelnemerslijsten: an Excel file per departure; a trip leader only sees their own departures.
export const routes: RouteRecordRaw[] = [
  {
    path: 'deelnemerslijsten',
    name: 'participant-lists',
    component: () => import('./ParticipantListsView.vue'),
    meta: { permission: 'export.deelnemers', title: 'Deelnemerslijsten' },
  },
];
