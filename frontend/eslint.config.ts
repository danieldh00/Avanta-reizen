import js from '@eslint/js';
import { defineConfig } from 'eslint/config';
import prettier from 'eslint-config-prettier';
import vue from 'eslint-plugin-vue';
import globals from 'globals';
import tseslint from 'typescript-eslint';

// Strict, type-aware linting for the SPA. Formatting belongs to Prettier (eslint-config-prettier switches the
// conflicting rules off). Views are built from the component library (ADR 0009): no bare tables, inputs or dialogs.
export default defineConfig(
  { ignores: ['dist/', 'coverage/', 'node_modules/'] },
  js.configs.recommended,
  tseslint.configs.strictTypeChecked,
  tseslint.configs.stylisticTypeChecked,
  vue.configs['flat/recommended'],
  {
    languageOptions: {
      globals: { ...globals.browser },
      parserOptions: {
        projectService: true,
        tsconfigRootDir: import.meta.dirname,
        extraFileExtensions: ['.vue'],
        parser: tseslint.parser,
      },
    },
    rules: {
      '@typescript-eslint/consistent-type-imports': 'error',
      '@typescript-eslint/no-floating-promises': 'error',
      eqeqeq: ['error', 'always'],
      'no-console': 'error',
      'vue/block-lang': ['error', { script: { lang: 'ts' } }],
      'vue/component-api-style': ['error', ['script-setup']],
      'vue/no-v-html': 'error',
      // Optional props are typed `x?: T`, so undefined is their default; Vue's runtime default adds nothing.
      'vue/require-default-prop': 'off',
    },
  },
  {
    // A view composes library components; the elements below only appear inside src/components/.
    files: ['src/views/**/*.vue'],
    rules: {
      'vue/no-restricted-html-elements': [
        'error',
        { element: ['table'], message: 'Gebruik DataList uit @/components.' },
        { element: ['input', 'select', 'textarea'], message: 'Gebruik een invoercomponent uit @/components.' },
        { element: ['dialog'], message: 'Gebruik ConfirmDialog uit @/components.' },
        { element: ['button'], message: 'Gebruik AppButton uit @/components.' },
      ],
    },
  },
  {
    // The service worker is plain JavaScript served as-is (public/sw.js): no TypeScript project, worker globals.
    files: ['public/**/*.js'],
    extends: [tseslint.configs.disableTypeChecked],
    languageOptions: { globals: { ...globals.serviceworker } },
  },
  {
    files: ['*.config.ts'],
    languageOptions: { globals: { ...globals.node } },
  },
  prettier,
);
