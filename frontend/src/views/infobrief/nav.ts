import type { DomainNav } from '@/permissions';

export const nav: DomainNav = {
  group: 'Boekingen',
  order: 40,
  items: [{ label: 'Infobrief', to: '/app/infobrief', icon: 'mail', permission: 'infobrief' }],
};
