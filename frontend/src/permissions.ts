import type { NavGroup, NavItem } from '@/components/navigation';

/**
 * The rights of the CRM, the same keys as the server (backend Permission enum). The server checks every request;
 * the SPA only uses them to hide links and screens the user may not open.
 */
export const PERMISSIONS = [
  'gebruikers',
  'systeem',
  'reizen',
  'aanmeldingen',
  'berichten',
  'infobrief',
  'deelnemers',
  'deelnemers.wijzigen',
  'gegevens.identiteit',
  'gegevens.gezondheid',
  'gegevens.religie',
  'betalingen',
  'facturen',
  'export.deelnemers',
  'avg',
  'kpis',
  'media',
  'content',
] as const;

export type Permission = (typeof PERMISSIONS)[number];

/** The part of the session user that rights depend on. */
export interface PermissionHolder {
  permissions: readonly string[];
  /** The rights only cover the user's own trips (tour leader). */
  trip_scoped?: boolean;
}

/** True when the user holds the right. No user (not logged in) holds no right. */
export function can(user: PermissionHolder | null, permission: Permission): boolean {
  return user?.permissions.includes(permission) ?? false;
}

/** True when the user holds the right for everything, not only for their own trips; some screens need that. */
export function canEverywhere(user: PermissionHolder | null, permission: Permission): boolean {
  return can(user, permission) && user?.trip_scoped !== true;
}

/** A menu link that is only shown with a right; without `permission` every logged-in user sees it. */
export interface GuardedNavItem extends NavItem {
  permission?: Permission;
  /** The server refuses this screen to a user whose rights only cover their own trips. */
  everywhere?: boolean;
}

export interface GuardedNavGroup {
  title?: string;
  items: readonly GuardedNavItem[];
}

/** The menu as this user may see it: links without the right are left out, and so are groups that end up empty. */
export function visibleNav(groups: readonly GuardedNavGroup[], user: PermissionHolder | null): NavGroup[] {
  return groups
    .map((group) => ({
      ...group,
      items: group.items.filter(
        ({ permission, everywhere }) =>
          permission === undefined || (everywhere === true ? canEverywhere : can)(user, permission),
      ),
    }))
    .filter((group) => group.items.length > 0);
}

/**
 * The menu part of one domain (`src/views/<domain>/nav.ts`). Items with the same `group` are merged into one menu
 * group; groups are sorted by their lowest `order`. A domain without `group` lands in the untitled top group.
 */
export interface DomainNav {
  group?: string;
  order: number;
  items: readonly GuardedNavItem[];
}

/** Merges the menu parts of all domains into menu groups, sorted by order (top group first, then by name on a tie). */
export function buildNav(parts: readonly DomainNav[]): GuardedNavGroup[] {
  const groups = new Map<string, { title?: string; order: number; items: GuardedNavItem[] }>();
  for (const part of [...parts].sort((first, second) => first.order - second.order)) {
    const key = part.group ?? '';
    const group = groups.get(key) ?? {
      ...(part.group === undefined ? {} : { title: part.group }),
      order: part.order,
      items: [],
    };
    group.items.push(...part.items);
    groups.set(key, group);
  }
  return [...groups.entries()]
    .sort(([firstKey, first], [secondKey, second]) =>
      firstKey === '' ? -1 : secondKey === '' ? 1 : first.order - second.order || firstKey.localeCompare(secondKey),
    )
    .map(([, { title, items }]) => (title === undefined ? { items } : { title, items }));
}
