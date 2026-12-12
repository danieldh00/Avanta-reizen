import type { RouteRecordRaw } from 'vue-router';

// Blog: the list of posts on the left, an open post (or "nieuw") in the side panel. Only ids or "nieuw" after /blog/,
// so /app/blog/categorieen-en-tags stays free for the categories and tags.
export const routes: RouteRecordRaw[] = [
  {
    path: 'blog/:id([0-9a-f-]{36}|nieuw)?',
    name: 'posts',
    component: () => import('./PostsView.vue'),
    meta: { permission: 'content', title: 'Blog' },
  },
];
