import type { DomainNav } from '@/permissions';

export const nav: DomainNav = {
  group: 'Boekingen',
  order: 30,
  items: [
    { label: 'Deelnemerslijsten', to: '/app/deelnemerslijsten', icon: 'download', permission: 'export.deelnemers' },
  ],
};
