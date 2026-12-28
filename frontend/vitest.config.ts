import { mergeConfig, defineConfig } from 'vitest/config';
import viteConfig from './vite.config';

// Unit and component tests in jsdom; CI fails below 80% coverage (statements, branches, functions, lines).
export default mergeConfig(
  viteConfig,
  defineConfig({
    test: {
      environment: 'jsdom',
      include: ['src/**/__tests__/**/*.test.ts'],
      setupFiles: ['src/__tests__/setup.ts'],
      restoreMocks: true,
      coverage: {
        provider: 'v8',
        include: ['src/**/*.{ts,vue}'],
        exclude: ['src/**/__tests__/**', 'src/**/*.d.ts', 'src/main.ts'],
        thresholds: { statements: 80, branches: 80, functions: 80, lines: 80 },
      },
    },
  }),
);
