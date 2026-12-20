// Pure vertaling van wat extract-club.js uit de webapp haalt naar het formaat
// dat Squad Maker FC importeert. Geen browser nodig, dus volledig testbaar.

const { toPositionCode } = require('./positions');

const STAT_KEYS = ['pace', 'shooting', 'passing', 'dribbling', 'defending', 'physical'];

function clampStat(value) {
  const n = Number(value);
  if (!Number.isFinite(n)) return null;
  return Math.max(1, Math.min(99, Math.round(n)));
}

function toStats(array) {
  if (!Array.isArray(array) || array.length < 6) return null;
  const stats = {};
  STAT_KEYS.forEach((key, i) => { stats[key] = clampStat(array[i]); });
  return Object.values(stats).every((v) => v !== null) ? stats : null;
}

function uniqueCodes(values) {
  const out = [];
  for (const value of values || []) {
    const code = toPositionCode(value);
    if (code && !out.includes(code)) out.push(code);
  }
  return out;
}

/** Naam van de kaartsoort, alleen als het leesbare tekst is (de webapp geeft soms versleutelde namen). */
function cardTypeName(value) {
  if (typeof value !== 'string') return null;
  const name = value.trim();
  return /^[\p{L}\p{N}][\p{L}\p{N} &'’.,:!+\-/()]{1,59}$/u.test(name) ? name : null;
}

function displayName(raw) {
  const knownAs = (raw.knownAs || '').trim();
  if (knownAs && knownAs !== '---') return knownAs;
  const name = (raw.name || '').trim();
  if (name) return name;
  return [raw.firstName, raw.lastName].filter(Boolean).join(' ').trim();
}

/**
 * @param {object} raw één item uit extractClub()
 * @returns {{player: object|null, problem: string|null}}
 */
function mapPlayer(raw) {
  const name = displayName(raw);
  const label = name || `item ${raw.id}`;

  if (!raw.id) return { player: null, problem: `${label}: geen kaart-ID` };
  if (!name) return { player: null, problem: `${label}: geen naam` };

  const stats = toStats(raw.attributes);
  if (!stats) return { player: null, problem: `${label}: stats ontbreken` };

  const rating = clampStat(raw.rating);
  if (rating === null) return { player: null, problem: `${label}: rating ontbreekt` };

  const positions = uniqueCodes([...(raw.possiblePositions || []), ...(raw.upgradePositions || [])]);
  const primary = toPositionCode(raw.preferredPosition) || positions[0] || null;
  if (!primary) return { player: null, problem: `${label}: geen bekende positie` };
  if (!positions.includes(primary)) positions.unshift(primary);

  const baseRating = clampStat(raw.baseRating) ?? rating;
  const isGk = primary === 'GK' || raw.isGK === true;

  return {
    problem: null,
    player: {
      ea_item_id: String(raw.id),
      ea_definition_id: raw.definitionId ? Number(raw.definitionId) : null,
      name,
      overall_rating: rating,
      ...stats,
      gk_rating: isGk ? rating : null,
      primary_position: primary,
      positions,
      club: raw.teamName || null,
      league: raw.leagueName || null,
      nation: raw.nationName || null,
      is_loan: Boolean(raw.limitedUse),
      ea_evolved: Boolean(raw.evolved) || baseRating !== rating,
      ea_base_rating: baseRating,
      // Stats van de kaart vóór EA-evo's (alleen bij geëvolueerde kaarten), om te tonen wat er veranderde.
      ea_base_stats: (Boolean(raw.evolved) || baseRating !== rating) ? toStats(raw.baseAttributes) : null,
      ea_evo_in_progress: Boolean(raw.evoInProgress),
      // Kaartsoort: EA's rareflag (0 = normaal, 1 = rare, hoger = speciaal) en de naam die EA erbij geeft.
      card_rarity: Number.isInteger(raw.rareflag) && raw.rareflag >= 0 ? raw.rareflag : null,
      card_type: cardTypeName(raw.rarityName),
    },
  };
}

/** Mapt een hele club, ontdubbelt op kaart-ID en verzamelt wat niet te lezen was. */
function mapClub(rawItems) {
  const players = [];
  const problems = [];
  const seen = new Set();

  for (const raw of rawItems) {
    const { player, problem } = mapPlayer(raw);
    if (problem) { problems.push(problem); continue; }
    if (seen.has(player.ea_item_id)) continue;
    seen.add(player.ea_item_id);
    players.push(player);
  }

  players.sort((a, b) => b.overall_rating - a.overall_rating || a.name.localeCompare(b.name));
  return { players, problems };
}

/**
 * Kaarten buiten de club (SBC-opslag en niet toegewezen), met waar ze staan en of je
 * dezelfde speler al in je club hebt (dan is het een dubbele).
 */
function mapExtras(rawItems) {
  const players = [];
  const seen = new Set();
  for (const raw of rawItems || []) {
    const { player } = mapPlayer(raw);
    if (!player || seen.has(player.ea_item_id)) continue;
    seen.add(player.ea_item_id);
    players.push({
      ...player,
      location: raw.location === 'unassigned' ? 'unassigned' : 'storage',
      in_club: Boolean(raw.inClub),
    });
  }
  players.sort((a, b) => b.overall_rating - a.overall_rating || a.name.localeCompare(b.name));
  return players;
}

module.exports = { mapPlayer, mapClub, mapExtras, displayName, STAT_KEYS };
