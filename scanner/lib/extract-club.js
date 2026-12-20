// Draait IN de EA webapp (via page.evaluate). Gebruikt de eigen club-service van
// de webapp, dus precies dezelfde (alleen-lezen) verzoeken als wanneer je zelf de
// Club-tab opent. Leest uit het item-model van de webapp en niet uit de ruwe
// netwerk-JSON: die bevat bij geëvolueerde kaarten nog de oude stats/rating.
//
// Deze functie moet op zichzelf staan (geen imports, geen closures): Playwright
// stuurt alleen de broncode naar de pagina.

/* global services, repositories, UTSearchCriteriaDTO, SearchType */
async function extractClub(options) {
  const pageSize = options.pageSize || 90;
  const maxPages = options.maxPages || 40;
  const delayMs = options.delayMs ?? 1000;

  if (typeof services === 'undefined' || !services.Club || typeof UTSearchCriteriaDTO === 'undefined') {
    return { ok: false, error: 'NOT_READY' };
  }

  const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

  const searchPage = (offset) => new Promise((resolve) => {
    const criteria = new UTSearchCriteriaDTO();
    criteria.type = SearchType.PLAYER;
    criteria.count = pageSize;
    criteria.offset = offset;
    const timer = setTimeout(() => resolve({ timeout: true }), 30000);
    services.Club.search(criteria).observe(this, (sender, response) => {
      clearTimeout(timer);
      resolve(response);
    });
  });

  // De webapp bewaart de club in een cache en geeft die terug zonder EA te
  // vragen. Leegmaken zorgt dat we altijd de actuele club ophalen (bv. net
  // behaalde evo-levels). De webapp doet dit zelf ook na wijzigingen.
  try {
    repositories.Item.getClub().items.reset();
  } catch (e) {
    // Cache niet gevonden: dan halen we op wat de webapp geeft.
  }

  const byId = new Map();
  let offset = 0;
  let complete = false;

  for (let pageIndex = 0; pageIndex < maxPages; pageIndex++) {
    const response = await searchPage(offset);
    if (response.timeout) return { ok: false, error: 'TIMEOUT' };
    if (!response.success) return { ok: false, error: 'REQUEST_FAILED', status: response.status };

    const items = (response.response && response.response.items) || [];
    const before = byId.size;
    for (const item of items) {
      if (item && typeof item.isPlayer === 'function' && item.isPlayer()) byId.set(item.id, item);
    }

    if ((response.response && response.response.retrievedAll) || items.length === 0 || byId.size === before) {
      complete = true;
      break;
    }
    offset += pageSize;
    await sleep(delayMs); // rustig aan richting EA's servers
  }

  // Spelers buiten de club: SBC-opslag (dubbele spelers) en "niet toegewezen" (nieuwe items).
  // Alleen lezen, net als de Club-tab; deze kaarten kun je niet in een squad zetten.
  const observe = (observable) => new Promise((resolve) => {
    const timer = setTimeout(() => resolve({ timeout: true }), 30000);
    observable.observe(this, (sender, response) => {
      clearTimeout(timer);
      resolve(response);
    });
  });
  const extraItems = [];
  const extraProblems = [];
  const addExtra = (response, location) => {
    if (!response || response.timeout || !response.success) {
      extraProblems.push(location);
      return;
    }
    const data = response.response || response.data || {};
    for (const item of data.items || []) {
      if (item && typeof item.isPlayer === 'function' && item.isPlayer()) extraItems.push({ item, location });
    }
  };
  if (options.extras !== false && services.Item) {
    try {
      await sleep(delayMs);
      const storageCriteria = new UTSearchCriteriaDTO();
      storageCriteria.type = SearchType.PLAYER;
      storageCriteria.count = 100; // de SBC-opslag heeft maximaal 100 plekken
      addExtra(await observe(services.Item.searchStorageItems(storageCriteria)), 'storage');
    } catch (e) {
      extraProblems.push('storage');
    }
    try {
      await sleep(delayMs);
      addExtra(await observe(services.Item.requestUnassignedItems()), 'unassigned');
    } catch (e) {
      extraProblems.push('unassigned');
    }
  }

  // Namen van club/competitie/land komen uit de vertalingen van de webapp. De
  // sleutels bevatten het speljaar; dat zoeken we één keer op.
  const localize = (key) => {
    try {
      const value = services.Localization.localize(key);
      return value && value[0] !== '*' ? value : null;
    } catch (e) {
      return null;
    }
  };
  const items = [...byId.values()];
  const now = new Date().getFullYear();
  const probe = items.find((i) => i.leagueId > 0);
  const year = [now + 1, now, now + 2, now - 1].find((y) => probe && localize(`global.leagueFull.${y}.league${probe.leagueId}`)) || now + 1;

  const call = (item, method, fallback) => {
    try {
      return typeof item[method] === 'function' ? item[method]() : fallback;
    } catch (e) {
      return fallback;
    }
  };

  // Naam van de kaartsoort (rareflag), bv. "Icon" of "Team of the Week". Eerst
  // via de vertalingen, anders via de rarity-repository van de webapp. Die laatste
  // geeft bij de meeste soorten versleutelde tekst; alleen leesbare namen tellen.
  const readable = (value) => typeof value === 'string'
    && /^[\p{L}\p{N}][\p{L}\p{N} &'’.,:!+\-/()]{1,59}$/u.test(value.trim());
  const rarityNames = new Map();
  const rarityName = (flag) => {
    if (typeof flag !== 'number') return null;
    if (rarityNames.has(flag)) return rarityNames.get(flag);
    let name = localize(`item.raretype${flag}`);
    if (!readable(name)) {
      name = null;
      try {
        const rarity = repositories.Rarity && typeof repositories.Rarity.get === 'function' ? repositories.Rarity.get(flag) : null;
        if (rarity && readable(rarity.name)) name = rarity.name;
      } catch (e) {
        // niet beschikbaar in deze versie van de webapp
      }
    }
    rarityNames.set(flag, name);
    return name;
  };

  const clubDefinitions = new Set(items.map((item) => item.definitionId));
  const describe = (item) => {
      const data = item._staticData || {};
      const upgrades = item.upgrades || null;
      return {
        id: item.id,
        definitionId: item.definitionId,
        name: data.name,
        firstName: data.firstName,
        lastName: data.lastName,
        knownAs: data.knownAs,
        rating: item.rating,
        baseRating: call(item, 'getBaseRating', item.rating),
        preferredPosition: item.preferredPosition,
        possiblePositions: item.possiblePositions || [],
        upgradePositions: (upgrades && upgrades.positions) || [],
        attributes: call(item, 'getAttributes', item.attributes), // actueel, incl. EA-evo's
        baseAttributes: item.attributes,
        isGK: call(item, 'isGK', false),
        teamId: item.teamId,
        leagueId: item.leagueId,
        nationId: item.nationId,
        teamName: localize(`global.teamFull.${year}.team${item.teamId}`) || localize(`global.teamabbr15.${year}.team${item.teamId}`),
        leagueName: localize(`global.leagueFull.${year}.league${item.leagueId}`),
        nationName: localize(`search.nationName.nation${item.nationId}`),
        rareflag: item.rareflag,
        rarityName: rarityName(item.rareflag),
        limitedUse: call(item, 'isLimitedUse', false),
        evolved: call(item, 'isAcademyGraduate', false),
        evoInProgress: call(item, 'isEvolutionInProgress', false) || call(item, 'isEnrolledInAcademy', false),
      };
  };

  return {
    ok: true,
    complete,
    gameYear: year,
    items: items.map(describe),
    // Kaarten buiten de club, met waar ze staan en of je dezelfde speler al in je club hebt.
    extras: extraItems.map(({ item, location }) => ({
      ...describe(item),
      location,
      inClub: clubDefinitions.has(item.definitionId),
    })),
    extrasFailed: extraProblems,
  };
}

module.exports = { extractClub };
