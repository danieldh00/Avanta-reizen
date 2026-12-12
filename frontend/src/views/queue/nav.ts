import type { DomainNav } from '@/permissions';

export const nav: DomainNav = {
  group: 'Beheer',
  order: 92,
  items: [{ label: 'Wachtrij', to: '/app/beheer/wachtrij', icon: 'mail', permission: 'systeem' }],
};
