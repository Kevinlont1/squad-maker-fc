const test = require('node:test');
const assert = require('node:assert/strict');
const { mapPreview } = require('../lib/map-preview');

// Echte preview: Eriksson in Semiconductor.
const card = (rating, attributes, extra = {}) => ({ rating, attributes, positions: [5], weakFoot: 3, skillMoves: 2, playStyles: 4, playStylesPlus: 0, ...extra });
const raw = {
  ok: true,
  base: card(83, [54, 46, 72, 66, 84, 82]),
  levels: [card(86, [54, 46, 72, 66, 85, 82], { weakFoot: 4, playStylesPlus: 1 }), card(86, [76, 46, 79, 70, 86, 84], { weakFoot: 4, playStylesPlus: 1 })],
};

test('preview: basis, levels en eindkaart', () => {
  const preview = mapPreview(raw);
  assert.equal(preview.base.overall_rating, 83);
  assert.equal(preview.levels.length, 2);
  assert.deepEqual(preview.final, {
    overall_rating: 86, pace: 76, shooting: 46, passing: 79, dribbling: 70, defending: 86, physical: 84,
    positions: ['CB'], weak_foot: 4, skill_moves: 2, playstyles: 4, playstyles_plus: 1,
  });
});

test('preview: onvolledige data geeft null', () => {
  assert.equal(mapPreview({ ...raw, levels: [] }), null);
  assert.equal(mapPreview({ ...raw, levels: [card(86, [1, 2])] }), null);
});
