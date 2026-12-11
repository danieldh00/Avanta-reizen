import type { DomainNav } from '@/permissions';

export const nav: DomainNav = {
  group: 'Beheer',
  order: 90,
  items: [{ label: 'Instellingen', to: '/app/beheer/instellingen', icon: 'settings', permission: 'systeem' }],
};
