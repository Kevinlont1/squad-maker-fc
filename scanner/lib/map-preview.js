// Pure vertaling van extractPreview() naar wat de app opslaat. Testbaar zonder browser.

const { toPositionCode } = require('./positions');
const { STAT_KEYS } = require('./map-player');

function mapCard(card) {
  if (!card || !Array.isArray(card.attributes) || card.attributes.length < 6) return null;
  const stats = {};
  STAT_KEYS.forEach((key, i) => { stats[key] = Math.max(1, Math.min(99, Math.round(card.attributes[i]))); });
  return {
    overall_rating: card.rating,
    ...stats,
    positions: [...new Set((card.positions || []).map(toPositionCode).filter(Boolean))],
    weak_foot: card.weakFoot,
    skill_moves: card.skillMoves,
    playstyles: card.playStyles,
    playstyles_plus: card.playStylesPlus,
  };
}

function mapPreview(raw) {
  const base = mapCard(raw.base);
  const levels = (raw.levels || []).map(mapCard);
  if (!base || !levels.length || levels.some((l) => l === null)) return null;
  return { base, levels, final: levels[levels.length - 1] };
}

module.exports = { mapPreview, mapCard };
