import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import { formatAmount, formatDate, formatDateTime, formatEuro, parseEuroToCents } from '../format';
import MoneyInput from '../MoneyInput.vue';
import { expectNoAxeViolations } from './axe';

describe('format', () => {
  it('formats cents as Dutch euros', () => {
    expect(formatAmount(124500)).toBe('1.245,00');
    expect(formatEuro(995)).toBe('€ 9,95');
  });

  it.each([
    ['1.245,50', 124550],
    ['1245,5', 124550],
    ['€ 12', 1200],
    ['12.5', 1250],
    ['1.245', 124500],
    ['0,99', 99],
    ['-12.50', -1250],
    ['-12,50', -1250],
    ['−12,50', -1250],
    ['-1.250', -125000],
    ['1.799,-', 179900],
    ['€ 25,--', 2500],
    ['1.245.500,50', 124550050],
  ])('parses %s to %i cents', (input, cents) => {
    expect(parseEuroToCents(input)).toBe(cents);
  });

  it('returns null for empty and NaN for nonsense', () => {
    expect(parseEuroToCents('  ')).toBeNull();
    expect(parseEuroToCents('twaalf')).toBeNaN();
    expect(parseEuroToCents('1,234')).toBeNaN();
    expect(parseEuroToCents('1.245.50')).toBeNaN();
    expect(parseEuroToCents('12.3456')).toBeNaN();
    expect(parseEuroToCents(',-')).toBeNaN();
  });

  it('shows UTC times in Amsterdam', () => {
    expect(formatDate('2027-07-10T22:30:00Z')).toBe('11 jul 2027');
    expect(formatDateTime('2027-01-01T15:42:00Z')).toBe('1 jan 2027, 16:42');
  });
});

describe('MoneyInput', () => {
  it('shows cents as euros and stores the typed amount in cents', async () => {
    const wrapper = mount(MoneyInput, { props: { label: 'Reissom', modelValue: 124500 } });
    const input = wrapper.find('input');
    expect(input.element.value).toBe('1.245,00');
    await input.setValue('1.300,5');
    await input.trigger('blur');
    expect(wrapper.emitted('update:modelValue')?.at(-1)).toEqual([130050]);
    expect(input.element.value).toBe('1.300,50');
    await expectNoAxeViolations(wrapper);
  });

  it('keeps the value and shows a message for input that is not an amount', async () => {
    const wrapper = mount(MoneyInput, { props: { label: 'Reissom', modelValue: 100 } });
    const input = wrapper.find('input');
    await input.setValue('veel');
    await input.trigger('keydown', { key: 'Enter' });
    expect(wrapper.emitted('update:modelValue')).toBeUndefined();
    expect(wrapper.emitted('update:invalid')?.at(-1)).toEqual([true]);
    expect(wrapper.text()).toContain('Vul een bedrag in');
    expect(input.attributes('aria-invalid')).toBe('true');
    await input.setValue('2,50');
    await input.trigger('blur');
    expect(wrapper.emitted('update:invalid')?.at(-1)).toEqual([false]);
    expect(wrapper.emitted('update:modelValue')?.at(-1)).toEqual([250]);
  });

  it('keeps invalid after unmounting and shows an empty field with the message when mounted while invalid', async () => {
    const wrapper = mount(MoneyInput, { props: { label: 'Reissom', modelValue: 100 } });
    await wrapper.find('input').setValue('veel');
    await wrapper.find('input').trigger('blur');
    const emitted = wrapper.emitted('update:invalid') ?? [];
    wrapper.unmount();
    expect(emitted.at(-1)).toEqual([true]);
    const again = mount(MoneyInput, { props: { label: 'Reissom', modelValue: 100, invalid: true } });
    expect(again.text()).toContain('Vul een bedrag in');
    expect((again.find('input').element as HTMLInputElement).value).toBe('');
    expect(again.find('input').attributes('aria-invalid')).toBe('true');
  });

  it('clears the message when the parent sets a new amount', async () => {
    const wrapper = mount(MoneyInput, { props: { label: 'Reissom', modelValue: 100 } });
    await wrapper.find('input').setValue('veel');
    await wrapper.find('input').trigger('blur');
    await wrapper.setProps({ modelValue: 700 });
    expect(wrapper.text()).not.toContain('Vul een bedrag in');
    expect(wrapper.find('input').element.value).toBe('7,00');
    expect(wrapper.emitted('update:invalid')?.at(-1)).toEqual([false]);
  });

  it('clears to null and follows a new model value', async () => {
    const wrapper = mount(MoneyInput, { props: { label: 'Reissom', modelValue: null } });
    expect(wrapper.find('input').element.value).toBe('');
    await wrapper.setProps({ modelValue: 500 });
    expect(wrapper.find('input').element.value).toBe('5,00');
    await wrapper.find('input').setValue('');
    await wrapper.find('input').trigger('blur');
    expect(wrapper.emitted('update:modelValue')?.at(-1)).toEqual([null]);
  });
});
