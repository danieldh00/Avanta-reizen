import { describe, expect, it } from 'vitest';
import type { PostDetail } from '@/api/posts';
import { localParts, postChanged, postForm, postInput } from '../blog/postForm';

const POST = {
  state: {
    title: 'Terug',
    intro: '',
    excerpt: '',
    image_media_id: null,
    seo_title: '',
    seo_description: '',
    post_date: '2027-07-01T07:30:00+00:00',
    blocks: [],
  },
} as unknown as PostDetail;

describe('post form', () => {
  it('shows a moment as day and time in Amsterdam, summer and winter', () => {
    expect(localParts('2027-07-01T07:30:00+00:00')).toEqual({ day: '2027-07-01', time: '09:30' });
    expect(localParts('2027-01-31T23:15:00+00:00')).toEqual({ day: '2027-02-01', time: '00:15' });
    expect(localParts(null)).toEqual({ day: '', time: '' });
  });

  it('sends the day and time as local time, empty without a day', () => {
    const form = postForm(POST);
    expect(postInput(form).post_date).toBe('2027-07-01T09:30');
    expect(postChanged(form, POST)).toBe(false);
    expect(postInput({ ...form, time: ' ' }).post_date).toBe('2027-07-01T00:00');
    expect(postInput({ ...form, day: '' }).post_date).toBe('');
    expect(postChanged({ ...form, day: '' }, POST)).toBe(true);
  });
});
