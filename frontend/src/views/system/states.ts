import type { CheckState } from '@/api/monitoring';
import type { BadgeTone } from '@/components';

/** Text and colour of a check state; the text always says the state, the colour only supports it. */
export const CHECK_STATES: Record<CheckState, { label: string; tone: BadgeTone }> = {
  ok: { label: 'In orde', tone: 'success' },
  warn: { label: 'Waarschuwing', tone: 'warning' },
  error: { label: 'Probleem', tone: 'danger' },
  uit: { label: 'Uit', tone: 'neutral' },
};

/** Text and colour of a log level; everything above error counts as error. */
export function levelBadge(level: string): { label: string; tone: BadgeTone } {
  return level === 'warning' ? { label: 'Waarschuwing', tone: 'warning' } : { label: 'Fout', tone: 'danger' };
}
