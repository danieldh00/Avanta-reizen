import type { DomainNav } from '@/permissions';

export const nav: DomainNav = {
  group: 'Website',
  order: 40,
  items: [
    { label: 'Veelgestelde vragen', to: '/app/faq', icon: 'information', permission: 'content' },
    { label: "Menu's", to: '/app/menus', icon: 'menu', permission: 'content' },
    { label: "Lijstpagina's", to: '/app/lijstpaginas', icon: 'list', permission: 'content' },
    { label: 'Blogcategorieën en tags', to: '/app/blog/categorieen-en-tags', icon: 'label', permission: 'content' },
  ],
};
