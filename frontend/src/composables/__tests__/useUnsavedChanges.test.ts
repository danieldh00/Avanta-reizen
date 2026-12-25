import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { afterEach, describe, expect, it } from 'vitest';
import { defineComponent, h, ref } from 'vue';
import { createMemoryHistory, createRouter, RouterView } from 'vue-router';
import { SidePanel } from '@/components';
import UnsavedDialog from '@/components/UnsavedDialog.vue';
import { unsavedGuard, unsavedQuestion, useUnsavedChanges } from '../useUnsavedChanges';

const changed = ref(false);
let release = (): void => undefined;
const Panel = defineComponent({
  setup() {
    release = useUnsavedChanges(() => changed.value);
    return () => h(SidePanel, { title: 'Bericht' });
  },
});
const empty = { template: '<p />' };
let wrapper: VueWrapper | undefined;

async function start() {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/blog', component: empty },
      { path: '/blog/1', component: Panel },
      { path: '/inloggen', name: 'login', component: empty },
    ],
  });
  router.beforeEach(unsavedGuard);
  await router.push('/blog/1');
  wrapper = mount(() => [h(RouterView), h(UnsavedDialog)], { global: { plugins: [router] }, attachTo: document.body });
  await flushPromises();
  return router;
}
const choose = async (label: string) => {
  await flushPromises();
  await wrapper
    ?.findAll('button')
    .find((button) => button.text() === label)
    ?.trigger('click');
  await flushPromises();
};
/** Whether the browser would ask before leaving the page. */
const browserAsks = () => !window.dispatchEvent(new Event('beforeunload', { cancelable: true }));

describe('useUnsavedChanges', () => {
  afterEach(() => {
    wrapper?.unmount();
    changed.value = false;
  });

  it('lets a panel without changes close at once', async () => {
    const router = await start();
    expect(browserAsks()).toBe(false);
    await router.push('/blog');
    expect(router.currentRoute.value.path).toBe('/blog');
  });

  it('asks before changes are lost: stay keeps the panel, leave closes it', async () => {
    const router = await start();
    changed.value = true;
    expect(browserAsks()).toBe(true);

    void router.push('/blog');
    await choose('Annuleren');
    expect(router.currentRoute.value.path).toBe('/blog/1');
    expect(unsavedQuestion.value).toBe(false);

    void router.push('/blog');
    await choose('Niet opslaan');
    expect(router.currentRoute.value.path).toBe('/blog');
    // The panel is gone, so nothing is asked any more.
    expect(browserAsks()).toBe(false);
  });

  it('does not ask for the login screen, a changed query or a record that was removed', async () => {
    const router = await start();
    changed.value = true;
    await router.push('/blog/1?tab=adres');
    expect(router.currentRoute.value.query.tab).toBe('adres');
    release();
    await router.push('/blog');
    expect(router.currentRoute.value.path).toBe('/blog');

    await router.push('/blog/1');
    await router.push('/inloggen');
    expect(router.currentRoute.value.path).toBe('/inloggen');
  });

  it('closes an open question when the session expires', async () => {
    const router = await start();
    changed.value = true;
    void router.push('/blog');
    await flushPromises();
    expect(unsavedQuestion.value).toBe(true);
    await router.push('/inloggen');
    expect(router.currentRoute.value.path).toBe('/inloggen');
    expect(unsavedQuestion.value).toBe(false);
  });
});
