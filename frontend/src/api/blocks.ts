import { z } from 'zod/mini';
import { api } from './http';

/**
 * The block catalog (right "content"): every block type of pages and blog with its fields, the style options, the
 * limits and the current choices of the source fields. The block editor is drawn from it.
 */

const choiceSchema = z.object({ value: z.string(), label: z.string() });

const subFieldSchema = z.object({
  name: z.string(),
  label: z.string(),
  kind: z.string(),
  required: z.boolean(),
  max: z.nullable(z.int()),
  choices: z.optional(z.array(choiceSchema)),
});

const fieldSchema = z.extend(subFieldSchema, {
  source: z.optional(z.string()),
  empty: z.optional(z.string()),
  count: z.optional(z.int()),
  fields: z.optional(z.array(subFieldSchema)),
});

export const blockCatalogSchema = z.object({
  types: z.array(
    z.object({
      type: z.string(),
      label: z.string(),
      help: z.string(),
      home_only: z.boolean(),
      style: z.record(z.string(), z.string()),
      fields: z.array(fieldSchema),
    }),
  ),
  styles: z.array(z.object({ name: z.string(), label: z.string(), choices: z.array(choiceSchema) })),
  limits: z.object({ blocks: z.int(), trip_blocks: z.int() }),
  sources: z.record(z.string(), z.array(choiceSchema)),
});

/** A stored block as the API gives it. */
export const blockSchema = z.object({
  id: z.string(),
  type: z.string(),
  data: z.record(z.string(), z.unknown()),
  style: z.record(z.string(), z.string()),
});

export type BlockCatalogResponse = z.infer<typeof blockCatalogSchema>;

export function getBlockCatalog(): Promise<BlockCatalogResponse> {
  return api.request('/api/blokken', { schema: blockCatalogSchema });
}
