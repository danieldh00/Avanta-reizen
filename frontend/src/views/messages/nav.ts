import type { DomainNav } from '@/permissions';

export const nav: DomainNav = {
  group: 'Boekingen',
  order: 15,
  items: [{ label: 'Berichten', to: '/app/berichten', icon: 'mail', permission: 'berichten' }],
};
