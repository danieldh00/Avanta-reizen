/**
 * Line icons of the component library (24x24, stroked). Each icon is a list of SVG path data so AppIcon can render it
 * without v-html. Add an icon here instead of inlining an SVG in a view.
 */
const circle = (cx: number, cy: number, radius: number): string =>
  `M${String(cx - radius)} ${String(cy)}a${String(radius)} ${String(radius)} 0 1 0 ${String(radius * 2)} 0a${String(radius)} ${String(radius)} 0 1 0 ${String(-radius * 2)} 0`;

export const ICONS = {
  home: ['M3 11 12 4l9 7', 'M5 10v10h14V10'],
  clipboard: ['M8 4H6v17h12V4h-2', 'M9 4h6v3H9z', 'M9 12h6M9 16h4'],
  mail: ['M3 5h18v14H3z', 'm3 7 9 6 9-6'],
  users: [
    circle(9, 8, 3.5),
    'M2.5 20c.8-3.5 3.3-5.5 6.5-5.5s5.7 2 6.5 5.5',
    'M16 4.6a3.5 3.5 0 0 1 0 6.8M18 14.8c1.8.8 3 2.5 3.5 5.2',
  ],
  list: ['M9 6h11M9 12h11M9 18h11', 'M4 6h1M4 12h1M4 18h1'],
  euro: ['M17 6.5A6.5 6.5 0 1 0 17 17.5', 'M4 10h9M4 14h9'],
  location: ['M12 21s-7-6.2-7-11.5a7 7 0 0 1 14 0C19 14.8 12 21 12 21z', circle(12, 9.5, 2.5)],
  label: ['M3 12V4h8l10 10-8 8z', circle(7.5, 8.5, 1.3)],
  user: [circle(12, 8, 4), 'M4 21c1-4.2 4-6.5 8-6.5s7 2.3 8 6.5'],
  calendar: ['M3 5h18v16H3z', 'M3 10h18M8 3v4M16 3v4'],
  information: [circle(12, 12, 9), 'M12 11v6M12 7.5v.5'],
  menu: ['M4 7h16M4 12h16M4 17h16'],
  image: ['M3 5h18v14H3z', circle(9, 10, 1.8), 'm21 16-5-5-9 8'],
  settings: [circle(12, 12, 3), 'M12 2v3M12 19v3M2 12h3M19 12h3M4.9 4.9 7 7M17 17l2.1 2.1M4.9 19.1 7 17M17 7l2.1-2.1'],
  search: [circle(11, 11, 6.5), 'm20 20-4.2-4.2'],
  close: ['M6 6l12 12M18 6 6 18'],
  plus: ['M12 5v14M5 12h14'],
  download: ['M12 4v11M7 10l5 5 5-5', 'M5 20h14'],
  filter: ['M4 5h16l-6 7.5V19l-4 1.5v-8z'],
  trash: ['M4 7h16M10 11v6M14 11v6', 'M6 7l1 13h10l1-13M9 7V4h6v3'],
  back: ['M15 5l-7 7 7 7'],
  forward: ['M9 5l7 7-7 7'],
  chevronDown: ['m6 9 6 6 6-6'],
  chevronUp: ['m6 15 6-6 6 6'],
  check: ['m5 12 5 5 9-10'],
  warning: ['M12 3 2 20h20z', 'M12 10v4M12 17v.5'],
  lock: ['M5 11h14v10H5z', 'M8 11V8a4 4 0 0 1 8 0v3', 'M12 15v2'],
} as const satisfies Record<string, readonly string[]>;

export type IconName = keyof typeof ICONS;
