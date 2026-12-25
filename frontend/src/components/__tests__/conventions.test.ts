import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join, relative } from 'node:path';
import { describe, expect, it } from 'vitest';

// Conventions of the component library (ADR 0009). The ESLint rule vue/no-restricted-html-elements guards the views
// in the editor; this test guards the same rule plus the library's own shape in CI.
const SRC = join(import.meta.dirname, '..', '..');
const COMPONENTS = join(SRC, 'components');

function files(directory: string, extension: string): string[] {
  return readdirSync(directory).flatMap((name) => {
    const path = join(directory, name);
    if (statSync(path).isDirectory()) return name === '__tests__' ? [] : files(path, extension);
    return name.endsWith(extension) ? [path] : [];
  });
}

describe('component library conventions', () => {
  const components = files(COMPONENTS, '.vue');

  it('views contain no bare table, input, select, textarea, dialog or button', () => {
    const offenders = files(join(SRC, 'views'), '.vue').filter((path) => {
      const template = readFileSync(path, 'utf8').split('<template>')[1] ?? '';
      return /<(table|input|select|textarea|dialog|button)[\s>/]/.test(template);
    });
    expect(offenders.map((path) => relative(SRC, path))).toEqual([]);
  });

  it('every component is exported from the index', () => {
    const index = readFileSync(join(COMPONENTS, 'index.ts'), 'utf8');
    const internal = new Set(['AppNav', 'AppHeader', 'ToastHost', 'UnsavedDialog']);
    const missing = components
      .map((path) => relative(COMPONENTS, path).replace(/\.vue$/, ''))
      .filter((name) => !internal.has(name) && !index.includes(`./${name}.vue'`));
    expect(missing).toEqual([]);
  });

  it('component names are multi-word PascalCase and files stay under 200 lines', () => {
    const problems = components.flatMap((path) => {
      const name = relative(COMPONENTS, path).replace(/\.vue$/, '');
      const lines = readFileSync(path, 'utf8').split('\n').length;
      return [
        ...(/^[A-Z][a-z]+(?:[A-Z][a-z]+)+$/.test(name) ? [] : [`${name}: naam`]),
        ...(lines <= 200 ? [] : [`${name}: ${String(lines)} regels`]),
      ];
    });
    expect(problems).toEqual([]);
  });

  it('every component is used in a test', () => {
    const testDirectory = join(COMPONENTS, '__tests__');
    const source = readdirSync(testDirectory)
      .map((name) => readFileSync(join(testDirectory, name), 'utf8'))
      .join('\n');
    const untested = components
      .map((path) => relative(COMPONENTS, path).replace(/\.vue$/, ''))
      .filter(
        (name) =>
          !source.includes(`/${name}.vue'`) && !['AppNav', 'AppHeader', 'ToastHost', 'UnsavedDialog'].includes(name),
      );
    expect(untested).toEqual([]);
  });
});
