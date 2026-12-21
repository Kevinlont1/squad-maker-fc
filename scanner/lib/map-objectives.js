// Pure vertaling van extractObjectives() naar het scanformaat. Testbaar zonder browser.

const STATUS_DONE = new Set(['claimed', 'claimable']);

function toIso(unixSeconds) {
  return unixSeconds > 0 ? new Date(unixSeconds * 1000).toISOString() : null;
}

/** Status van een hele groep, afgeleid van de taken en EA's eigen groepsstatus. */
function groupStatus(group, done, total) {
  if (group.expired || group.displayState === 'EXPIRED') return 'expired';
  if (group.state === 'REWARDED' || (total > 0 && group.tasks.every((t) => t.status === 'claimed'))) return 'claimed';
  if (total > 0 && done === total) return 'claimable';
  if (group.displayState === 'SCHEDULED' || group.displayState === 'COMING_SOON') return 'upcoming';
  return done > 0 || group.tasks.some((t) => t.progress > 0) ? 'in_progress' : 'not_started';
}

function mapGroup(group) {
  const tasks = (group.tasks || []).map((task) => ({
    title: task.title,
    description: task.description,
    progress: Math.max(0, Math.min(task.progress || 0, task.target || 1)),
    target: task.target || 1,
    status: task.status,
  }));
  const done = tasks.filter((t) => STATUS_DONE.has(t.status)).length;

  return {
    ea_group_id: `${group.source}:${group.id}`,
    source: group.source,
    category: group.category || null,
    title: group.title,
    subtitle: group.subtitle,
    status: groupStatus({ ...group, tasks }, done, tasks.length),
    ends_at: toIso(group.endTime),
    repeatable: Boolean(group.repeatable),
    tasks_done: done,
    tasks_total: tasks.length,
    tasks,
    priority: group.priority || 0,
  };
}

const PACK_TIERS = {
  PACK_BRONZE: 'Brons pack',
  PACK_SILVER: 'Zilver pack',
  PACK_GOLD: 'Goud pack',
  PACK_SPECIAL: 'Speciaal pack',
  PACK_ENCORE: 'Encore pack',
};

// Cosmetica en overige UT-items: soort per subtype.
const SUBTYPE_LABELS = {
  MANAGER_REWARD: 'Manager',
  PLAYER_ITEM_BRONZE: 'Bronzen speler',
  PLAYER_ITEM_SILVER: 'Zilveren speler',
  PLAYER_ITEM_GOLD: 'Gouden speler',
  PLAYER_ITEM_SPECIAL: 'Speciale speler',
  UT_COINS_BOOST: 'Muntenboost',
  UT_DRAFT_TOKEN: 'Draft-token',
  CONSUMABLES: 'Consumable',
  CHAMPS_ENTRY: 'Champions-toegang',
  CLUB_MEMBER_BADGE: 'Clubbadge',
  VANITY_MASCOTS: 'Mascotte',
  VANITY_KIT: 'Tenue',
  VANITY_STADIUM: 'Stadion',
  VANITY_CREST: 'Clublogo',
  VANITY_TIFO: 'Tifo',
  VANITY_BACKGROUND_XL_TIFO: 'XL-tifo',
  VANITY_ANIMATED_XL_TIFO: 'Bewegende XL-tifo',
  VANITY_PITCH_TROPHY: 'Trofee',
  VANITY_ANIMATED_TROPHY: 'Bewegende trofee',
  VANITY_VIP: 'VIP-gebied',
  VANITY_BALL: 'Bal',
  VANITY_STICKS: 'Stadionitem',
  VANITY_UT_BADGE: 'Badge',
};

const GAME_MODES = {
  CAREER_MANAGER: 'Career',
  CAREER_PLAYER: 'Career',
  CLUB: 'Clubs',
  TELSTAR: 'Rush',
  VOLTA: 'Volta',
};
const UT_MODES = new Set(['FUT', 'FCAS', 'META', 'ALL', null, undefined, '']);

function formatNumber(value) {
  return String(Math.round(Number(value) || 0)).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
}

function humanize(name) {
  return String(name || '').replace(/[_-]+/g, ' ').replace(/\s+/g, ' ').trim().toLowerCase()
    .replace(/^./, (c) => c.toUpperCase());
}

/** "1 of 3 80+ Gold Player Pick" -> "Player pick: 1 uit 3 80+ Gold" */
function pickLabel(text) {
  const m = /^(\d+) of (\d+) (.+?) Players? Pick$/i.exec(String(text || '').trim());
  return m ? `Player pick: ${m[1]} uit ${m[2]} ${m[3]}` : `Player pick${text ? `: ${text}` : ''}`;
}

/** Eén seizoensbeloning als leesbare tekst, plus een soort voor de weergave. */
function mapReward(reward) {
  const count = reward.count > 1 ? reward.count : 1;
  const item = reward.item || null;
  const type = String(reward.type || '').toUpperCase();
  const otherMode = UT_MODES.has(reward.gameMode) ? null : (GAME_MODES[reward.gameMode] || humanize(reward.gameMode));
  let kind = 'item';
  let label;
  let group = null; // gelijke cosmetica worden samengevoegd ("10× Tifo")
  let detail = null;

  if (otherMode) {
    kind = 'mode';
    label = type === 'COIN' ? `${formatNumber(reward.value)} munten` : humanize(reward.fcAsset || type) || 'Beloning';
  } else if (reward.premiumPassToken || type === 'PREMIUM_PASS_TOKEN') {
    kind = 'token';
    label = 'Premium Pass-token';
  } else if (type === 'COIN') {
    kind = 'coins';
    label = `${formatNumber(reward.value)} munten`;
  } else if (type === 'SEASON_XP') {
    kind = 'xp';
    label = `${formatNumber(reward.value)} seizoens-XP`;
  } else if (type === 'CHAMPION_QUALIFICATION_POINTS') {
    kind = 'points';
    label = `${formatNumber(reward.value)} Champions-punten`;
  } else if (type === 'PACK') {
    kind = 'pack';
    label = reward.packName || PACK_TIERS[reward.subType] || 'Pack';
    detail = reward.packDescription || null;
  } else if (item && item.isPlayer) {
    kind = 'player';
    label = [item.name || 'Speler', item.rating ? `${item.rating}` : null, item.rarityName].filter(Boolean).join(' · ');
  } else if (item && item.evoUnlock) {
    kind = 'evo';
    label = 'Evolutie';
  } else if (item && item.playerPick) {
    kind = 'pick';
    label = pickLabel(item.playerPick);
  } else {
    const category = SUBTYPE_LABELS[reward.subType] || (item && item.name) || humanize(reward.subType || type) || 'Beloning';
    // Generieke namen ("Kits", "Badge", "Ball") zeggen niets extra's.
    const generic = item && item.name && (['kits', 'badge', 'ball', 'unlock'].includes(item.name.toLowerCase())
      || (item.type && item.name.toLowerCase().startsWith(String(item.type).toLowerCase())));
    const name = item && item.name && item.name !== category && !generic ? item.name : null;
    label = name ? `${category}: ${name}` : category;
    group = category;
    detail = name;
  }

  return {
    kind,
    label: (count > 1 && !['coins', 'xp', 'points'].includes(kind) ? `${count}× ` : '') + label,
    detail,
    group,
    untradeable: Boolean(reward.untradeable),
    loan: reward.loan || null,
    game_mode: otherMode,
    rating: item && item.rating ? item.rating : null,
    evo_slot: item && item.evoSlot ? item.evoSlot : null,
  };
}

/** Voegt gelijke cosmetica samen: 10 tifo's worden "10× Tifo" met de namen als detail. */
function mergeRewards(rewards) {
  const out = [];
  const groups = new Map();
  for (const reward of rewards) {
    if (!reward.group) {
      out.push(reward);
      continue;
    }
    const key = `${reward.group}|${reward.game_mode || ''}`;
    if (!groups.has(key)) {
      groups.set(key, { ...reward, names: [] });
      out.push(groups.get(key));
    }
    const entry = groups.get(key);
    entry.names.push(reward.detail || reward.group);
    entry.untradeable = entry.untradeable && reward.untradeable;
  }
  return out.map((reward) => {
    if (!reward.names) return reward;
    const { names, ...rest } = reward;
    return names.length > 1
      ? { ...rest, label: `${names.length}× ${reward.group}`, detail: names.join(', ') }
      : rest;
  });
}

const LEVEL_STATUSES = new Set(['claimed', 'claimable', 'locked']);

function mapLevel(level) {
  return {
    level: Number(level.level) || 0,
    xp: level.xp ?? null,
    premium: Boolean(level.premium),
    status: LEVEL_STATUSES.has(level.status) ? level.status : 'locked',
    choice: level.flow === 'CHOICE' && (level.options || []).length > 1,
    options: (level.options || []).map((option) => ({
      default: Boolean(option.default),
      rewards: mergeRewards((option.rewards || []).map(mapReward)),
    })).filter((option) => option.rewards.length),
  };
}

const STATUS_ORDER = { claimable: 0, in_progress: 1, not_started: 2, upcoming: 3, claimed: 4, expired: 5 };

function mapObjectives(result) {
  const groups = (result.groups || []).map(mapGroup);
  // Per id maar één keer (EA levert soms dezelfde groep in twee lijsten).
  const unique = [...new Map(groups.map((g) => [g.ea_group_id, g])).values()];
  unique.sort((a, b) => (STATUS_ORDER[a.status] - STATUS_ORDER[b.status])
    || ((a.ends_at || '9999').localeCompare(b.ends_at || '9999'))
    || (b.priority - a.priority));

  return {
    season: result.season ? {
      title: result.season.title,
      xp: result.season.xp,
      level: result.season.level,
      total_levels: result.season.totalLevels,
      has_premium: result.season.hasPremium,
      ends_at: toIso(result.season.endTime),
      levels: (result.season.levels || []).map(mapLevel)
        .filter((level) => level.options.length)
        .sort((a, b) => (a.level - b.level) || (a.premium - b.premium)),
    } : null,
    groups: unique,
    warnings: result.warnings || [],
  };
}

module.exports = { mapObjectives, mapGroup, groupStatus, mapReward, mapLevel };
