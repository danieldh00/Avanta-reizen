import type { BadgeTone, DataColumn, NavGroup, SelectOption } from '@/components';

/** Sample data for the component showcase (development only); fictional trips and people. */
export interface SampleTrip {
  id: string;
  title: string;
  destination: string;
  type: string;
  departure: string;
  returnDate: string;
  guide: string;
  booked: number;
  capacity: number;
  priceCents: number;
  status: 'gepubliceerd' | 'concept' | 'vol' | 'bijna-vol';
}

export const STATUS: Record<SampleTrip['status'], { label: string; tone: BadgeTone }> = {
  gepubliceerd: { label: 'Gepubliceerd', tone: 'success' },
  concept: { label: 'Concept', tone: 'outline' },
  vol: { label: 'Vol', tone: 'danger' },
  'bijna-vol': { label: 'Bijna vol', tone: 'warning' },
};

const trip = (
  id: string,
  title: string,
  destination: string,
  type: string,
  dates: [string, string],
  guide: string,
  booking: [number, number],
  priceCents: number,
  status: SampleTrip['status'],
): SampleTrip => ({
  id,
  title,
  destination,
  type,
  departure: dates[0],
  returnDate: dates[1],
  guide,
  booked: booking[0],
  capacity: booking[1],
  priceCents,
  status,
});

export const TRIPS: SampleTrip[] = [
  trip(
    '1',
    'Kamperen in de Noorse fjorden',
    'Noorwegen',
    'kamperen',
    ['2027-07-11', '2027-07-25'],
    'Anne de Vries',
    [13, 15],
    124500,
    'gepubliceerd',
  ),
  trip(
    '2',
    'Trektocht door de Dolomieten',
    'Italië',
    'jongeren',
    ['2027-07-18', '2027-07-31'],
    'Ruben Bakker',
    [15, 15],
    109500,
    'vol',
  ),
  trip(
    '3',
    'Rondreis Jordanië',
    'Jordanië',
    'verre-reis',
    ['2027-04-02', '2027-04-14'],
    'Esther Mulder',
    [9, 14],
    189000,
    'gepubliceerd',
  ),
  trip(
    '4',
    'Kanoën in Zweden',
    'Zweden',
    'jeugd',
    ['2027-07-25', '2027-08-07'],
    'Thomas Visser',
    [6, 15],
    89500,
    'gepubliceerd',
  ),
  trip(
    '5',
    'Wandelen op Madeira',
    'Portugal',
    'plus',
    ['2027-05-09', '2027-05-19'],
    'Marieke Smit',
    [12, 14],
    137500,
    'bijna-vol',
  ),
  trip(
    '6',
    'Avontuur in Schotland',
    'Verenigd Koninkrijk',
    'jongeren',
    ['2027-08-01', '2027-08-14'],
    'Jelle de Boer',
    [0, 15],
    115000,
    'concept',
  ),
  trip(
    '7',
    'Zon en bergen in Slovenië',
    'Slovenië',
    'kamperen',
    ['2027-07-17', '2027-07-30'],
    'Lotte Jansen',
    [11, 15],
    98500,
    'gepubliceerd',
  ),
  trip(
    '8',
    'Roadtrip IJsland',
    'IJsland',
    'verre-reis',
    ['2027-06-30', '2027-07-13'],
    'Daan Hendriks',
    [14, 15],
    215000,
    'bijna-vol',
  ),
];

export const TRIP_TYPES: SelectOption[] = [
  { value: 'kamperen', label: 'Kamperen' },
  { value: 'jeugd', label: 'Jeugd' },
  { value: 'jongeren', label: 'Jongeren' },
  { value: 'plus', label: 'Plus' },
  { value: 'verre-reis', label: 'Verre reis' },
];

export const COLUMNS: DataColumn<SampleTrip>[] = [
  { key: 'title', label: 'Reis', sortable: true, value: (row) => row.title },
  { key: 'departure', label: 'Vertrek', sortable: true, value: (row) => row.departure },
  { key: 'guide', label: 'Reisleider', priority: 'low', value: (row) => row.guide },
  { key: 'booked', label: 'Bezetting', value: (row) => `${String(row.booked)}/${String(row.capacity)}` },
  { key: 'price', label: 'Prijs', priority: 'low', align: 'end', value: (row) => row.priceCents },
  { key: 'status', label: 'Status', value: (row) => STATUS[row.status].label },
];

export const NAV_GROUPS: NavGroup[] = [
  { items: [{ label: 'Overzicht', to: '/', icon: 'home' }] },
  {
    title: 'Boekingen',
    items: [
      { label: 'Aanmeldingen', to: '/', icon: 'clipboard' },
      { label: 'Berichten', to: '/', icon: 'mail', count: 3 },
      { label: 'Deelnemers', to: '/', icon: 'users' },
      { label: 'Betalingen', to: '/', icon: 'euro' },
    ],
  },
  {
    title: 'Reisaanbod',
    items: [
      { label: 'Reizen', to: '/componenten', icon: 'location' },
      { label: 'Reistypes en landen', to: '/', icon: 'label' },
      { label: 'Reisleiders', to: '/', icon: 'user' },
    ],
  },
];
