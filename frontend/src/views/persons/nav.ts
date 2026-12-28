import type { DomainNav } from '@/permissions';

export const nav: DomainNav = {
  group: 'Boekingen',
  order: 20,
  items: [{ label: 'Deelnemers', to: '/app/deelnemers', icon: 'users', permission: 'deelnemers', everywhere: true }],
};
