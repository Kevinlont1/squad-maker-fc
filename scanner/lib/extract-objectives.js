// Draait IN de EA webapp (via page.evaluate). Leest alle objectives uit:
// de Ultimate Team-categorieën (Foundations, Milestones, ...), de FC-objectives
// (Daily, Weekly, Milestones per rol, events) en het huidige seizoen.
// Alleen lezen: er wordt niets geclaimd.
//
// Moet op zichzelf staan (geen imports/closures).

/* global services, ObjectiveGroupDisplayState, ObjectiveGroupStateEnum */
async function extractObjectives() {
  if (typeof services === 'undefined' || !services.Objectives) {
    return { ok: false, error: 'NOT_READY' };
  }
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
  const values = (collection) => {
    if (!collection) return [];
    if (Array.isArray(collection)) return collection;
    if (collection._collection) return Object.values(collection._collection);
    return [];
  };

  const taskStatus = (task) => {
    if (safe(() => task.isRedeemed(), false)) return 'claimed';
    if (safe(() => task.isClaimable(), false) || safe(() => task.isCompleted(), false)) return 'claimable';
    if (safe(() => task.isLockedByTasks(), false)) return 'locked';
    if (safe(() => task.isInProgress(), false)) return 'in_progress';
    return 'not_started';
  };

  const mapGroup = (group, source, category) => {
    const tasks = values(group.objectives).map((task) => ({
      title: task.title || '',
      description: task.description || '',
      progress: safe(() => task.progress, task._progress) ?? 0,
      target: task.multiplier || 1,
      status: taskStatus(task),
    }));
    const displayState = safe(() => group.getDisplayState(), null);
    return {
      id: String(group.compositeId || group.id),
      source,
      category,
      title: group.title || '',
      subtitle: group.subtitle || '',
      state: ObjectiveGroupStateEnum[group._state] || null,
      displayState: displayState !== null ? (ObjectiveGroupDisplayState[displayState] || String(displayState)) : null,
      expired: safe(() => group.hasExpired(), false),
      endTime: group.endTime || 0,
      repeatable: group.repeatabilityMode && group.repeatabilityMode !== 'NON_REPEATABLE',
      timesCompleted: group.timesCompleted || 0,
      priority: group.priority || 0,
      tasks,
    };
  };

  // ---- seizoensbeloningen ----
  const localize = (key, args) => {
    try {
      const value = services.Localization.localize(key, args);
      return value && value !== key && value[0] !== '*' ? value : null;
    } catch (e) {
      return null;
    }
  };
  // EA-enums: getallen (FCUTRewardSubtype) of strings in kleine letters (FCRewardType: "pack").
  const enumName = (enumObject, value) => {
    if (value === undefined || value === null) return null;
    if (typeof enumObject !== 'undefined') {
      if (typeof value === 'number' && typeof enumObject[value] === 'string') return enumObject[value];
      const key = Object.keys(enumObject).find((k) => enumObject[k] === value);
      if (key && Number.isNaN(Number(key))) return key;
    }
    return String(value).toUpperCase();
  };
  const describeItem = (item) => {
    if (!item) return null;
    const data = item._staticData || {};
    let rarityName = localize(`item.raretype${item.rareflag}`);
    if (rarityName && !/^[\p{L}\p{N}][\p{L}\p{N} &'’.,:!+\-/()]{1,59}$/u.test(rarityName)) rarityName = null;
    // Vanity-items hebben een vertaalsleutel als naam (FC_VANITYNAME_00357).
    const name = data.name && /^[A-Z0-9_]+$/.test(data.name) ? (localize(data.name) || null) : (data.name || null);
    const evoUnlock = safe(() => item.isAcademyUnlockToken(), false);
    return {
      name,
      rating: item.rating || null,
      type: item.type || null,
      isPlayer: safe(() => item.isPlayer(), false),
      rareflag: item.rareflag ?? null,
      rarityName,
      evoSlot: evoUnlock && data.amount ? data.amount : null,
      evoUnlock,
      playerPick: safe(() => item.isPlayerPickItem(), false) ? (data.description || null) : null,
    };
  };
  const mapReward = (reward) => ({
    type: enumName(typeof FCRewardType !== 'undefined' ? FCRewardType : undefined, reward.type),
    subType: reward.gameMode === 'FUT' ? enumName(typeof FCUTRewardSubtype !== 'undefined' ? FCUTRewardSubtype : undefined, reward.subType) : null,
    gameMode: reward.gameMode ?? null,
    value: reward.value ?? null,
    count: reward.count || 1,
    untradeable: reward.tradable === false,
    loan: reward.loan > 0 ? reward.loan : null,
    premiumPassToken: Boolean(reward.isPremiumPassToken),
    packName: reward.isPack ? localize(`FUT_STORE_PACK_${reward.value}_NAME_MOBILE`) || localize(`FUT_STORE_PACK_${reward.value}_NAME`) : null,
    packDescription: reward.isPack ? localize(`FUT_STORE_PACK_${reward.value}_DESC`) : null,
    item: describeItem(reward.utItem),
    fcAsset: safe(() => reward.fcItem.assetName || reward.fcItem.clientAssetName, null),
  });
  const mapLevel = (level, premium, campaign) => {
    const claimed = safe(() => level.isClaimed(), false);
    const claimable = !claimed && safe(() => level.isClaimable(campaign._xp), false);
    return {
      level: level.id,
      xp: level.xp ?? null,
      premium,
      status: claimed ? 'claimed' : (claimable ? 'claimable' : 'locked'),
      flow: enumName(typeof FCRewardGrantType !== 'undefined' ? FCRewardGrantType : undefined, level.rewardSetFlow),
      options: (level.rewardSets || []).map((set) => ({
        default: Boolean(set.default),
        rewards: (set.rewards || []).map(mapReward),
      })),
    };
  };

  // Verse data: caches van de webapp laten verlopen (eigen functies van de webapp).
  safe(() => services.Objectives.flushCategoryCache(), null);
  safe(() => services.Objectives.flushCampaignCache(), null);

  const groups = [];
  const warnings = [];

  if (safe(() => services.Objectives.isFeatureEnabled(), true)) {
    const response = await observe(services.Objectives.requestCategories());
    if (response.timeout || !response.success) {
      warnings.push('Ultimate Team-objectives');
    } else {
      for (const category of (response.response && response.response.categories) || []) {
        for (const group of values(category.groups)) groups.push(mapGroup(group, 'ut', category.name));
      }
    }
  }

  let season = null;
  if (safe(() => services.Objectives.isMetaFeatureEnabled(), true)) {
    const campaign = await observe(services.Objectives.requestActiveCampaign());
    const c = campaign && campaign.success && campaign.response && campaign.response.campaign;
    if (c) {
      // Levels met beloningen: dezelfde aanroepen als de seizoenspagina van de webapp.
      let detailed = c;
      const details = await observe(services.Objectives.requestCampaignDetails());
      if (details && details.success && details.response && details.response.campaign) {
        detailed = details.response.campaign;
      } else {
        warnings.push('seizoensbeloningen');
      }
      const utRewards = safe(() => detailed.getUTItemRewards(), []);
      if (utRewards.length && typeof services.Objectives.populateMetaRewards === 'function') {
        await observe(services.Objectives.populateMetaRewards(utRewards));
      }

      season = {
        title: detailed.title || c.title || '',
        xp: detailed._xp ?? c._xp ?? null,
        level: detailed.currentLevel ?? c.currentLevel ?? null,
        totalLevels: values(detailed.levels).length || null,
        hasPremium: Boolean(detailed.hasPremium),
        endTime: detailed.endTime || c.endTime || 0,
        levels: [
          ...values(detailed.levels).map((level) => mapLevel(level, false, detailed)),
          ...values(detailed.premiumLevels).map((level) => mapLevel(level, true, detailed)),
        ],
      };
    }

    const meta = await observe(services.Objectives.requestMetaObjectiveGroups());
    if (meta.timeout || !meta.success) {
      warnings.push('FC-objectives');
    } else {
      for (const group of (meta.response && meta.response.metaGroups) || []) groups.push(mapGroup(group, 'fc', 'FC Hub'));
    }
  }

  return { ok: true, season, groups, warnings };
}

module.exports = { extractObjectives };
