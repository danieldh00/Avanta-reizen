import type { DomainNav } from '@/permissions';

export const nav: DomainNav = {
  group: 'Beheer',
  order: 92,
  items: [{ label: 'Livegang-controle', to: '/app/beheer/livegang', icon: 'check', permission: 'systeem' }],
};
