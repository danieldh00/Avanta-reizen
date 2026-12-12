import type { DomainNav } from '@/permissions';

export const nav: DomainNav = {
  group: 'Website',
  order: 61,
  items: [{ label: "Pagina's", to: '/app/paginas', icon: 'list', permission: 'content' }],
};
