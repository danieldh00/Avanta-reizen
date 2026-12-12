import type { DomainNav } from '@/permissions';

export const nav: DomainNav = {
  group: 'Website',
  order: 62,
  items: [{ label: 'Blog', to: '/app/blog', icon: 'clipboard', permission: 'content' }],
};
