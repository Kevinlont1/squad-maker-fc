// Pure vertaling van extractSquads() naar het scanformaat. Testbaar zonder browser.

const { toPositionCode } = require('./positions');

// Manager telt mee voor chemistry (land + competitie). Alleen leesbare namen bewaren.
function mapManager(raw) {
  if (!raw || !raw.itemId) return null;
  const text = (value) => (typeof value === 'string' && value.trim() && value[0] !== '*' ? value.trim() : null);
  return {
    ea_item_id: String(raw.itemId),
    name: text(raw.name),
    nation: text(raw.nationName),
    league: text(raw.leagueName),
  };
}

function mapSquad(raw) {
  if (raw.error) return null;
  const starters = (raw.starters || []).map((slot) => ({
    slot: slot.index,
    // Positiecode voor de app (RCB -> CB), plus EA's exacte positie voor de plek op het veld.
    position: toPositionCode(slot.uniquePosition) || toPositionCode(slot.position || '') || null,
    ea_position_id: Number.isInteger(slot.uniquePosition) ? slot.uniquePosition : null,
    ea_item_id: slot.itemId || null,
    chemistry: Number.isInteger(slot.chemistry) ? slot.chemistry : null,
  }));

  return {
    ea_squad_id: raw.id,
    name: (raw.name || '').trim() || `Squad ${raw.id + 1}`,
    is_active: Boolean(raw.isActive),
    formation: (raw.formation && raw.formation.name) || null,
    formation_code: (raw.formation && raw.formation.code) || null,
    rating: Number.isInteger(raw.rating) ? raw.rating : null,
    chemistry: Number.isInteger(raw.chemistry) ? raw.chemistry : null,
    captain_ea_item_id: raw.captainItemId || null,
    manager: mapManager(raw.manager),
    starters,
    subs: [...new Set(raw.subs || [])],
    reserves: [...new Set(raw.reserves || [])],
  };
}

function mapSquads(result) {
  const squads = (result.squads || []).map(mapSquad).filter(Boolean);
  squads.sort((a, b) => (b.is_active - a.is_active) || (a.ea_squad_id - b.ea_squad_id));
  return { squads, failed: (result.squads || []).filter((s) => s.error).map((s) => s.name || `Squad ${s.id}`) };
}

module.exports = { mapSquad, mapSquads, mapManager };
