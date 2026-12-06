// Draait IN de EA webapp (via page.evaluate). Vraagt EA's eigen preview op van
// wat een evolution met één speler doet: de complete kaart na elk level.
// Dit is hetzelfde verzoek als wanneer je in de webapp een speler aantikt bij
// een evolution. Er wordt niets gestart.
//
// Moet op zichzelf staan (geen imports/closures).

/* global services */
async function extractPreview([slotId, itemId]) {
  if (typeof services === 'undefined' || !services.Academy) return { ok: false, error: 'NOT_READY' };

  const safe = (fn, fallback) => {
    try {
      const value = fn();
      return value === undefined ? fallback : value;
    } catch (e) {
      return fallback;
    }
  };
  const response = await new Promise((resolve) => {
    const timer = setTimeout(() => resolve({ timeout: true }), 30000);
    services.Academy.getSlotPreview(slotId, itemId).observe(this, (sender, r) => {
      clearTimeout(timer);
      resolve(r);
    });
  });
  if (response.timeout) return { ok: false, error: 'TIMEOUT' };
  const slot = response.success && response.data ? response.data.updatedSlot : null;
  if (!slot) return { ok: false, error: 'REQUEST_FAILED', status: response.status };

  const card = (player) => (player ? {
    rating: player.rating,
    attributes: safe(() => player.getAttributes(), null),
    positions: player.possiblePositions || [],
    weakFoot: safe(() => player.getWeakFoot(), null),
    skillMoves: safe(() => player.getSkillMoves(), null),
    playStyles: safe(() => player.getNumBasicPlayStyles(), null),
    playStylesPlus: safe(() => player.getNumPlusPlayStyles(), null),
  } : null);

  return {
    ok: true,
    base: card(slot.player),
    levels: (slot.levels || []).map((level) => card(level.boostedPlayer)),
  };
}

module.exports = { extractPreview };
