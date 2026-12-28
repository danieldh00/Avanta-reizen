/**
 * Prop types of the library components, in a plain .ts file so every tool (ESLint's type service included) sees them;
 * types exported from a .vue file are only visible to vue-tsc.
 */

/** One column of a DataList. */
export interface DataColumn<Item> {
  key: string;
  label: string;
  /** Low-priority columns disappear while the side panel is open (`compact`). */
  priority?: 'high' | 'low';
  align?: 'start' | 'end';
  /** Long text: the cell wraps (14rem or wider) instead of widening the table. */
  wrap?: boolean;
  sortable?: boolean;
  /** Plain text of the cell; a slot named `cell-<key>` replaces it. */
  value?: (row: Item) => string | number;
}

/** Sort order of a DataList. */
export interface DataSort {
  key: string;
  direction: 'asc' | 'desc';
}

/** One quick filter of FilterChips. */
export interface FilterChip {
  value: string;
  label: string;
  count?: number;
}

/** One tab of PanelTabs. */
export interface PanelTab {
  key: string;
  label: string;
  count?: number;
}

/** One choice of SelectInput or RadioGroup. */
export interface SelectOption {
  value: string;
  label: string;
}

/** Colour of a StatusBadge; each domain maps its own statuses to one of these. */
export type BadgeTone = 'neutral' | 'info' | 'warning' | 'success' | 'danger' | 'outline' | 'cancelled';

/** A titled group of links in a SubNav (second-level menu inside a screen). */
export interface SubNavGroup {
  title: string;
  items: readonly { label: string; to: string }[];
}

/** One page of photos for a PhotoPicker; `hasMore` shows the button "Toon meer". */
export interface PhotoPage {
  tiles: PhotoTile[];
  hasMore: boolean;
}

/** Searches the library for a PhotoPicker; pages start at 1. */
export type PhotoLoader = (search: string, page: number) => Promise<PhotoPage>;

/** One photo in a PhotoGrid. `status` is shown instead of the image while there is no thumbnail yet. */
export interface PhotoTile {
  id: string;
  title: string;
  alt: string;
  thumbnailUrl: string | null;
  status?: string;
}

/** Photos from the library for the text editor: searching them, and the address and alt text of the chosen one. */
export interface RichTextPhotos {
  load: PhotoLoader;
  source: (id: string) => Promise<{ src: string; alt: string }>;
}
