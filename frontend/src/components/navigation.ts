import type { IconName } from './icons';

/** One link in the main menu. `to` is an in-app path; `count` shows a badge (for example new messages). */
export interface NavItem {
  label: string;
  to: string;
  icon: IconName;
  count?: number;
}

/** A titled group of menu links; a group without title stands at the top (Overzicht). */
export interface NavGroup {
  title?: string;
  items: readonly NavItem[];
}

/** One step of the breadcrumb trail; the last step has no `to`. */
export interface Crumb {
  label: string;
  to?: string;
}

/** The signed-in person as the header shows it. */
export interface ShellUser {
  name: string;
  role: string;
}
