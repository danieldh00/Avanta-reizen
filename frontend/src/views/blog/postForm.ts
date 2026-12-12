import type { PostDetail, PostStateInput } from '@/api/posts';

/**
 * Helpers of the Blog screen: the form of a post (the post date split in a day and a time in Amsterdam), whether it
 * changed, and the state to send.
 */

export type PostForm = Omit<PostStateInput, 'post_date'> & { day: string; time: string };

const AMSTERDAM = new Intl.DateTimeFormat('en-CA', {
  timeZone: 'Europe/Amsterdam',
  year: 'numeric',
  month: '2-digit',
  day: '2-digit',
  hour: '2-digit',
  minute: '2-digit',
  hourCycle: 'h23',
});

/** An ISO moment as day ("2027-03-01") and time ("09:30") in Amsterdam; empty for null. */
export function localParts(iso: string | null): { day: string; time: string } {
  if (iso === null) return { day: '', time: '' };
  const parts = Object.fromEntries(AMSTERDAM.formatToParts(new Date(iso)).map((part) => [part.type, part.value]));
  return {
    day: `${parts.year ?? ''}-${parts.month ?? ''}-${parts.day ?? ''}`,
    time: `${parts.hour ?? ''}:${parts.minute ?? ''}`,
  };
}

/** The form filled from the editable state of a post. */
export function postForm(post: PostDetail): PostForm {
  // A JSON copy: the post may be a reactive proxy, which structuredClone refuses.
  const { post_date: postDate, ...rest } = JSON.parse(JSON.stringify(post.state)) as PostDetail['state'];
  return { ...rest, ...localParts(postDate) };
}

/** The state to send: the day and time as local time ("2027-03-01T09:30"); no day = '' (the moment of publishing). */
export function postInput(form: PostForm): PostStateInput {
  const { day, time, ...rest } = form;
  return { ...rest, post_date: day === '' ? '' : `${day}T${time.trim() === '' ? '00:00' : time.trim()}` };
}

/** Whether the form differs from what the post holds now (concept or published). */
export function postChanged(form: PostForm, post: PostDetail): boolean {
  return JSON.stringify(postInput(form)) !== JSON.stringify(postInput(postForm(post)));
}
