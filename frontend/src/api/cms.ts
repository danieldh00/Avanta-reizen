import { z } from 'zod';
import { api } from './http';

/**
 * Small CMS parts (right "content"): frequently asked questions with their categories, the two site menus, the
 * headers of the list pages and the categories and tags of the blog. Formatted text (the FAQ answer) is cleaned by
 * the server on every save.
 */

const idPath = (base: string, id: string, suffix = '') => `${base}/${encodeURIComponent(id)}${suffix}`;
const photoSchema = z
  .object({ id: z.string(), title: z.string(), alt_text: z.string(), thumbnail_url: z.string().nullable() })
  .nullable();

/** A sort order is a number, or the raw text so the server can name the error. */
export type SortInput = number | string;

/** The text of a sort-order field as API input. */
export function sortInput(text: string): SortInput {
  const trimmed = text.trim();
  return /^-?\d+$/.test(trimmed) ? Number(trimmed) : trimmed;
}

// --- FAQ ---------------------------------------------------------------------------------------------------------

const faqCategorySchema = z.object({
  id: z.string(),
  name: z.string(),
  sort_order: z.number().int(),
  question_count: z.number().int(),
});
const faqSummarySchema = z.object({
  id: z.string(),
  slug: z.string(),
  question: z.string(),
  category_id: z.string(),
  sort_order: z.number().int(),
});
export const faqDetailSchema = faqSummarySchema.extend({ answer_html: z.string(), updated_at: z.string() });
export const faqOverviewSchema = z.object({
  categories: z.array(faqCategorySchema),
  questions: z.array(faqSummarySchema),
});

export type FaqCategory = z.infer<typeof faqCategorySchema>;
export type FaqSummary = z.infer<typeof faqSummarySchema>;
export type FaqDetail = z.infer<typeof faqDetailSchema>;
export interface FaqInput {
  question: string;
  category_id: string;
  answer_html: string;
  sort_order: SortInput;
}
export interface FaqCategoryInput {
  name: string;
  sort_order: SortInput;
}

const FAQ = '/api/faq';
const QUESTIONS = '/api/faq/vragen';
const FAQ_CATEGORIES = '/api/faq/categorieen';

/** All categories (with their number of questions) and all questions, without answers. */
export function getFaqOverview(): Promise<z.infer<typeof faqOverviewSchema>> {
  return api.request(FAQ, { schema: faqOverviewSchema });
}
export function getFaq(id: string): Promise<FaqDetail> {
  return api.request(idPath(QUESTIONS, id), { schema: faqDetailSchema });
}
export function createFaq(input: FaqInput): Promise<FaqDetail> {
  return api.request(QUESTIONS, { method: 'POST', body: input, schema: faqDetailSchema });
}
export function updateFaq(id: string, input: Partial<FaqInput>): Promise<FaqDetail> {
  return api.request(idPath(QUESTIONS, id), { method: 'PATCH', body: input, schema: faqDetailSchema });
}
export function deleteFaq(id: string): Promise<void> {
  return api.request(idPath(QUESTIONS, id), { method: 'DELETE', schema: z.undefined() });
}
export function createFaqCategory(input: FaqCategoryInput): Promise<FaqCategory> {
  return api.request(FAQ_CATEGORIES, { method: 'POST', body: input, schema: faqCategorySchema });
}
export function updateFaqCategory(id: string, input: Partial<FaqCategoryInput>): Promise<FaqCategory> {
  return api.request(idPath(FAQ_CATEGORIES, id), { method: 'PATCH', body: input, schema: faqCategorySchema });
}
export function deleteFaqCategory(id: string): Promise<void> {
  return api.request(idPath(FAQ_CATEGORIES, id), { method: 'DELETE', schema: z.undefined() });
}

// --- Menus -------------------------------------------------------------------------------------------------------

export const MENU_NAMES = ['hoofd', 'voet'] as const;
const menuNameSchema = z.enum(MENU_NAMES);
const menuItemSchema = z.object({
  id: z.string(),
  menu: menuNameSchema,
  parent_id: z.string().nullable(),
  label: z.string(),
  href: z.string(),
  sort_order: z.number().int(),
});
const menuTopItemSchema = menuItemSchema.extend({ children: z.array(menuItemSchema) });
export const menusSchema = z.object({
  menus: z.array(z.object({ key: menuNameSchema, label: z.string(), items: z.array(menuTopItemSchema) })),
  max_items: z.number().int(),
});

export type MenuName = z.infer<typeof menuNameSchema>;
export type MenuItem = z.infer<typeof menuItemSchema>;
export type MenuTopItem = z.infer<typeof menuTopItemSchema>;
export type Menus = z.infer<typeof menusSchema>;
export interface MenuItemInput {
  menu: MenuName | '';
  parent_id: string | null;
  label: string;
  href: string;
  sort_order: SortInput;
}

const MENUS = '/api/menus';

/** Both menus as a tree (top items with their children), in order. */
export function getMenus(): Promise<Menus> {
  return api.request(MENUS, { schema: menusSchema });
}
export function createMenuItem(input: MenuItemInput): Promise<MenuItem> {
  return api.request(MENUS, { method: 'POST', body: input, schema: menuItemSchema });
}
export function updateMenuItem(id: string, input: Partial<MenuItemInput>): Promise<MenuItem> {
  return api.request(idPath(MENUS, id), { method: 'PATCH', body: input, schema: menuItemSchema });
}
export function deleteMenuItem(id: string): Promise<void> {
  return api.request(idPath(MENUS, id), { method: 'DELETE', schema: z.undefined() });
}

// --- List page headers -------------------------------------------------------------------------------------------

export const LIST_PAGES = ['reis', 'reisleider', 'blog', 'faq', 'aanmelden'] as const;
export const listHeaderSchema = z.object({
  key: z.enum(LIST_PAGES),
  label: z.string(),
  path: z.string(),
  pretitle: z.string(),
  title: z.string(),
  introduction: z.string(),
  image: photoSchema,
  updated_at: z.string(),
});

export type ListHeader = z.infer<typeof listHeaderSchema>;
export interface ListHeaderInput {
  pretitle: string;
  title: string;
  introduction: string;
}

const LIST_HEADERS = '/api/lijstpaginas';

export const listHeaderListSchema = z.object({ data: z.array(listHeaderSchema) });

export async function listListHeaders(): Promise<ListHeader[]> {
  return (await api.request(LIST_HEADERS, { schema: listHeaderListSchema })).data;
}
export function getListHeader(key: string): Promise<ListHeader> {
  return api.request(idPath(LIST_HEADERS, key), { schema: listHeaderSchema });
}
export function updateListHeader(key: string, input: Partial<ListHeaderInput>): Promise<ListHeader> {
  return api.request(idPath(LIST_HEADERS, key), { method: 'PATCH', body: input, schema: listHeaderSchema });
}
export function setListHeaderImage(key: string, mediaId: string | null): Promise<ListHeader> {
  return api.request(idPath(LIST_HEADERS, key, '/foto'), {
    method: 'PUT',
    body: { media_id: mediaId },
    schema: listHeaderSchema,
  });
}

// --- Blog categories and tags ------------------------------------------------------------------------------------

export const POST_TERM_KINDS = ['categorie', 'tag'] as const;
const postTermKindSchema = z.enum(POST_TERM_KINDS);
const postTermSummarySchema = z.object({
  id: z.string(),
  kind: postTermKindSchema,
  slug: z.string(),
  name: z.string(),
  sort_order: z.number().int(),
  path: z.string(),
});
export const postTermDetailSchema = postTermSummarySchema.extend({
  intro: z.string(),
  image: photoSchema,
  updated_at: z.string(),
});

export type PostTermKind = z.infer<typeof postTermKindSchema>;
export type PostTermSummary = z.infer<typeof postTermSummarySchema>;
export type PostTermDetail = z.infer<typeof postTermDetailSchema>;
export interface PostTermInput {
  kind: PostTermKind | '';
  name: string;
  slug: string;
  intro: string;
  sort_order: SortInput;
}

export const POST_TERM_LABELS: Record<PostTermKind, string> = { categorie: 'Categorie', tag: 'Tag' };
const POST_TERMS = '/api/blog/categorieen-en-tags';

export const postTermListSchema = z.object({ data: z.array(postTermSummarySchema), max_per_kind: z.number().int() });

export async function listPostTerms(): Promise<PostTermSummary[]> {
  return (await api.request(POST_TERMS, { schema: postTermListSchema })).data;
}
export function getPostTerm(id: string): Promise<PostTermDetail> {
  return api.request(idPath(POST_TERMS, id), { schema: postTermDetailSchema });
}
export function createPostTerm(input: PostTermInput): Promise<PostTermDetail> {
  return api.request(POST_TERMS, { method: 'POST', body: input, schema: postTermDetailSchema });
}
export function updatePostTerm(id: string, input: Partial<Omit<PostTermInput, 'kind'>>): Promise<PostTermDetail> {
  return api.request(idPath(POST_TERMS, id), { method: 'PATCH', body: input, schema: postTermDetailSchema });
}
export function setPostTermImage(id: string, mediaId: string | null): Promise<PostTermDetail> {
  return api.request(idPath(POST_TERMS, id, '/foto'), {
    method: 'PUT',
    body: { media_id: mediaId },
    schema: postTermDetailSchema,
  });
}
export function deletePostTerm(id: string): Promise<void> {
  return api.request(idPath(POST_TERMS, id), { method: 'DELETE', schema: z.undefined() });
}
