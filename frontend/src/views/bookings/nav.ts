import type { DomainNav } from '@/permissions';

export const nav: DomainNav = {
  group: 'Boekingen',
  order: 10,
  items: [{ label: 'Aanmeldingen', to: '/app/aanmeldingen', icon: 'clipboard', permission: 'aanmeldingen' }],
};
