import type { NavigationGuard, RouteRecordRaw } from 'vue-router';
import { ensureTraveller } from './session';

/**
 * The screens of the traveller account under /account, in the look of the site (TravellerLayout), apart from the CRM:
 * they are public for the CRM guard and check their own session. Private screens go to the login screen without a
 * session (and back to the page afterwards); the login and register screens go to Mijn reizen when someone is logged in already.
 */
const privateScreen = { traveller: 'private' } as const;
const guestScreen = { traveller: 'guest' } as const;

/** Runs on every screen: a parent guard would not run when moving from one screen to another within /account. */
const travellerGuard: NavigationGuard = async (to) => {
  const traveller = await ensureTraveller();
  const kind = to.meta.traveller;
  if (kind === 'private' && traveller === null) return { name: 'traveller-login', query: { terug: to.fullPath } };
  if (kind === 'guest' && traveller !== null) return { name: 'traveller-trips' };
  return true;
};

export const travellerRoutes: RouteRecordRaw[] = [
  {
    path: '/account',
    component: () => import('./TravellerLayout.vue'),
    meta: { public: true },
    children: [
      { path: '', redirect: { name: 'traveller-trips' } },
      {
        path: 'inloggen',
        name: 'traveller-login',
        component: () => import('./TravellerLoginView.vue'),
        meta: { public: true, title: 'Inloggen', ...guestScreen },
        beforeEnter: travellerGuard,
      },
      {
        path: 'registreren',
        name: 'traveller-register',
        component: () => import('./TravellerRegisterView.vue'),
        meta: { public: true, title: 'Account maken', ...guestScreen },
        beforeEnter: travellerGuard,
      },
      {
        path: 'bevestigen',
        name: 'traveller-confirm',
        component: () => import('./TravellerConfirmView.vue'),
        meta: { public: true, title: 'Account bevestigen' },
        beforeEnter: travellerGuard,
      },
      {
        path: 'wachtwoord-vergeten',
        name: 'traveller-forgot',
        component: () => import('./TravellerForgotView.vue'),
        meta: { public: true, title: 'Wachtwoord vergeten', ...guestScreen },
        beforeEnter: travellerGuard,
      },
      {
        path: 'wachtwoord-herstellen',
        name: 'traveller-reset',
        component: () => import('./TravellerResetView.vue'),
        meta: { public: true, title: 'Nieuw wachtwoord' },
        beforeEnter: travellerGuard,
      },
      {
        path: 'reizen',
        name: 'traveller-trips',
        component: () => import('./TravellerTripsView.vue'),
        meta: { public: true, title: 'Mijn reizen', ...privateScreen },
        beforeEnter: travellerGuard,
      },
      {
        path: 'gegevens',
        name: 'traveller-data',
        component: () => import('./TravellerDataView.vue'),
        meta: { public: true, title: 'Mijn gegevens', ...privateScreen },
        beforeEnter: travellerGuard,
      },
    ],
  },
];
