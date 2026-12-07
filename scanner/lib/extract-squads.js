// Draait IN de EA webapp (via page.evaluate). Leest je opgeslagen squads uit:
// naam, formatie, rating, chemistry, manager, basis-11 (met positie en chemistry per
// speler), wissels en reserves. Alleen lezen: er wordt niets opgeslagen of gewijzigd.
//
// Moet op zichzelf staan (geen imports/closures).

/* global services, repositories */
async function extractSquads(options) {
  if (typeof services === 'undefined' || !services.Squad || !repositories.Squad) {
    return { ok: false, error: 'NOT_READY' };
  }
  const delayMs = (options && options.delayMs) ?? 700;
  const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));
  const observe = (observable) => new Promise((resolve) => {
    const timer = setTimeout(() => resolve({ timeout: true }), 30000);
    observable.observe(this, (sender, response) => {
      clearTimeout(timer);
      resolve(response);
    });
  });
  const safe = (fn, fallback) => {
    try {
      const value = fn();
      return value === undefined ? fallback : value;
    } catch (e) {
      return fallback;
    }
  };
  const itemId = (slot) => {
    const item = slot && (slot.item || slot._item);
    return item && item.id > 0 ? String(item.id) : null;
  };

  // Namen van land/competitie (voor de manager) uit de vertalingen van de webapp; de
  // sleutels bevatten het speljaar, dat zoeken we op met de eerste manager.
  const localize = (key) => {
    try {
      const value = services.Localization.localize(key);
      return value && value[0] !== '*' ? value : null;
    } catch (e) {
      return null;
    }
  };
  let year = null;
  const leagueName = (leagueId) => {
    if (year === null) {
      const now = new Date().getFullYear();
      year = [now + 1, now, now + 2, now - 1].find((y) => localize(`global.leagueFull.${y}.league${leagueId}`)) || now + 1;
    }
    return localize(`global.leagueFull.${year}.league${leagueId}`);
  };
  const manager = (squad) => {
    const raw = safe(() => squad.getManager(), null);
    const item = raw && (raw.item || raw._item || raw);
    if (!item || !(item.id > 0)) return null;
    return {
      itemId: String(item.id),
      name: safe(() => item._staticData.name, null) || safe(() => item.getStaticData().name, null),
      nationId: item.nationId ?? null,
      leagueId: item.leagueId ?? null,
      nationName: item.nationId ? localize(`search.nationName.nation${item.nationId}`) : null,
      leagueName: item.leagueId ? leagueName(item.leagueId) : null,
    };
  };

  // Verse data: de squad-cache van de webapp leegmaken (de webapp heeft hier zelf een functie voor).
  safe(() => services.Squad.resetSquadsCache(), null);

  const list = await observe(services.Squad.requestSquadList());
  if (list.timeout) return { ok: false, error: 'TIMEOUT' };
  if (!list.success) return { ok: false, error: 'REQUEST_FAILED', status: list.status };

  const squads = [];
  for (const summary of (list.data && list.data.squads) || []) {
    await sleep(delayMs);
    const full = await observe(services.Squad.requestSquadById(summary.getId()));
    const squad = full && full.success && full.data && full.data.squad ? full.data.squad : null;
    if (!squad) {
      squads.push({ id: summary.getId(), name: safe(() => summary.getName(), ''), error: true });
      continue;
    }

    const formation = safe(() => squad.getFormation(), null) || {};
    const uniquePositions = formation.uniquePositions || [];
    const slots = safe(() => squad.getSlots(), []) || [];
    const captain = safe(() => squad.getCaptain(), null);

    squads.push({
      id: squad.getId(),
      name: safe(() => squad.getName(), ''),
      isActive: safe(() => squad.isActive(), false),
      formation: { id: formation.id ?? null, code: formation.name || null, name: formation.displayName || null },
      rating: safe(() => squad.getRating(), null),
      chemistry: safe(() => squad.getChemistry(), null),
      starRating: safe(() => squad.getStarRating(), null),
      captainItemId: captain ? String(captain.id || captain) : null,
      manager: manager(squad),
      starters: slots.slice(0, 11).map((slot, index) => ({
        index,
        position: (slot.position && slot.position.typeName) || null,
        uniquePosition: uniquePositions[index] ?? safe(() => slot.getUniquePosition(), null),
        itemId: itemId(slot),
        chemistry: safe(() => squad.getSlotChemistry(index), null),
      })),
      subs: (safe(() => squad.getSubPlayers(), []) || []).map(itemId).filter(Boolean),
      reserves: (safe(() => squad.getReservePlayers(), []) || []).map(itemId).filter(Boolean),
    });
  }

  return { ok: true, activeSquadId: list.data.activeSquadId ?? null, squads };
}

module.exports = { extractSquads };
