import type { RouteRecordRaw } from 'vue-router';

// Small CMS parts (right `content`): a list on the left, an open item (or "nieuw") in the side panel. The paths are
// the same as in the current CRM.
const content = (title: string) => ({ permission: 'content' as const, title });

export const routes: RouteRecordRaw[] = [
  {
    path: 'faq/categorieen/:id?',
    name: 'faq-categories',
    component: () => import('./FaqCategoriesView.vue'),
    meta: content('FAQ-categorieën'),
  },
  { path: 'faq/:id?', name: 'faq', component: () => import('./FaqView.vue'), meta: content('Veelgestelde vragen') },
  { path: 'menus/:id?', name: 'menus', component: () => import('./MenusView.vue'), meta: content("Menu's") },
  {
    path: 'lijstpaginas/:key?',
    name: 'list-headers',
    component: () => import('./ListHeadersView.vue'),
    meta: content("Lijstpagina's"),
  },
  {
    path: 'blog/categorieen-en-tags/:id?',
    name: 'post-terms',
    component: () => import('./PostTermsView.vue'),
    meta: content('Blogcategorieën en tags'),
  },
];
