import type { DomainNav } from '@/permissions';

export const nav: DomainNav = {
  group: 'Boekingen',
  order: 20,
  items: [{ label: 'Betalingen', to: '/app/betalingen', icon: 'euro', permission: 'betalingen' }],
};
