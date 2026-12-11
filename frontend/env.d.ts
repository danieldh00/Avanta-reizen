/// <reference types="vite/client" />

// Fallback type for .vue imports in plain TypeScript tools (ESLint's type service); vue-tsc uses the real component types.
declare module '*.vue' {
  import type { DefineComponent } from 'vue';
  const component: DefineComponent;
  export default component;
}
