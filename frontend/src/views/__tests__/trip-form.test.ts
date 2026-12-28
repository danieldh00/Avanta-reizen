import { describe, expect, it } from 'vitest';
import type { TripDetail } from '@/api/trips';
import { changedFields, emptyTripForm, placesText, tripForm, tripInput } from '../trips/tripForm';

const TRIP: TripDetail = {
  id: 't1',
  slug: 'ijsland-2027',
  title: 'IJsland',
  trip_code: null,
  departure_date: '2027-07-10',
  price_cents: 189500,
  capacity: null,
  booked: 0,
  fully_booked: false,
  full: false,
  published: false,
  guide: null,
  tagline: '',
  summary: '',
  body_html: '<p>Dag 1</p>',
  duration_label: '',
  duration_days: 15,
  old_price_cents: null,
  offer_until: null,
  extra_costs_cents: null,
  deposit_cents: null,
  price_note: '',
  status_label: '',
  guaranteed: false,
  is_new: false,
  categories: [
    { id: 'a', name: 'Kamperen', kind: 'type' },
    { id: 'b', name: 'IJsland', kind: 'bestemming' },
  ],
  hero: null,
  card: null,
  gallery_title: '',
  gallery_subtitle: '',
  gallery: [],
  updated_at: '2026-12-12T09:00:00+00:00',
};

describe('tripForm', () => {
  it('finds no changes in an untouched form, whatever the order of the categories', () => {
    const form = tripForm(TRIP);
    form.category_ids.reverse();
    expect(changedFields(form, TRIP)).toEqual({});
  });

  it('sends empty values as null and keeps a wrong number as text for the server', () => {
    const form = {
      ...tripForm(TRIP),
      duration_days: '',
      capacity: '12a',
      offer_until: '2027-03-01',
      trip_code: ' IJS ',
    };
    expect(changedFields(form, TRIP)).toEqual({
      duration_days: null,
      capacity: '12a',
      offer_until: '2027-03-01',
      trip_code: 'IJS',
    });
  });

  it('sends the trip text only when it changed', () => {
    const form = { ...tripForm(TRIP), body_html: '<p>Dag 1</p><p>Dag 2</p>\n' };
    expect(changedFields(form, TRIP)).toEqual({ body_html: '<p>Dag 1</p><p>Dag 2</p>' });
    expect(changedFields({ ...tripForm(TRIP), body_html: ' <p>Dag 1</p> ' }, TRIP)).toEqual({});
  });

  it('starts a new trip empty and offline', () => {
    const input = tripInput(emptyTripForm());
    expect(input).toMatchObject({ title: '', published: false, guide_id: null, offer_until: null, capacity: null });
    expect(input.category_ids).toEqual([]);
  });
});

describe('placesText', () => {
  it('names the places, or only the bookings without a number of places', () => {
    expect(placesText({ booked: 12, capacity: 15 })).toBe('12 van 15 plaatsen bezet');
    expect(placesText({ booked: 0, capacity: null })).toBe('0 aanmeldingen');
    expect(placesText({ booked: 1, capacity: null })).toBe('1 aanmelding');
  });
});
