/**
 * Shapes of the block editor (pages and blog). The server describes every block type in its catalog (GET /api/blokken);
 * the editor draws its fields from that, so a new type or field needs no change here. A block is
 * `{id: "b" + 12 hex, type, data: {field: value}, style: {option: choice}}`.
 */

/** One choice of a select or source field, in the order of the catalog. */
export interface BlockChoice {
  value: string;
  label: string;
}

/** A field of a block type, or a sub field of a repeat field. */
export interface BlockFieldDef {
  name: string;
  label: string;
  kind: string;
  required: boolean;
  max: number | null;
  choices?: BlockChoice[] | undefined;
  source?: string | undefined;
  /** The label of the empty choice of a source field ("Alle reistypes"). */
  empty?: string | undefined;
  /** Most rows of a repeat field. */
  count?: number | undefined;
  fields?: BlockFieldDef[] | undefined;
}

export interface BlockTypeDef {
  type: string;
  label: string;
  help: string;
  home_only: boolean;
  /** The default style of a new block of this type. */
  style: Record<string, string>;
  fields: BlockFieldDef[];
}

export interface BlockStyleDef {
  name: string;
  label: string;
  choices: BlockChoice[];
}

export interface BlockCatalog {
  types: BlockTypeDef[];
  styles: BlockStyleDef[];
  limits: { blocks: number; trip_blocks: number };
  /** Choices of the source fields per source (types, countries, faq). */
  sources: Record<string, BlockChoice[]>;
}

export interface Block {
  id: string;
  type: string;
  data: Record<string, unknown>;
  style: Record<string, string>;
}

/** A new block id: "b" and 12 random hex characters, the form the server keeps. */
export function newBlockId(): string {
  const bytes = crypto.getRandomValues(new Uint8Array(6));
  return `b${Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join('')}`;
}

/** An empty block of a type with its default style; fields start empty and the server fills defaults on save. */
export function newBlock(type: BlockTypeDef): Block {
  return { id: newBlockId(), type: type.type, data: {}, style: { ...type.style } };
}

/** A short text that tells blocks of the same type apart in the collapsed list: the first text field with a value. */
export function blockSummary(block: Block, type: BlockTypeDef | undefined): string {
  for (const field of type?.fields ?? []) {
    const value = block.data[field.name];
    if (typeof value !== 'string' || value === '') continue;
    if (field.kind === 'text' || field.kind === 'textarea') return value.slice(0, 80);
    if (field.kind === 'richtext') {
      const text = value
        .replace(/<[^>]*>/g, ' ')
        .replace(/\s+/g, ' ')
        .trim();
      if (text !== '') return text.slice(0, 80);
    }
  }
  return '';
}
