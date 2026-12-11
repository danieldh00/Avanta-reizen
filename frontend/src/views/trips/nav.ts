import type { DomainNav } from '@/permissions';

export const nav: DomainNav = {
  group: 'Reizen',
  order: 20,
  items: [{ label: 'Reistypes en landen', to: '/app/reistypes-en-landen', icon: 'label', permission: 'reizen' }],
};
