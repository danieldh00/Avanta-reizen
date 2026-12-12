import { flushPromises, mount } from '@vue/test-utils';
import type { Component } from 'vue';
import { vi } from 'vitest';
import { createMemoryHistory, createRouter, type Router } from 'vue-router';

type Wrapper = ReturnType<typeof mount>;

/** Mounts a CMS screen on its route pattern at the given path. */
export async function mountScreen(
  component: Component,
  pattern: string,
  path: string,
): Promise<{ wrapper: Wrapper; router: Router }> {
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: pattern, component }] });
  await router.push(path);
  await router.isReady();
  // mount() of a generic Component is typed with any; the screens are only used through their DOM here.
  // eslint-disable-next-line @typescript-eslint/no-unsafe-assignment
  const wrapper: Wrapper = mount(component, { global: { plugins: [router] }, attachTo: document.body });
  await flushPromises();
  // The text editor is loaded on its own (defineAsyncComponent).
  await vi.dynamicImportSettled();
  await flushPromises();
  return { wrapper, router };
}

/** The button with exactly this text. */
export function button(wrapper: Wrapper, text: string) {
  const found = wrapper.findAll('button').find((candidate) => candidate.text().trim() === text);
  if (!found) throw new Error(`no button ${text}`);
  return found;
}

/** Clicks Verwijderen, then the confirming Verwijderen in the dialog. */
export async function confirmDelete(wrapper: Wrapper): Promise<void> {
  await button(wrapper, 'Verwijderen').trigger('click');
  const confirm = wrapper.findAll('dialog button').find((candidate) => candidate.text() === 'Verwijderen');
  await confirm?.trigger('click');
  await flushPromises();
}
