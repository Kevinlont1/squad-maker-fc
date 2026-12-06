// Draait IN de EA webapp (via page.evaluate), na extractClub(). Leest alle
// evolutions (EA noemt het "Academy") uit: welke beschikbaar zijn, welke live
// lopen en met welke speler, de eisen en de beloningen per level. Bepaalt met
// EA's eigen controle (slot.meetsRequirements) welke spelers uit je club in
// aanmerking komen. Alleen lezen: er wordt niets gestart of geclaimd.
//
// Moet op zichzelf staan (geen imports/closures), net als extract-club.js.

/* global services, repositories, UTSearchCriteriaDTO, UTAcademySlotSearchCriteriaDTO, UTAcademyUtils,
   SearchType, AcademyEligibilityAttribute, AcademyEligibilityScope, AcademyStatEnum */
async function extractEvolutions() {
  if (typeof services === 'undefined' || !services.Academy || typeof UTAcademySlotSearchCriteriaDTO === 'undefined') {
    return { ok: false, error: 'NOT_READY' };
  }
  if (!services.Academy.isFeatureEnabled()) {
    return { ok: true, enabled: false, categories: [], slots: [] };
  }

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
  // Vertalingen zonder sleutel geeft de webapp terug als "*Tekst": de tekst is bruikbaar.
  const text = (key) => {
    const value = safe(() => services.Localization.localize(key), '');
    return value ? String(value).replace(/^\*/, '') : '';
  };

  // Verse data: de academy-cache van de webapp laten verlopen (net als bij de club).
  safe(() => repositories.Academy.setCacheTimestamp(0), null);

  const hubCriteria = new UTAcademySlotSearchCriteriaDTO();
  hubCriteria.count = 100;
  const hub = await observe(services.Academy.requestAcademyHub(hubCriteria));
  if (hub.timeout) return { ok: false, error: 'TIMEOUT' };
  if (!hub.success) return { ok: false, error: 'REQUEST_FAILED', status: hub.status };

  const hubData = hub.data || {};
  const categories = (hubData.categories || []).map((c) => ({ id: c.id, name: c.description, count: c.count }));
  const activeIds = new Set(hubData.activeSlotIds || []);

  // De hub geeft alleen de eerste categorie volledig terug; de rest per categorie ophalen.
  for (const category of categories.slice(1)) {
    await sleep(700);
    const criteria = new UTAcademySlotSearchCriteriaDTO();
    criteria.count = 100;
    criteria.categoryId = category.id;
    const response = await observe(services.Academy.requestSlotsByCategory(criteria));
    if (response.timeout || !response.success) category.incomplete = true;
  }

  const categoryName = new Map(categories.map((c) => [c.id, c.name]));

  // Club-items (net ververst door extractClub) voor de eiscontrole.
  const clubCriteria = new UTSearchCriteriaDTO();
  clubCriteria.type = SearchType.PLAYER;
  clubCriteria.count = 999;
  const clubResponse = await observe(services.Club.search(clubCriteria));
  const clubItems = ((clubResponse.response && clubResponse.response.items) || []).filter((i) => safe(() => i.isPlayer(), false));

  const awardKind = (a) => {
    if (safe(() => a.isOVR(), false)) return 'ovr';
    if (safe(() => a.isAttributeBonus(), false)) return 'attribute';
    if (safe(() => a.isSubAttributeBonus(), false)) return 'subattribute';
    if (safe(() => a.isPositionBonus(), false)) return 'position';
    if (safe(() => a.isPlusPlayStyle(), false)) return 'playstyle_plus';
    if (safe(() => a.isTraitBonus(), false)) return 'playstyle';
    if (safe(() => a.isRoleUpgrade(), false)) return 'role';
    if (safe(() => a.isWeakFoot(), false)) return 'weak_foot';
    if (safe(() => a.isSkillBonus(), false)) return 'skill_moves';
    if (safe(() => a.isCosmeticBonus(), false)) return 'cosmetic';
    if (safe(() => a.isRarity(), false)) return 'rarity';
    return 'other';
  };

  const rarityNames = {};
  const slots = (repositories.Academy.getSlots() || []).map((slot) => {
    const requirements = (slot.eligibilityRequirements || []).map((r) => {
      const attribute = AcademyEligibilityAttribute[r.attribute] || String(r.attribute);
      if (attribute.startsWith('RARITY')) {
        (r.targets || []).forEach((id) => { rarityNames[id] = rarityNames[id] || text(`item.raretype${id}`); });
      }
      return { attribute, scope: AcademyEligibilityScope[r.scope] || String(r.scope), targets: r.targets || [] };
    });

    const levels = (slot.levels || []).map((level, index) => ({
      level: index + 1,
      status: level.status || null,
      awards: (level.awards || []).map((a) => ({
        kind: awardKind(a),
        key: AcademyStatEnum[a.type] || String(a.type),
        name: text(safe(() => UTAcademyUtils.mapAttributeIdToLocString(a.type), '')),
        value: a.value,
        max: a.maxValue ?? null,
      })),
      objectives: (level.objectives || []).map((o) => ({
        title: o.title || o.name || '',
        state: o.state || null,
        progress: o.progress ?? null,
      })),
    }));

    const isActive = activeIds.has(slot.id) || safe(() => slot.isActive(), false);
    const playerItemId = safe(() => slot.getPlayerItemId(), -1);

    return {
      id: slot.id,
      name: slot.slotName,
      description: slot.slotDescription || '',
      categoryId: slot.categoryId,
      category: categoryName.get(slot.categoryId) || null,
      status: safe(() => slot.status(), slot._status) || null,
      isActive,
      isStarted: safe(() => slot.isStarted(), false),
      playerItemId: isActive && playerItemId > 0 ? String(playerItemId) : null,
      currentLevel: isActive ? safe(() => slot.getCurrentLevelNumber(), null) : null,
      totalLevels: safe(() => slot.getTotalLevels(), levels.length),
      timed: Boolean(slot.timed),
      endTime: slot.endTime || 0,
      enrollEndTime: slot.endTimePurchaseVisibility || 0,
      repeatable: safe(() => slot.isRepeatable(), false),
      unlimitedRepetitions: safe(() => slot.hasUnlimitedRepetitions(), false),
      remainingRepetitions: safe(() => slot.getRemainingRepetitions(), null),
      exclusivity: safe(() => (slot.isGkExclusive() ? 'gk' : slot.isOutfieldExclusive() ? 'outfield' : 'none'), 'none'),
      requirements,
      levels,
      eligible: clubItems
        .filter((item) => safe(() => slot.meetsRequirements(item), false))
        .map((item) => String(item.id)),
    };
  });

  return { ok: true, enabled: true, categories, rarityNames, activeSlotLimit: hubData.activeSlotLimit ?? null, slots };
}

module.exports = { extractEvolutions };
