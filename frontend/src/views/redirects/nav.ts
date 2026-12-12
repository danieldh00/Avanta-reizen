import type { DomainNav } from '@/permissions';

export const nav: DomainNav = {
  group: 'Website',
  order: 63,
  items: [{ label: 'Doorverwijzingen', to: '/app/doorverwijzingen', icon: 'forward', permission: 'content' }],
};
