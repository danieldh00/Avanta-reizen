import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import MultiSelect from '../MultiSelect.vue';
import { expectNoAxeViolations } from './axe';

const COUNTRIES = [
  { value: 'no', label: 'Noorwegen' },
  { value: 'se', label: 'Zweden' },
  { value: 'fi', label: 'Finland' },
  { value: 'is', label: 'IJsland' },
];

function boxes(wrapper: ReturnType<typeof mount>) {
  return wrapper.findAll<HTMLInputElement>('.multi-select__option input');
}

describe('MultiSelect', () => {
  it('shows the chosen values as chips and adds a value in the order chosen', async () => {
    const wrapper = mount(MultiSelect, {
      props: { label: 'Landen', options: COUNTRIES, modelValue: ['se'], help: 'Kies er een paar' },
    });
    expect(wrapper.find('.multi-select__chosen').text()).toContain('Zweden');
    expect(boxes(wrapper)[1]?.element.checked).toBe(true);

    await boxes(wrapper)[0]?.trigger('change');
    expect(wrapper.emitted('update:modelValue')?.[0]).toEqual([['se', 'no']]);
    await expectNoAxeViolations(wrapper);
  });

  it('removes a value with its chip button or by unticking it', async () => {
    const wrapper = mount(MultiSelect, { props: { label: 'Landen', options: COUNTRIES, modelValue: ['se', 'no'] } });
    const remove = wrapper.find('.multi-select__remove');
    expect(remove.attributes('aria-label')).toBe('Zweden weghalen');
    await remove.trigger('click');
    expect(wrapper.emitted('update:modelValue')?.[0]).toEqual([['no']]);

    await wrapper.setProps({ modelValue: ['se', 'no'] });
    await boxes(wrapper)[0]?.trigger('change');
    expect(wrapper.emitted('update:modelValue')?.[1]).toEqual([['se']]);
  });

  it('filters on the search text, case-insensitive, and says when nothing matches', async () => {
    const wrapper = mount(MultiSelect, { props: { label: 'Landen', options: COUNTRIES, modelValue: [] } });
    await wrapper.find('input[type="search"]').setValue('  ijs ');
    expect(wrapper.findAll('.multi-select__option').map((option) => option.text())).toEqual(['IJsland']);

    await wrapper.find('input[type="search"]').setValue('xyz');
    expect(wrapper.text()).toContain('Niets gevonden.');
  });

  it('chooses the first match with Enter and never sends the form around it', async () => {
    const wrapper = mount(MultiSelect, { props: { label: 'Landen', options: COUNTRIES, modelValue: ['no'] } });
    const enter = () => {
      const event = new KeyboardEvent('keydown', { key: 'Enter', cancelable: true });
      wrapper.get('input[type="search"]').element.dispatchEvent(event);
      return event.defaultPrevented;
    };
    expect(enter()).toBe(true);
    expect(wrapper.emitted('update:modelValue')).toBeUndefined();
    await wrapper.get('input[type="search"]').setValue('zwe');
    expect(enter()).toBe(true);
    expect(wrapper.emitted('update:modelValue')).toEqual([[['no', 'se']]]);
  });

  it('shows only the first matches and how many more there are', () => {
    const wrapper = mount(MultiSelect, { props: { label: 'Landen', options: COUNTRIES, modelValue: [], shown: 2 } });
    expect(boxes(wrapper)).toHaveLength(2);
    expect(wrapper.text()).toContain('Nog 2 meer; zoek verder.');
  });

  it('disables further boxes at the maximum and shows an unknown value by itself', async () => {
    const wrapper = mount(MultiSelect, {
      props: { label: 'Landen', options: COUNTRIES, modelValue: ['se', 'weg'], max: 2, error: 'Te veel' },
    });
    expect(wrapper.find('.multi-select__chosen').text()).toContain('weg');
    expect(boxes(wrapper)[0]?.element.disabled).toBe(true);
    expect(boxes(wrapper)[1]?.element.disabled).toBe(false);
    expect(wrapper.find('input[type="search"]').attributes('aria-invalid')).toBe('true');

    await boxes(wrapper)[0]?.trigger('change');
    expect(wrapper.emitted('update:modelValue')).toBeUndefined();
  });
});
