import { z } from 'zod';
import { api } from './http';

/**
 * Beheer > Instellingen (right "systeem"): the groups for the side menu, one section with its fields, and saving a
 * section. A secret never comes back from the server; `is_set` only says whether one is stored.
 */

const settingTypeSchema = z.enum(['text', 'email', 'url', 'textarea', 'bool', 'int', 'enum', 'secret']);

const settingFieldSchema = z.object({
  key: z.string(),
  type: settingTypeSchema,
  label: z.string(),
  help: z.string(),
  required: z.boolean(),
  min: z.number().int().nullable(),
  max: z.number().int().nullable(),
  choices: z.array(z.object({ value: z.string(), label: z.string() })),
  value: z.union([z.string(), z.boolean(), z.number().int()]).nullable(),
  is_set: z.boolean().nullable(),
  // Turning this yes/no setting on asks for the user's own password (e.g. letting search engines in).
  confirm_on: z.boolean().optional(),
});

const settingSectionSchema = z.object({
  group: z.object({ id: z.string(), title: z.string() }),
  section: z.object({ id: z.string(), label: z.string(), intro: z.string() }),
  fields: z.array(settingFieldSchema),
});

const settingGroupsSchema = z.object({
  groups: z.array(
    z.object({
      id: z.string(),
      title: z.string(),
      sections: z.array(z.object({ id: z.string(), label: z.string() })),
    }),
  ),
});

export type SettingType = z.infer<typeof settingTypeSchema>;
export type SettingField = z.infer<typeof settingFieldSchema>;
export type SettingSection = z.infer<typeof settingSectionSchema>;
export type SettingGroup = z.infer<typeof settingGroupsSchema>['groups'][number];
export type SettingValue = string | boolean | number;

/** The groups and their sections, in menu order. */
export async function getSettingGroups(): Promise<SettingGroup[]> {
  return (await api.request('/api/instellingen', { schema: settingGroupsSchema })).groups;
}

/** One section with its fields and current values. */
export async function getSettingSection(group: string, section: string): Promise<SettingSection> {
  return api.request(`/api/instellingen/${encodeURIComponent(group)}/${encodeURIComponent(section)}`, {
    schema: settingSectionSchema,
  });
}

/**
 * Save the given values of one section (keys not sent stay as they are) and remove the secrets in `clear`. Field
 * errors come back as ApiValidationError with keys like `values.<key>`; a wrong or missing `password` (needed when a
 * setting with `confirm_on` is turned on) as the key `password`.
 */
export async function saveSettingSection(
  group: string,
  section: string,
  values: Record<string, SettingValue>,
  clear: string[] = [],
  password?: string,
): Promise<SettingSection> {
  const body: Record<string, unknown> = { values };
  if (clear.length > 0) body.clear = clear;
  if (password !== undefined) body.password = password;
  return api.request(`/api/instellingen/${encodeURIComponent(group)}/${encodeURIComponent(section)}`, {
    method: 'PATCH',
    body,
    schema: settingSectionSchema,
  });
}
