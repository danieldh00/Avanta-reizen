import axe from 'axe-core';
import { expect } from 'vitest';

/**
 * Runs axe (WCAG 2.1 AA) on a mounted component (the wrapper of mount()) and fails with the rule ids and targets of every violation.
 * Colour contrast is skipped: jsdom does not render, so axe cannot measure it (the Playwright design check does).
 */
export async function expectNoAxeViolations(wrapper: { element: unknown }): Promise<void> {
  const element = wrapper.element;
  if (!(element instanceof Element)) throw new Error('Geen element om te controleren');
  // axe only checks elements in the document; a component mounted without attachTo is moved in for the check.
  const attached = element.isConnected;
  if (!attached) document.body.appendChild(element);
  const result = await axe.run(element, {
    runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'] },
    rules: { 'color-contrast': { enabled: false } },
  });
  if (!attached) element.remove();
  const violations = result.violations.map(
    (violation) => `${violation.id}: ${violation.nodes.map((node) => node.target.join(' ')).join(', ')}`,
  );
  expect(violations).toEqual([]);
}
