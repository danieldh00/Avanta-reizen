import type { DomainNav } from '@/permissions';

export const nav: DomainNav = {
  group: 'Reizen',
  order: 20,
  items: [
    { label: 'Reizen', to: '/app/reizen', icon: 'calendar', permission: 'reizen' },
    { label: 'Reistypes en landen', to: '/app/reistypes-en-landen', icon: 'label', permission: 'reizen' },
  ],
};
