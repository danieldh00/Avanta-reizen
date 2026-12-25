import { flushPromises } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { FaqCategory, FaqDetail, FaqSummary } from '@/api/cms';
import { ApiError, ApiValidationError } from '@/api/errors';
import { answerUnsaved, unsavedGuard, unsavedQuestion } from '@/composables/useUnsavedChanges';
import FaqCategoriesView from '../cms/FaqCategoriesView.vue';
import FaqView from '../cms/FaqView.vue';
import { button, confirmDelete, mountScreen } from './cms-helpers';

const getFaqOverview = vi.hoisted(() => vi.fn());
const getFaq = vi.hoisted(() => vi.fn());
const createFaq = vi.hoisted(() => vi.fn());
const updateFaq = vi.hoisted(() => vi.fn());
const deleteFaq = vi.hoisted(() => vi.fn());
const createFaqCategory = vi.hoisted(() => vi.fn());
const updateFaqCategory = vi.hoisted(() => vi.fn());
const deleteFaqCategory = vi.hoisted(() => vi.fn());
const showToast = vi.hoisted(() => vi.fn());
vi.mock('@/api/cms', async (original) => ({
  ...(await original<object>()),
  getFaqOverview,
  getFaq,
  createFaq,
  updateFaq,
  deleteFaq,
  createFaqCategory,
  updateFaqCategory,
  deleteFaqCategory,
}));
vi.mock('@/components/toast', async (original) => ({ ...(await original<object>()), showToast }));

const GENERAL = 'c1000000-0000-4000-8000-000000000001';
const PAYING = 'c2000000-0000-4000-8000-000000000002';
const Q1 = 'f1000000-0000-4000-8000-000000000001';

const categories: FaqCategory[] = [
  { id: GENERAL, name: 'Algemeen', sort_order: 10, question_count: 1 },
  { id: PAYING, name: 'Betalen', sort_order: 20, question_count: 1 },
];
const first: FaqSummary = {
  id: Q1,
  slug: 'hoe-meld-ik-me-aan',
  question: 'Hoe meld ik me aan?',
  category_id: GENERAL,
  sort_order: 0,
};
const questions: FaqSummary[] = [
  first,
  { id: 'q2', slug: 'wanneer-betaal-ik', question: 'Wanneer betaal ik?', category_id: PAYING, sort_order: 0 },
];
const detail = (overrides: Partial<FaqDetail> = {}): FaqDetail => ({
  ...first,
  answer_html: '<p>Via de site.</p>',
  updated_at: '2026-12-12T08:00:00+01:00',
  ...overrides,
});

describe('FaqView', () => {
  beforeEach(() => {
    getFaqOverview.mockResolvedValue({ categories, questions });
    getFaq.mockResolvedValue(detail());
  });
  afterEach(() => {
    vi.clearAllMocks();
    document.body.innerHTML = '';
  });

  it('filters on category and text', async () => {
    const { wrapper } = await mountScreen(FaqView, '/app/faq/:id?', '/app/faq');
    expect(wrapper.text()).toContain('Hoe meld ik me aan?');
    await button(wrapper, 'Betalen 1').trigger('click');
    expect(wrapper.text()).not.toContain('Hoe meld ik me aan?');
    await button(wrapper, 'Alle 2').trigger('click');
    await wrapper.find('input[type="search"]').setValue('wanneer');
    expect(wrapper.text()).toContain('Wanneer betaal ik?');
    expect(wrapper.text()).not.toContain('Hoe meld ik me aan?');
  });

  it('shows a load error with a retry', async () => {
    getFaqOverview.mockRejectedValueOnce(new ApiError(500, 'Kapot'));
    const { wrapper } = await mountScreen(FaqView, '/app/faq/:id?', '/app/faq');
    await button(wrapper, 'Opnieuw proberen').trigger('click');
    await flushPromises();
    expect(getFaqOverview).toHaveBeenCalledTimes(2);
  });

  it('creates a question and shows the field errors of the server', async () => {
    createFaq.mockRejectedValueOnce(new ApiValidationError('Ongeldig', { answer_html: ['Vul een antwoord in.'] }));
    const { wrapper, router } = await mountScreen(FaqView, '/app/faq/:id?', '/app/faq/nieuw');
    expect(getFaq).not.toHaveBeenCalled();
    await wrapper.find('#faq-form input').setValue(' Nieuwe vraag ');
    await wrapper.find('#faq-form select').setValue(PAYING);
    await wrapper.find('#faq-form').trigger('submit');
    await flushPromises();
    expect(createFaq).toHaveBeenCalledWith({
      question: 'Nieuwe vraag',
      category_id: PAYING,
      answer_html: '',
      sort_order: 0,
    });
    expect(wrapper.text()).toContain('Vul een antwoord in.');

    createFaq.mockResolvedValueOnce(detail({ id: 'new-id' }));
    await wrapper.find('#faq-form').trigger('submit');
    await flushPromises();
    expect(router.currentRoute.value.path).toBe('/app/faq/new-id');
    expect(showToast).toHaveBeenCalledWith('Vraag aangemaakt.');
  });

  it('asks before a new question is lost, not after it was created', async () => {
    const { wrapper, router } = await mountScreen(FaqView, '/app/faq/:id?', '/app/faq/nieuw');
    router.beforeEach(unsavedGuard);
    await wrapper.find('#faq-form input').setValue('Nieuwe vraag');
    const leaving = router.push('/app/faq');
    await flushPromises();
    expect(unsavedQuestion.value).toBe(true);
    answerUnsaved(false);
    await leaving;
    expect(router.currentRoute.value.path).toBe('/app/faq/nieuw');

    createFaq.mockResolvedValueOnce(detail({ id: 'new-id' }));
    await wrapper.find('#faq-form').trigger('submit');
    await flushPromises();
    expect(unsavedQuestion.value).toBe(false);
    expect(router.currentRoute.value.path).toBe('/app/faq/new-id');
    wrapper.unmount();
  });

  it('sends only changed fields and nothing when nothing changed', async () => {
    const { wrapper } = await mountScreen(FaqView, '/app/faq/:id?', `/app/faq/${Q1}`);
    expect(wrapper.text()).toContain('/faq/#hoe-meld-ik-me-aan');
    await wrapper.find('#faq-form').trigger('submit');
    await flushPromises();
    expect(updateFaq).not.toHaveBeenCalled();

    updateFaq.mockResolvedValueOnce(detail({ sort_order: 3 }));
    await wrapper.findAll('#faq-form input').at(-1)?.setValue('3');
    await wrapper.find('#faq-form').trigger('submit');
    await flushPromises();
    expect(updateFaq).toHaveBeenCalledWith(Q1, { sort_order: 3 });
  });

  it('deletes a question after confirmation', async () => {
    deleteFaq.mockResolvedValue(undefined);
    const { wrapper, router } = await mountScreen(FaqView, '/app/faq/:id?', `/app/faq/${Q1}`);
    await confirmDelete(wrapper);
    expect(deleteFaq).toHaveBeenCalledWith(Q1);
    expect(router.currentRoute.value.path).toBe('/app/faq');
  });

  it('shows a load error of one question', async () => {
    getFaq.mockRejectedValueOnce(new ApiError(404, 'Weg'));
    const { wrapper } = await mountScreen(FaqView, '/app/faq/:id?', `/app/faq/${Q1}`);
    expect(wrapper.text()).toContain('Opnieuw');
  });

  it('asks for a category first when there is none', async () => {
    getFaqOverview.mockResolvedValue({ categories: [], questions: [] });
    const { wrapper, router } = await mountScreen(FaqView, '/app/faq/:id?', '/app/faq/nieuw');
    expect(wrapper.text()).toContain('Maak eerst een categorie aan');
    await button(wrapper, 'Categorieën').trigger('click');
    await flushPromises();
    expect(router.currentRoute.value.path).toBe('/app/faq/categorieen');
  });
});

describe('FaqCategoriesView', () => {
  beforeEach(() => {
    getFaqOverview.mockResolvedValue({ categories, questions });
  });
  afterEach(() => {
    vi.clearAllMocks();
    document.body.innerHTML = '';
  });

  it('creates and changes a category', async () => {
    createFaqCategory.mockResolvedValue({ id: 'new-id', name: 'Reizen', sort_order: 30, question_count: 0 });
    const { wrapper, router } = await mountScreen(
      FaqCategoriesView,
      '/app/faq/categorieen/:id?',
      '/app/faq/categorieen/nieuw',
    );
    const inputs = wrapper.findAll('#faq-category-form input');
    await inputs[0]?.setValue(' Reizen ');
    await inputs[1]?.setValue('30');
    await wrapper.find('#faq-category-form').trigger('submit');
    await flushPromises();
    expect(createFaqCategory).toHaveBeenCalledWith({ name: 'Reizen', sort_order: 30 });
    expect(router.currentRoute.value.path).toBe('/app/faq/categorieen/new-id');

    updateFaqCategory.mockResolvedValue(categories[0]);
    await router.push(`/app/faq/categorieen/${GENERAL}`);
    await flushPromises();
    await wrapper.find('#faq-category-form').trigger('submit');
    await flushPromises();
    expect(updateFaqCategory).toHaveBeenCalledWith(GENERAL, { name: 'Algemeen', sort_order: 10 });
    expect(showToast).toHaveBeenCalledWith('Categorie opgeslagen.');
  });

  it('shows why a category with questions stays, and goes back to the questions', async () => {
    deleteFaqCategory.mockRejectedValueOnce(
      new ApiValidationError('Ongeldig', { category: ['Deze categorie heeft nog vragen.'] }),
    );
    const { wrapper, router } = await mountScreen(
      FaqCategoriesView,
      '/app/faq/categorieen/:id?',
      `/app/faq/categorieen/${GENERAL}`,
    );
    await confirmDelete(wrapper);
    expect(wrapper.text()).toContain('Deze categorie heeft nog vragen.');

    deleteFaqCategory.mockResolvedValueOnce(undefined);
    await confirmDelete(wrapper);
    expect(router.currentRoute.value.path).toBe('/app/faq/categorieen');

    await button(wrapper, 'Vragen').trigger('click');
    await flushPromises();
    expect(router.currentRoute.value.path).toBe('/app/faq');
  });

  it('shows a load error with a retry', async () => {
    getFaqOverview.mockRejectedValueOnce(new ApiError(500, 'Kapot'));
    const { wrapper } = await mountScreen(FaqCategoriesView, '/app/faq/categorieen/:id?', '/app/faq/categorieen');
    await button(wrapper, 'Opnieuw proberen').trigger('click');
    await flushPromises();
    expect(getFaqOverview).toHaveBeenCalledTimes(2);
  });
});
