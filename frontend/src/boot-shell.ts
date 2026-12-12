/**
 * Which skeleton index.html shows until Vue mounts: the CRM shell on /app paths (narrow menu when the user chose it,
 * the same localStorage key as AppShell.vue), nothing on the public screens such as the login screen.
 */

/** Key under which AppShell.vue remembers the narrow menu. */
export const COMPACT_NAV_KEY = 'avanta.nav.compact';

const CRM_PATH = /^\/app(\/|$)/;

export function bootShellKind(pathname: string, storage: Pick<Storage, 'getItem'>): 'crm' | 'crm-compact' | undefined {
  if (!CRM_PATH.test(pathname)) return undefined;
  try {
    return storage.getItem(COMPACT_NAV_KEY) === '1' ? 'crm-compact' : 'crm';
  } catch {
    // Storage can be blocked (privacy settings); the wide menu is the default.
    return 'crm';
  }
}
