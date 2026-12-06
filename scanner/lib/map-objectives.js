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
    } : null,
    groups: unique,
    warnings: result.warnings || [],
  };
}

module.exports = { mapObjectives, mapGroup, groupStatus };
