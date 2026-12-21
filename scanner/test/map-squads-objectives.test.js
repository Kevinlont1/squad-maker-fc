const test = require('node:test');
const assert = require('node:assert/strict');
const { mapSquads } = require('../lib/map-squads');
const { mapObjectives } = require('../lib/map-objectives');

// Gebaseerd op je echte squad "Kevin" (4-2-1-3).
const kevin = {
  id: 0, name: 'Kevin', isActive: true, formation: { id: 36, code: 'f4213', name: '4-2-1-3' },
  rating: 86, chemistry: 33, captainItemId: '959740321947',
  manager: { itemId: '943765665169', name: 'D. De Rossi', nationId: 27, leagueId: 13, nationName: 'Italy', leagueName: 'Premier League' },
  starters: [
    { index: 0, position: 'GK', uniquePosition: 0, itemId: '961586797775', chemistry: 3 },
    { index: 2, position: 'CB', uniquePosition: 4, itemId: '960133163477', chemistry: 3 },
    { index: 9, position: 'ST', uniquePosition: 25, itemId: null, chemistry: 0 },
  ],
  subs: ['1', '2', '2'], reserves: ['3'],
};

test('squad: posities, lege plek en unieke wissels', () => {
  const { squads, failed } = mapSquads({ squads: [{ id: 3, name: '', isActive: false, starters: [], subs: [], reserves: [] }, kevin, { id: 9, name: 'Kapot', error: true }] });
  assert.equal(squads[0].name, 'Kevin', 'actieve squad eerst');
  assert.equal(squads[0].formation, '4-2-1-3');
  assert.deepEqual(squads[0].starters.map((s) => s.position), ['GK', 'CB', 'ST']);
  assert.equal(squads[0].starters[1].ea_position_id, 4, 'RCB blijft bewaard voor de plek op het veld');
  assert.equal(squads[0].starters[2].ea_item_id, null);
  assert.deepEqual(squads[0].subs, ['1', '2']);
  assert.equal(squads[1].name, 'Squad 4', 'naamloze squad krijgt een naam');
  assert.deepEqual(failed, ['Kapot']);
  assert.deepEqual(squads[0].manager, { ea_item_id: '943765665169', name: 'D. De Rossi', nation: 'Italy', league: 'Premier League' });
  assert.equal(squads[1].manager, null, 'squad zonder manager');
});

test('manager: onvertaalde namen (*sleutel) worden niet bewaard', () => {
  const { mapManager } = require('../lib/map-squads');
  assert.deepEqual(mapManager({ itemId: '1', name: 'X', nationName: 'Germany', leagueName: '*global.leagueFull.2026.league2215' }),
    { ea_item_id: '1', name: 'X', nation: 'Germany', league: null });
});

const group = (overrides, tasks) => ({
  id: '1-5', source: 'ut', category: 'Milestones', title: 'G', subtitle: '', state: 'IN_PROGRESS',
  displayState: 'ACTIVE', expired: false, endTime: 1797016499, repeatable: false, priority: 1, tasks, ...overrides,
});

test('objectives: groepsstatus volgt de taken', () => {
  const { groups } = mapObjectives({ groups: [
    group({ id: 'a' }, [{ title: 'x', progress: 4, target: 4, status: 'claimed' }, { title: 'y', progress: 1, target: 3, status: 'in_progress' }]),
    group({ id: 'b' }, [{ title: 'x', progress: 4, target: 4, status: 'claimable' }]),
    group({ id: 'c', state: 'REWARDED' }, [{ title: 'x', progress: 1, target: 1, status: 'claimed' }]),
    group({ id: 'd', expired: true }, [{ title: 'x', progress: 0, target: 1, status: 'not_started' }]),
    group({ id: 'e' }, [{ title: 'x', progress: 0, target: 3, status: 'not_started' }]),
  ] });
  const byId = Object.fromEntries(groups.map((g) => [g.ea_group_id, g]));
  assert.equal(byId['ut:a'].status, 'in_progress');
  assert.equal(byId['ut:a'].tasks_done, 1);
  assert.equal(byId['ut:b'].status, 'claimable');
  assert.equal(byId['ut:c'].status, 'claimed');
  assert.equal(byId['ut:d'].status, 'expired');
  assert.equal(byId['ut:e'].status, 'not_started');
  assert.deepEqual(groups.map((g) => g.ea_group_id), ['ut:b', 'ut:a', 'ut:e', 'ut:c', 'ut:d'], 'te claimen eerst, verlopen laatst');
});

test('objectives: voortgang wordt begrensd en dubbele groepen samengevoegd', () => {
  const { groups, season } = mapObjectives({
    season: { title: 'Season 3', xp: 530, level: 0, totalLevels: 40, hasPremium: false, endTime: 1799913599 },
    groups: [group({}, [{ title: 'x', progress: 9, target: 4, status: 'claimed' }]), group({}, [])],
  });
  assert.equal(groups.length, 1);
  assert.equal(season.title, 'Season 3');
  assert.equal(season.ends_at, '2027-01-14T07:59:59.000Z');
});

test('seizoen: levels en beloningen worden leesbaar', () => {
  const { season } = mapObjectives({
    season: {
      title: 'Season 1', xp: 1200, level: 3, totalLevels: 40, hasPremium: false, endTime: 0,
      levels: [
        { level: 2, xp: 1000, premium: true, status: 'locked', flow: 'SINGLE', options: [{ default: true, rewards: [{ type: 'PACK', subType: 'PACK_GOLD', count: 2, untradeable: true }] }] },
        { level: 1, xp: 500, premium: false, status: 'claimed', flow: 'SINGLE', options: [{ default: true, rewards: [{ type: 'COIN', value: 1500, count: 1, gameMode: 'FUT' }] }] },
        { level: 2, xp: 1000, premium: false, status: 'claimable', flow: 'CHOICE', options: [
          { default: true, rewards: [{ type: 'ITEM', subType: 'PLAYER_ITEM_SPECIAL', gameMode: 'FUT', item: { name: 'Frenkie de Jong', rating: 86, isPlayer: true, rarityName: 'Season Reward' } }] },
          { default: false, rewards: [{ type: 'ITEM', subType: 'EVO_ITEM', gameMode: 'FUT', item: { name: 'Unlock', evoUnlock: true, evoSlot: 3040 } }] },
        ] },
        { level: 3, xp: 1500, premium: false, status: 'locked', flow: 'SINGLE', options: [{ default: true, rewards: [] }] },
      ],
    },
    groups: [],
  });
  assert.deepEqual(season.levels.map((l) => [l.level, l.premium]), [[1, false], [2, false], [2, true]], 'gesorteerd, lege levels weg');
  assert.equal(season.levels[0].options[0].rewards[0].label, '1.500 munten');
  assert.equal(season.levels[1].choice, true);
  assert.equal(season.levels[1].options[0].rewards[0].label, 'Frenkie de Jong · 86 · Season Reward');
  assert.equal(season.levels[1].options[1].rewards[0].kind, 'evo');
  assert.equal(season.levels[2].options[0].rewards[0].label, '2× Goud pack');
  assert.equal(season.levels[2].options[0].rewards[0].untradeable, true);
  assert.equal(season.levels[1].options[1].rewards[0].evo_slot, 3040);
});

test('seizoen: echte EA-vorm (kleine letters), cosmetica samengevoegd, andere modi apart', () => {
  const { season } = mapObjectives({
    season: {
      title: 'S', levels: [{ level: 1, xp: 1000, premium: false, status: 'claimed', flow: 'BUNDLE', options: [{ default: true, rewards: [
        { type: 'PACK', subType: 'PACK_SPECIAL', gameMode: 'FUT', packName: '2x 84+ Gold Players Pack', packDescription: 'Contains 2 Gold Player Items' },
        { type: 'ITEM', subType: 'VANITY_TIFO', gameMode: 'FUT', untradeable: true, item: { name: 'Cesc Fabregas' } },
        { type: 'ITEM', subType: 'VANITY_TIFO', gameMode: 'FUT', untradeable: true, item: { name: 'David Silva' } },
        { type: 'ITEM', subType: 'PLAYER_ITEM_SPECIAL', gameMode: 'FUT', item: { name: 'Unlock', playerPick: '1 of 3 80+ Gold Player Pick' } },
        { type: 'ITEM', subType: null, gameMode: 'CLUB', fcAsset: 'layer2top' },
      ] }] }],
    },
    groups: [],
  });
  const labels = season.levels[0].options[0].rewards.map((r) => r.label);
  assert.deepEqual(labels, ['2x 84+ Gold Players Pack', '2× Tifo', 'Player pick: 1 uit 3 80+ Gold', 'Layer2top']);
  const rewards = season.levels[0].options[0].rewards;
  assert.equal(rewards[1].detail, 'Cesc Fabregas, David Silva');
  assert.equal(rewards[3].kind, 'mode');
  assert.equal(rewards[3].game_mode, 'Clubs');
});
