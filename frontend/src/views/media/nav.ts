import type { DomainNav } from '@/permissions';

export const nav: DomainNav = {
  group: 'Website',
  order: 60,
  items: [{ label: 'Fotobibliotheek', to: '/app/fotobibliotheek', icon: 'image', permission: 'media' }],
};
