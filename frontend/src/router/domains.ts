import type { RouteRecordRaw } from 'vue-router';
import type { DomainNav } from '@/permissions';

/**
 * Screens and menu parts per domain, found by file name so a domain never touches router/index.ts or the CRM shell
 * (the frontend counterpart of DomainRoutes in the backend):
 * - `src/views/<domain>/routes.ts` exports `routes`: children of the CRM shell (`/app`), with relative paths;
 * - `src/views/<domain>/nav.ts` exports `nav`: the domain's menu items (see DomainNav).
 */
interface RoutesModule {
  routes: RouteRecordRaw[];
}
interface NavModule {
  nav: DomainNav;
}

/** All routes of the given modules, in path order of their files so the result does not depend on load order. */
export function collectRoutes(modules: Record<string, RoutesModule>): RouteRecordRaw[] {
  return Object.keys(modules)
    .sort()
    .flatMap((file) => modules[file]?.routes ?? []);
}

/** All menu parts of the given modules, in path order of their files. */
export function collectNav(modules: Record<string, NavModule>): DomainNav[] {
  return Object.keys(modules)
    .sort()
    .flatMap((file) => {
      const module = modules[file];
      return module === undefined ? [] : [module.nav];
    });
}

export const domainRoutes = collectRoutes(import.meta.glob<RoutesModule>('../views/*/routes.ts', { eager: true }));
export const domainNav = collectNav(import.meta.glob<NavModule>('../views/*/nav.ts', { eager: true }));
