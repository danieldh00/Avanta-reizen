import type { DomainNav } from '@/permissions';

export const nav: DomainNav = {
  group: 'Beheer',
  order: 91,
  items: [{ label: 'Auditlog', to: '/app/auditlog', icon: 'list', permission: 'gebruikers' }],
};
