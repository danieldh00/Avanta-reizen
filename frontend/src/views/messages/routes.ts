import type { RouteRecordRaw } from 'vue-router';

// Berichten: the messages from the contact form with the selected message in the side panel (/app/berichten/<id>).
export const routes: RouteRecordRaw[] = [
  {
    path: 'berichten/:id?',
    name: 'messages',
    component: () => import('./MessagesView.vue'),
    meta: { permission: 'berichten', title: 'Berichten' },
  },
];
