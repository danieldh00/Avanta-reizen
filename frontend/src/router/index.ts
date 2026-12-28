import { createRouter, createWebHistory, type RouteRecordRaw } from 'vue-router';
import { clearSession } from '@/session';
import { onUnauthorized } from '@/api/http';
import { showToast } from '@/components/toast';
import { hasUnsaved, unsavedGuard } from '@/composables/useUnsavedChanges';
import { handleUncaughtError } from '@/error-reporting';
import { ApiError } from '@/api/errors';
import { askLogin, loginQuestion, resetLogin } from '@/relogin';
import { firstNavigationFailed } from './navigation-failure';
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
      { path: ':unknown(.*)*', name: 'app-not-found', component: () => import('@/views/NotFoundView.vue') },
    ],
  },
  {
    path: '/geen-toegang',
    name: NO_ACCESS_ROUTE,
    component: () => import('@/views/NoAccessView.vue'),
  },
  ...travellerRoutes,
  ...(import.meta.env.DEV ? devRoutes : []),
  {
    path: '/:unknown(.*)*',
    name: 'not-found',
    component: () => import('@/views/NotFoundView.vue'),
    meta: { public: true },
  },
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

// A 401 on any request. With work on the screen (something typed, or the request itself saves it) the login comes on top
// of it and the request is sent again. Otherwise: forget the session, go to the login screen, then back to where the
// user was.
onUnauthorized((changesData) => {
  const current = router.currentRoute.value;
  const inCrm = current.matched[0]?.path === '/app';
  // While the question is open every request waits for its answer: leaving now would take the dialog away.
  if (inCrm && (changesData || hasUnsaved() || loginQuestion.value)) return askLogin(changesData);
  resetLogin();
  clearSession();
  if (current.name !== LOGIN_ROUTE) void router.push({ name: LOGIN_ROUTE, query: { terug: current.fullPath } });
  return Promise.resolve(false);
});

// A navigation failed. The code of a screen is gone after an update (a file of an older release): let the service worker
// store the current shell, then load the page again, so it comes with the files of the new release; once per path per
// minute. Anything else, or a second failure: full screen when there is no screen yet, otherwise a message.
router.onError((error: unknown, to) => {
  const reloading =
    isChunkLoadError(error) &&
    reloadForNewRelease(to.fullPath, Date.now(), window.sessionStorage, (path) => {
      void refreshShell(navigator.serviceWorker).then(() => {
        window.location.assign(path);
      });
    });
  if (reloading) return;
  if (error instanceof ApiError) {
    if (!firstNavigationFailed(router, error, to.fullPath)) showToast(error.message, 'error');
    return;
  }
  firstNavigationFailed(router, error, to.fullPath);
  handleUncaughtError(error, 'promise', router);
});
