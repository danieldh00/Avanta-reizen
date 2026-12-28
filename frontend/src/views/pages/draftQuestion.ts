/** What the user is asked to confirm in the panel of a page or blog post (DraftDialog.vue). */
export type DraftQuestion = 'delete' | 'discard' | 'restore';

/**
 * The record after an action outside the form (address, categories, online or offline) while there is typed text: the
 * new facts, but with the concept version the form was based on. Has someone else saved a concept meanwhile, then
 * saving the form still gives the conflict message instead of overwriting their work.
 */
export function keepDraftVersion<Item extends { draft_version: number }>(loaded: Item, current: Item): Item {
  return { ...loaded, draft_version: current.draft_version };
}
