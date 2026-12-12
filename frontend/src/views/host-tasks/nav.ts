import type { DomainNav } from '@/permissions';

export const nav: DomainNav = {
  group: 'Beheer',
  order: 93,
  items: [{ label: 'Servertaken', to: '/app/beheer/servertaken', icon: 'clipboard', permission: 'systeem' }],
};
