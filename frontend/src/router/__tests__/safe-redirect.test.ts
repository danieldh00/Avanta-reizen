import { describe, expect, it } from 'vitest';
import { safeRedirect } from '../safe-redirect';

describe('safeRedirect', () => {
  it.each([
    ['/app/reizen', '/app/reizen'],
    ['/app/reizen?pagina=2#lijst', '/app/reizen?pagina=2#lijst'],
    ['/app/../beheer', '/beheer'],
  ])('follows the relative path %s', (value, expected) => {
    expect(safeRedirect(value)).toBe(expected);
  });

  it.each([
    'https://evil.example/',
    '//evil.example/',
    '/\\evil.example',
    'javascript:alert(1)',
    'app/reizen',
    '/app\n/x',
    '',
    `/${'a'.repeat(2001)}`,
  ])('rejects %j', (value) => {
    expect(safeRedirect(value)).toBe('/');
  });

  it('rejects non-strings and uses the given fallback', () => {
    expect(safeRedirect(['/a'], '/start')).toBe('/start');
    expect(safeRedirect(undefined)).toBe('/');
  });
});
