import { describe, expect, it } from 'vitest';
import { collectNav, collectRoutes, domainNav, domainRoutes } from '../domains';

const empty = { template: '<div />' };

describe('domain routes and menu parts', () => {
  it('collects the routes of all domains in file order', () => {
    const routes = collectRoutes({
      '../views/trips/routes.ts': { routes: [{ path: 'reizen', component: empty }] },
      '../views/content/routes.ts': {
        routes: [
          { path: 'paginas', component: empty },
          { path: 'faq', component: empty },
        ],
      },
    });
    expect(routes.map((route) => route.path)).toEqual(['paginas', 'faq', 'reizen']);
  });

  it('collects the menu parts of all domains in file order', () => {
    const parts = collectNav({
      '../views/trips/nav.ts': { nav: { group: 'Reisaanbod', order: 10, items: [] } },
      '../views/content/nav.ts': { nav: { group: 'Inhoud', order: 30, items: [] } },
    });
    expect(parts.map((part) => part.group)).toEqual(['Inhoud', 'Reisaanbod']);
  });

  it('loads the files under src/views as arrays', () => {
    expect(Array.isArray(domainRoutes)).toBe(true);
    expect(Array.isArray(domainNav)).toBe(true);
  });
});
