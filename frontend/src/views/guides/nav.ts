import type { DomainNav } from '@/permissions';

export const nav: DomainNav = {
  group: 'Reizen',
  order: 21,
  items: [{ label: 'Reisleiders', to: '/app/reisleiders', icon: 'user', permission: 'reizen' }],
};
