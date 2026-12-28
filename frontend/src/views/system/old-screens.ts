/**
 * Screens of Beheer that only the old app has. They are plain links (no route of the SPA): the web server sends these
 * paths to the old app, which has its own login.
 */
export const OLD_SCREENS: readonly { path: string; label: string; purpose: string }[] = [
  {
    path: '/app/beheer/updates/',
    label: 'Updates',
    purpose: 'Nieuwe versie installeren en de laatste update bekijken.',
  },
  { path: '/app/beheer/back-ups/', label: 'Back-ups', purpose: 'Back-ups van de oude app maken en downloaden.' },
  { path: '/app/beheer/google-drive/', label: 'Google Drive', purpose: 'Kopie van die back-ups buiten de server.' },
  { path: '/app/beheer/hersteltest/', label: 'Hersteltest', purpose: 'Uitslag van de hersteltest van de oude app.' },
];
