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
      season = {
        title: c.title || '',
        xp: c._xp ?? null,
        level: c.currentLevel ?? null,
        totalLevels: values(c.levels).length || null,
        hasPremium: Boolean(c.hasPremium),
        endTime: c.endTime || 0,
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
