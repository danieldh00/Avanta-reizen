import { z } from 'zod';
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
  max: z.number().int().nullable(),
  choices: z.array(choiceSchema).optional(),
});

const fieldSchema = subFieldSchema.extend({
  source: z.string().optional(),
  empty: z.string().optional(),
  count: z.number().int().optional(),
  fields: z.array(subFieldSchema).optional(),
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
  limits: z.object({ blocks: z.number().int(), trip_blocks: z.number().int() }),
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
