// Runs before every test file. jsdom has no layout, so a Range lacks the two measuring methods a browser has. The text
// editor calls them in an animation frame after focus; without them that late error fails whichever test is running.
if (typeof Range !== 'undefined' && !('getClientRects' in Range.prototype)) {
  Object.assign(Range.prototype, {
    getBoundingClientRect: () => new DOMRect(0, 0, 0, 0),
    getClientRects: () => [],
  });
}
