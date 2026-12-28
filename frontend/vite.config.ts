import { existsSync, readFileSync } from 'node:fs';
import { fileURLToPath, URL } from 'node:url';
import vue from '@vitejs/plugin-vue';
import { defineConfig, type HtmlTagDescriptor, type Plugin } from 'vite';

// The SPA and the API share one origin: in development Vite proxies /api, /sanctum and /up to Laravel.
const backend = process.env.AVANTA_BACKEND_URL ?? 'http://127.0.0.1:8000';

/** Source of the CRM shell; every /app screen renders inside it. */
const CRM_SHELL = '/src/views/CrmLayout.vue';

/** Small second entry that starts the first requests of the page (src/api/first-load-prefetch.ts). */
const PREFETCH_ENTRY = 'prefetch';

/**
 * Build only: load src/prefetch.ts as its own small entry before the main bundle. Vite turns every module script of
 * index.html into one entry, so this script tag is added here; the entry itself is a bundler input (build below).
 * In development the main bundle checks the session itself (no prefetch), which only costs time.
 */
function loadPrefetchEntry(): Plugin {
  return {
    name: 'avanta-prefetch-entry',
    apply: 'build',
    transformIndexHtml: {
      order: 'post',
      handler(_html, context) {
        const chunk = Object.values(context.bundle ?? {}).find(
          (output) => output.type === 'chunk' && output.isEntry && output.name === PREFETCH_ENTRY,
        );
        if (chunk === undefined) return [];
        return [
          {
            tag: 'script',
            attrs: { type: 'module', crossorigin: true, src: `/${chunk.fileName}` },
            injectTo: 'head-prepend',
          },
        ];
      },
    },
  };
}

/**
 * Build only: announce the CRM shell and the chunks it imports (component library, auth) in index.html as
 * modulepreload, and their CSS as preload. Without this the browser only requests them after the main bundle has
 * run and the router has picked the route, one extra round trip on every first load of a CRM screen. The screen's
 * own chunk is not known in the HTML (one index.html for every path); the router starts it next to the session check
 * (src/router/preload.ts).
 */
function preloadCrmShell(): Plugin {
  return {
    name: 'avanta-preload-crm-shell',
    apply: 'build',
    transformIndexHtml: {
      order: 'post',
      handler(_html, context) {
        const bundle = context.bundle;
        if (bundle === undefined) return [];
        const chunks = Object.values(bundle).filter((output) => output.type === 'chunk');
        const shell = chunks.find((chunk) => chunk.facadeModuleId?.endsWith(CRM_SHELL) === true);
        if (shell === undefined) return [];
        const entries = new Set(chunks.filter((chunk) => chunk.isEntry).map((chunk) => chunk.fileName));
        const files = new Set<string>();
        const visit = (fileName: string): void => {
          if (files.has(fileName) || entries.has(fileName)) return;
          files.add(fileName);
          const chunk = chunks.find((candidate) => candidate.fileName === fileName);
          chunk?.imports.forEach(visit);
        };
        visit(shell.fileName);
        const tags: HtmlTagDescriptor[] = [];
        for (const fileName of files) {
          tags.push({
            tag: 'link',
            attrs: { rel: 'modulepreload', crossorigin: true, href: `/${fileName}` },
            injectTo: 'head',
          });
          const chunk = chunks.find((candidate) => candidate.fileName === fileName);
          for (const css of chunk?.viteMetadata?.importedCss ?? []) {
            tags.push({ tag: 'link', attrs: { rel: 'preload', as: 'style', href: `/${css}` }, injectTo: 'head' });
          }
        }
        return tags;
      },
    },
  };
}

/**
 * The security headers nginx sends with the SPA, for `vite preview`: the e2e tests then run under the same
 * Content-Security-Policy as the server, so a blocked style or script fails there and not at the user. Values with an
 * nginx variable are left out; without the ops folder (image build) there are none.
 */
function previewHeaders(): Record<string, string> {
  const file = fileURLToPath(new URL('../ops/web/snippets/spa-headers.conf', import.meta.url));
  if (!existsSync(file)) return {};
  const lines = readFileSync(file, 'utf8').matchAll(/^add_header (\S+) "([^"$]+)" always;$/gm);
  return Object.fromEntries([...lines].map(([, name = '', value = '']) => [name, value]));
}

export default defineConfig({
  plugins: [vue(), loadPrefetchEntry(), preloadCrmShell()],
  resolve: {
    alias: { '@': fileURLToPath(new URL('./src', import.meta.url)) },
  },
  server: {
    proxy: {
      '/api': backend,
      '/sanctum': backend,
      '/up': backend,
    },
  },
  preview: { headers: previewHeaders() },
  build: {
    sourcemap: false,
    // Own folder for built files, so nginx can send /spa-assets/ to the SPA without clashing with the old app's
    // /css, /js and /images during the strangler phase (docs/adr/0003).
    assetsDir: 'spa-assets',
    rolldownOptions: {
      input: {
        index: fileURLToPath(new URL('./index.html', import.meta.url)),
        [PREFETCH_ENTRY]: fileURLToPath(new URL('./src/prefetch.ts', import.meta.url)),
      },
    },
  },
});
