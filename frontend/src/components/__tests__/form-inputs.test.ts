import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import CheckboxInput from '../CheckboxInput.vue';
import DateInput from '../DateInput.vue';
import EmailInput from '../EmailInput.vue';
import FormField from '../FormField.vue';
import { INCOMPLETE_DATE } from '../format';
import RadioGroup from '../RadioGroup.vue';
import SelectInput from '../SelectInput.vue';
import TextArea from '../TextArea.vue';
import TextInput from '../TextInput.vue';
import { expectNoAxeViolations } from './axe';

const OPTIONS = [
  { value: 'kamperen', label: 'Kamperen' },
  { value: 'jeugd', label: 'Jeugd' },
];

describe('FormField', () => {
  it('links label, help and error to the input', async () => {
    const wrapper = mount(FormField, {
      props: { label: 'Titel', help: 'Zoals op de site', error: 'Verplicht', required: true },
      slots: {
        default: `<template #default="field"><input :id="field.id" :aria-describedby="field.describedBy" :aria-invalid="field.invalid" /></template>`,
      },
    });
    const input = wrapper.find('input');
    const id = input.attributes('id') ?? '';
    expect(wrapper.find('label').attributes('for')).toBe(id);
    expect(input.attributes('aria-describedby')).toBe(`${id}-error ${id}-help`);
    expect(input.attributes('aria-invalid')).toBe('true');
    expect(wrapper.find('label').text()).toContain('*');
    await expectNoAxeViolations(wrapper);
  });

  it('has no describedby without help or error and can hide the label', () => {
    const wrapper = mount(FormField, {
      props: { label: 'Zoeken', hideLabel: true },
      slots: {
        default: `<template #default="field"><input :id="field.id" :aria-describedby="field.describedBy" /></template>`,
      },
    });
    expect(wrapper.find('input').attributes('aria-describedby')).toBeUndefined();
    expect(wrapper.find('label').classes()).toContain('visually-hidden');
  });
});

describe('Text inputs', () => {
  it('TextInput binds v-model and shows the error', async () => {
    const wrapper = mount(TextInput, { props: { label: 'Titel', modelValue: 'Noorwegen', error: 'Te lang' } });
    const input = wrapper.find('input');
    expect(input.element.value).toBe('Noorwegen');
    await input.setValue('Zweden');
    expect(wrapper.emitted('update:modelValue')?.[0]).toEqual(['Zweden']);
    expect(input.attributes('aria-invalid')).toBe('true');
    expect(wrapper.text()).toContain('Te lang');
    await expectNoAxeViolations(wrapper);
  });

  it('EmailInput asks for an e-mail address', async () => {
    const wrapper = mount(EmailInput, { props: { modelValue: '' } });
    expect(wrapper.find('input').attributes()).toMatchObject({ type: 'email', autocomplete: 'email' });
    expect(wrapper.find('label').text()).toBe('E-mailadres');
    await expectNoAxeViolations(wrapper);
  });

  it('TextArea binds v-model', async () => {
    const wrapper = mount(TextArea, { props: { label: 'Omschrijving', modelValue: '', rows: 6 } });
    await wrapper.find('textarea').setValue('Twee weken kamperen');
    expect(wrapper.emitted('update:modelValue')?.[0]).toEqual(['Twee weken kamperen']);
    expect(wrapper.find('textarea').attributes('rows')).toBe('6');
    await expectNoAxeViolations(wrapper);
  });

  it('DateInput uses the native date picker', async () => {
    const wrapper = mount(DateInput, { props: { label: 'Vertrek', modelValue: '2027-07-11', min: '2027-01-01' } });
    expect(wrapper.find('input').attributes()).toMatchObject({ type: 'date', min: '2027-01-01' });
    await wrapper.find('input').setValue('2027-07-12');
    expect(wrapper.emitted('update:modelValue')?.[0]).toEqual(['2027-07-12']);
    await expectNoAxeViolations(wrapper);
  });

  it('DateInput does not pass a half-filled date off as an empty one', async () => {
    const wrapper = mount(DateInput, { props: { label: 'Aanbieding tot', modelValue: '2027-07-11' } });
    const input = wrapper.find('input');
    const half = (badInput: boolean) => {
      Object.defineProperty(input.element, 'validity', { configurable: true, value: { badInput } });
    };
    half(true);
    input.element.value = '';
    await input.trigger('input');
    expect(wrapper.emitted('update:modelValue')?.at(-1)).toEqual([INCOMPLETE_DATE]);
    await wrapper.setProps({ modelValue: INCOMPLETE_DATE });
    expect(wrapper.text()).not.toContain('Vul de datum helemaal in.');
    await input.trigger('blur');
    expect(wrapper.text()).toContain('Vul de datum helemaal in.');
    half(false);
    await input.trigger('input');
    expect(wrapper.emitted('update:modelValue')?.at(-1)).toEqual(['']);
  });

  it('DateInput removes the half-typed parts when the date is emptied from outside', async () => {
    const wrapper = mount(DateInput, { props: { label: 'Van', modelValue: INCOMPLETE_DATE } });
    const input = wrapper.find('input').element;
    const written: string[] = [];
    Object.defineProperty(input, 'validity', { configurable: true, value: { badInput: true } });
    Object.defineProperty(input, 'value', {
      configurable: true,
      get: () => '',
      set: (value: string) => written.push(value),
    });
    await wrapper.setProps({ modelValue: '' });
    expect(written).toContain('');
    expect(wrapper.text()).not.toContain('Vul de datum helemaal in.');
  });
});

describe('Choices', () => {
  it('SelectInput shows the placeholder and options', async () => {
    const wrapper = mount(SelectInput, {
      props: { label: 'Reistype', options: OPTIONS, placeholder: 'Kies…', modelValue: '' },
    });
    expect(wrapper.findAll('option').map((option) => option.text())).toEqual(['Kies…', 'Kamperen', 'Jeugd']);
    await wrapper.find('select').setValue('jeugd');
    expect(wrapper.emitted('update:modelValue')?.[0]).toEqual(['jeugd']);
    await expectNoAxeViolations(wrapper);
  });

  it('RadioGroup is a fieldset with one choice', async () => {
    const wrapper = mount(RadioGroup, {
      props: { label: 'Zichtbaarheid', options: OPTIONS, modelValue: 'kamperen', error: 'Kies er één' },
    });
    expect(wrapper.find('legend').text()).toBe('Zichtbaarheid');
    const radios = wrapper.findAll('input');
    expect(radios[0]?.element.checked).toBe(true);
    await radios[1]?.setValue(true);
    expect(wrapper.emitted('update:modelValue')?.[0]).toEqual(['jeugd']);
    expect(wrapper.find('fieldset').attributes('aria-describedby')).toBeTruthy();
    await expectNoAxeViolations(wrapper);
  });

  it('CheckboxInput binds a boolean and links its note', async () => {
    const wrapper = mount(CheckboxInput, { props: { label: 'Toestemming', modelValue: false, error: 'Verplicht' } });
    await wrapper.find('input').setValue(true);
    expect(wrapper.emitted('update:modelValue')?.[0]).toEqual([true]);
    expect(wrapper.find('input').attributes('aria-describedby')).toBe(wrapper.find('p').attributes('id'));
    await expectNoAxeViolations(wrapper);
    const plain = mount(CheckboxInput, { props: { label: 'Nieuwsbrief' } });
    expect(plain.find('p').exists()).toBe(false);
  });
});
