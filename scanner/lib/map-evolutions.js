// Pure vertaling van extractEvolutions() naar het scanformaat van Squad Maker FC:
// leesbare eisen en beloningen, datums als ISO-tekst. Volledig testbaar.

const { toPositionCode } = require('./positions');

const ATTRIBUTE_LABELS = {
  OVR: 'OVR',
  PACE: 'PAC',
  SHOOTING: 'SHO',
  PASSING: 'PAS',
  DRIBBLING_MAIN: 'DRI',
  DEFENSE: 'DEF',
  PHYSICALITY: 'PHY',
  BASE_TRAITS_COUNT: 'PlayStyles',
  ICON_TRAITS_COUNT: 'PlayStyles+',
  TOTAL_TRAITS_COUNT: 'PlayStyles totaal',
  POSSIBLE_POSITIONS_COUNT: 'Aantal posities',
  WEAK_FOOT: 'Weak Foot',
  SKILL_MOVES: 'Skill Moves',
  POSITION: 'Positie',
  POSITION_NEGATED: 'Niet op positie',
  RARITY: 'Kaarttype',
  RARITY_NEGATED: 'Geen kaarttype',
  RARITY_GROUP: 'Kaartgroep',
  RARITY_GROUP_NEGATED: 'Geen kaartgroep',
  NATION: 'Land (ID)',
  CLUB: 'Club (ID)',
  LEAGUE: 'Competitie (ID)',
  UNTRADEABLE: 'Untradeable',
  DEFINITION_ID: 'Speler (ID)',
  DEFINITION_ID_NEGATED: 'Niet speler (ID)',
};

function titleCase(key) {
  return String(key)
    .toLowerCase()
    .split('_')
    .map((part) => part.charAt(0).toUpperCase() + part.slice(1))
    .join(' ');
}

function labelFor(attribute) {
  return ATTRIBUTE_LABELS[attribute] || titleCase(attribute);
}

function targetLabels(attribute, targets, rarityNames) {
  if (attribute.startsWith('POSITION') && attribute !== 'POSSIBLE_POSITIONS_COUNT') {
    return targets.map((t) => toPositionCode(t) || `#${t}`);
  }
  if (attribute.startsWith('RARITY')) {
    return targets.map((t) => (rarityNames && rarityNames[t]) || `#${t}`);
  }
  return targets.map(String);
}

/** Eén eis als leesbare tekst, bv. "OVR max 82", "Positie: ST of CAM". */
function describeRequirement({ attribute, scope, targets }, rarityNames = {}) {
  const label = labelFor(attribute);
  const values = targetLabels(attribute, targets || [], rarityNames);

  if (attribute === 'ICON_TRAITS_COUNT' && scope === 'MAX' && values[0] === '0') return 'Geen PlayStyles+';
  if (attribute === 'UNTRADEABLE') return values[0] === '1' ? 'Untradeable' : 'Tradeable';

  switch (scope) {
    case 'MAX': return `${label} max ${values[0]}`;
    case 'MIN': return `${label} min ${values[0]}`;
    case 'BETWEEN': return `${label} ${values[0]}–${values[1]}`;
    default: return `${label}: ${values.join(' of ')}`;
  }
}

/** Eén beloning als leesbare tekst, bv. "+7 OVR (max 85)", "PlayStyle+ Gamechanger". */
function describeAward(award) {
  const name = award.name || titleCase(award.key);
  const cap = award.max !== null && award.max !== undefined ? ` (max ${award.max})` : '';
  switch (award.kind) {
    case 'ovr': return `+${award.value} OVR${cap}`;
    case 'attribute':
    case 'subattribute': return `+${award.value} ${name}${cap}`;
    case 'weak_foot': return `+${award.value} Weak Foot${cap ? ` (max ${award.max}★)` : ''}`;
    case 'skill_moves': return `+${award.value} Skill Moves${cap ? ` (max ${award.max}★)` : ''}`;
    case 'playstyle': return `PlayStyle ${name}`;
    case 'playstyle_plus': return `PlayStyle+ ${name}`;
    case 'position': return `Positie ${toPositionCode(award.key) || name}`;
    case 'role': {
      const [position, ...role] = String(award.key).split('_');
      return `Rol${award.value >= 3 ? '++' : '+'} ${position} – ${titleCase(role.join('_'))}`;
    }
    case 'cosmetic': return 'Cosmetische upgrade';
    case 'rarity': return 'Nieuw kaartdesign';
    default: return name;
  }
}

function toIso(unixSeconds) {
  return unixSeconds > 0 ? new Date(unixSeconds * 1000).toISOString() : null;
}

/** Totale OVR-boost over alle levels, met de laagste max die geldt. */
function ovrSummary(levels) {
  let boost = 0;
  let cap = null;
  for (const level of levels) {
    for (const award of level.awards) {
      if (award.kind !== 'ovr') continue;
      boost += award.value;
      if (award.max !== null && award.max !== undefined) cap = cap === null ? award.max : Math.min(cap, award.max);
    }
  }
  return { boost, cap };
}

function mapEvolution(slot, rarityNames) {
  const levels = (slot.levels || []).map((level) => ({
    level: level.level,
    status: level.status,
    rewards: level.awards.map(describeAward),
    objectives: level.objectives.filter((o) => o.title && o.title !== '*').map((o) => ({
      title: o.title,
      state: o.state,
      progress: o.progress,
    })),
  }));
  const { boost, cap } = ovrSummary(slot.levels || []);
  const playstyles = (slot.levels || []).flatMap((l) => l.awards)
    .filter((a) => a.kind === 'playstyle' || a.kind === 'playstyle_plus')
    .map(describeAward);

  return {
    ea_slot_id: slot.id,
    name: slot.name,
    description: slot.description,
    category: slot.category,
    status: slot.status,
    is_active: Boolean(slot.isActive),
    player_ea_item_id: slot.playerItemId,
    current_level: slot.currentLevel,
    total_levels: slot.totalLevels,
    timed: Boolean(slot.timed),
    ends_at: toIso(slot.endTime),
    enroll_ends_at: toIso(slot.enrollEndTime),
    repeatable: Boolean(slot.repeatable),
    remaining_repetitions: slot.unlimitedRepetitions ? null : slot.remainingRepetitions,
    exclusivity: slot.exclusivity,
    requirements: (slot.requirements || []).map((r) => describeRequirement(r, rarityNames)),
    levels,
    ovr_boost: boost,
    ovr_cap: cap,
    playstyles: [...new Set(playstyles)],
    eligible: [...new Set(slot.eligible || [])],
  };
}

/** Mapt de hele academy; live evo's eerst, daarna op categorie en einddatum. */
function mapEvolutions(result) {
  if (!result || !result.enabled) return { enabled: false, categories: [], active_slot_limit: null, items: [] };

  const order = new Map((result.categories || []).map((c, i) => [c.name, i]));
  const items = (result.slots || []).map((slot) => mapEvolution(slot, result.rarityNames || {}));
  items.sort((a, b) => (b.is_active - a.is_active)
    || ((order.get(a.category) ?? 99) - (order.get(b.category) ?? 99))
    || ((a.ends_at || '9999').localeCompare(b.ends_at || '9999')));

  return {
    enabled: true,
    categories: (result.categories || []).map((c) => c.name),
    active_slot_limit: result.activeSlotLimit,
    items,
  };
}

module.exports = { mapEvolutions, mapEvolution, describeRequirement, describeAward, ovrSummary };
