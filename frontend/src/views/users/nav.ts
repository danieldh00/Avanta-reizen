import type { DomainNav } from '@/permissions';

export const nav: DomainNav = {
  group: 'Beheer',
  order: 90,
  items: [{ label: 'Gebruikers', to: '/app/gebruikers', icon: 'users', permission: 'gebruikers' }],
};
