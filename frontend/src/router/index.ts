import { createRouter, createWebHistory, type RouteRecordRaw } from 'vue-router';
import { clearSession } from '@/session';
import { onUnauthorized } from '@/api/http';
import { unsavedGuard } from '@/composables/useUnsavedChanges';
import { devRoutes } from './dev-routes';
import { travellerRoutes } from '@/traveller/routes';
import { domainRoutes } from './domains';
import { authGuard, LOGIN_ROUTE, NO_ACCESS_ROUTE } from './guard';
import { guestGuard } from './guest-guard';
import { preloadRouteComponents } from './preload';
import { isChunkLoadError, refreshShell, reloadForNewRelease } from '@/service-worker';

// Routes are private by default; a public route sets meta.public (see guard.ts).
const routes: RouteRecordRaw[] = [
  {
    path: '/',
    name: 'start',
    component: () => import('@/views/StartView.vue'),
    meta: { public: true },
  },
  {
    path: '/inloggen',
    name: LOGIN_ROUTE,
    component: () => import('@/views/LoginView.vue'),
    beforeEnter: guestGuard,
    meta: { public: true },
  },
  {
    path: '/wachtwoord-instellen',
    name: 'set-password',
    component: () => import('@/views/SetPasswordView.vue'),
    meta: { public: true },
  },
  {
    path: '/betalen/:link',
    name: 'pay',
    component: () => import('@/views/pay/PayView.vue'),
    meta: { public: true },
  },
  {
    path: '/betalen/:link/klaar',
    name: 'pay-returned',
    component: () => import('@/views/pay/PayView.vue'),
    props: { returned: true },
    meta: { public: true },
  },
  {
    path: '/wachtwoord-vergeten',
    name: 'forgot-password',
    component: () => import('@/views/ForgotPasswordView.vue'),
    meta: { public: true },
  },
  {
    path: '/wachtwoord-herstellen',
    name: 'reset-password',
    component: () => import('@/views/SetPasswordView.vue'),
    props: { purpose: 'reset' },
    meta: { public: true },
  },
  {
    // CRM shell: every CRM and Beheer screen is a child, found in src/views/<domain>/routes.ts (see domains.ts).
    path: '/app',
    component: () => import('@/views/CrmLayout.vue'),
    children: [
      { path: '', name: 'overview', component: () => import('@/views/overview/OverviewView.vue') },
      // Every user's own account; no right needed.
      {
        path: 'account',
        name: 'account',
        component: () => import('@/views/MyAccountView.vue'),
        meta: { title: 'Mijn account' },
      },
      ...domainRoutes,
    ],
  },
  {
    path: '/geen-toegang',
    name: NO_ACCESS_ROUTE,
    component: () => import('@/views/NoAccessView.vue'),
  },
  ...travellerRoutes,
  ...(import.meta.env.DEV ? devRoutes : []),
];

export const router = createRouter({
  history: createWebHistory(),
  routes,
});

// Unsaved work in an open panel: ask before anything else happens.
// Then start loading the screen code, then check the session: both requests run at the same time.
router.beforeEach(unsavedGuard);
router.beforeEach(preloadRouteComponents);
router.beforeEach(authGuard);

// A 401 on any request: forget the session and go to the login screen, then back to where the user was.
onUnauthorized(() => {
  clearSession();
  const current = router.currentRoute.value;
  if (current.name !== LOGIN_ROUTE) void router.push({ name: LOGIN_ROUTE, query: { terug: current.fullPath } });
});

// The code of a screen could not be loaded (a file of an older release, gone after an update): let the service worker
// store the current shell, then load the page again, so it comes with the files of the new release. Once per path per minute; after that the error is reported as usual.
router.onError((error: unknown, to) => {
  if (!isChunkLoadError(error)) return;
  reloadForNewRelease(to.fullPath, Date.now(), window.sessionStorage, (path) => {
    void refreshShell(navigator.serviceWorker).then(() => {
      window.location.assign(path);
    });
  });
});
