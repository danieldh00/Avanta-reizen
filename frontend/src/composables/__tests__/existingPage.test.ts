import { describe, expect, it } from 'vitest';
import { existingPage } from '../existingPage';

describe('existingPage', () => {
  it('stays on a page with items and on the first page', () => {
    expect(existingPage(3, { items: [1], pages: 3 })).toBe(3);
    expect(existingPage(1, { items: [], pages: 1 })).toBe(1);
  });

  it('goes to the last page that exists', () => {
    expect(existingPage(3, { items: [], pages: 2 })).toBe(2);
    expect(existingPage(2, { items: [], pages: 0 })).toBe(1);
    expect(existingPage(2, { items: [], pages: 2 })).toBe(1);
  });
});
