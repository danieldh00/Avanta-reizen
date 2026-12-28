/**
 * The page a list should show after loading. Deleting the last item of the last page leaves an empty page without page
 * buttons: then the last page that still exists. The caller sets it on its page ref, whose watcher loads again.
 */
export function existingPage(page: number, loaded: { items: readonly unknown[]; pages: number }): number {
  return loaded.items.length === 0 && page > 1 ? Math.max(1, Math.min(page - 1, loaded.pages)) : page;
}
