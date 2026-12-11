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
}

/** True when the user holds the right. No user (not logged in) holds no right. */
export function can(user: PermissionHolder | null, permission: Permission): boolean {
  return user?.permissions.includes(permission) ?? false;
}

/** A menu link that is only shown with a right; without `permission` every logged-in user sees it. */
export interface GuardedNavItem extends NavItem {
  permission?: Permission;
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
      items: group.items.filter((item) => item.permission === undefined || can(user, item.permission)),
    }))
    .filter((group) => group.items.length > 0);
}
