import type { PageDetail, PageState, PageSummary } from '@/api/pages';
import type { SelectOption } from '@/components';

/**
 * Helpers of the Pagina's screen: a copy of the state to edit, whether it changed, and the pages a page can be placed
 * under (never itself or one of its own subpages, never under the homepage).
 */

/** A deep copy of the editable state, so typing never changes the loaded page. */
export function editableCopy(page: PageDetail): PageState {
  return structuredClone({ ...page.state, blocks: page.state.blocks.map((block) => ({ ...block })) });
}

/** Whether the form differs from what the page holds now (concept or published). */
export function stateChanged(form: PageState, page: PageDetail): boolean {
  return JSON.stringify(form) !== JSON.stringify(page.state);
}

/** The pages to choose as parent for a page at `ownPath` (null = a new page). */
export function parentOptions(pages: readonly PageSummary[], ownPath: string | null): SelectOption[] {
  return pages
    .filter((page) => page.path !== '/' && (ownPath === null || !page.path.startsWith(ownPath)))
    .map((page) => ({ value: page.id, label: `${page.path} · ${page.title}` }));
}

/** The id of the parent page of a path, looked up in the list (null at the top). */
export function parentIdOf(pages: readonly PageSummary[], parentPath: string | null): string {
  return parentPath === null ? '' : (pages.find((page) => page.path === parentPath)?.id ?? '');
}
