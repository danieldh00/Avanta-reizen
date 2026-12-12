import type { DomainNav } from '@/permissions';

export const nav: DomainNav = {
  group: 'Beheer',
  order: 93,
  items: [
    { label: 'Systeem', to: '/app/beheer/systeem', icon: 'information', permission: 'systeem' },
    { label: 'Logboek', to: '/app/beheer/logboek', icon: 'list', permission: 'systeem' },
  ],
};
