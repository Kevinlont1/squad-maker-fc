const test = require('node:test');
const assert = require('node:assert/strict');
const { mapEvolutions, describeRequirement, describeAward } = require('../lib/map-evolutions');

// Gebaseerd op de echte evo "Studge Shuffle" uit de webapp.
const studge = {
  id: 2939, name: 'Studge Shuffle', description: 'Stylish finisher', categoryId: 0, category: 'Evolutions',
  status: 'NOT_STARTED', isActive: false, playerItemId: null, currentLevel: null, totalLevels: 4,
  timed: false, endTime: 1797962400, enrollEndTime: 1797357600, repeatable: false, unlimitedRepetitions: false,
  remainingRepetitions: 1, exclusivity: 'outfield',
  requirements: [
    { attribute: 'OVR', scope: 'MAX', targets: [82] },
    { attribute: 'POSITION', scope: 'EXACT', targets: [25] },
    { attribute: 'BASE_TRAITS_COUNT', scope: 'MAX', targets: [7] },
    { attribute: 'ICON_TRAITS_COUNT', scope: 'MAX', targets: [0] },
    { attribute: 'PACE', scope: 'MAX', targets: [90] },
  ],
  levels: [
    { level: 1, status: 'NOT_STARTED', awards: [
      { kind: 'ovr', key: 'OVR', name: 'Overall Rating', value: 7, max: 85 },
      { kind: 'subattribute', key: 'SHOT_POWER', name: 'Shot Power', value: 20, max: 85 },
      { kind: 'playstyle_plus', key: 'FINISHING_TRAILBLAZING', name: 'Gamechanger', value: 2, max: 1 },
    ], objectives: [{ title: 'Play 1 match in Squad Battles', state: 'NOT_STARTED', progress: 0 }] },
    { level: 2, status: 'NOT_STARTED', awards: [
      { kind: 'ovr', key: 'OVR', name: 'Overall Rating', value: 3, max: 84 },
      { kind: 'playstyle', key: 'PHYSICAL_EXPLOSIVE_SPRINT_BOOST', name: 'Quick Step', value: 1, max: 4 },
    ], objectives: [] },
  ],
  eligible: ['111', '222', '111'],
};

test('eisen worden leesbaar', () => {
  assert.equal(describeRequirement(studge.requirements[0]), 'OVR max 82');
  assert.equal(describeRequirement(studge.requirements[1]), 'Positie: ST');
  assert.equal(describeRequirement({ attribute: 'POSITION', scope: 'EXACT', targets: [18, 14] }), 'Positie: CAM of CM');
  assert.equal(describeRequirement({ attribute: 'POSITION_NEGATED', scope: 'EXACT', targets: [27, 23] }), 'Niet op positie: LW of RW');
  assert.equal(describeRequirement(studge.requirements[3]), 'Geen PlayStyles+');
  assert.equal(describeRequirement({ attribute: 'RARITY', scope: 'EXACT', targets: [3] }, { 3: 'Team of the Week' }), 'Kaarttype: Team of the Week');
  assert.equal(describeRequirement({ attribute: 'ACCELERATION', scope: 'BETWEEN', targets: [70, 80] }), 'Acceleration 70–80');
});

test('beloningen worden leesbaar', () => {
  assert.equal(describeAward(studge.levels[0].awards[0]), '+7 OVR (max 85)');
  assert.equal(describeAward(studge.levels[0].awards[1]), '+20 Shot Power (max 85)');
  assert.equal(describeAward(studge.levels[0].awards[2]), 'PlayStyle+ Gamechanger');
  assert.equal(describeAward({ kind: 'role', key: 'CAM_SHADOW_STRIKER', value: 3 }), 'Rol++ CAM – Shadow Striker');
  assert.equal(describeAward({ kind: 'weak_foot', key: 'WEAK_FOOT', value: 2, max: 4 }), '+2 Weak Foot (max 4★)');
});

test('evo wordt volledig gemapt met OVR-totaal, laagste cap, datums en unieke spelers', () => {
  const { items } = mapEvolutions({ enabled: true, categories: [{ name: 'Evolutions' }], slots: [studge] });
  const evo = items[0];
  assert.equal(evo.ea_slot_id, 2939);
  assert.equal(evo.ovr_boost, 10);
  assert.equal(evo.ovr_cap, 84);
  assert.equal(evo.ends_at, '2026-12-22T18:00:00.000Z');
  assert.deepEqual(evo.playstyles, ['PlayStyle+ Gamechanger', 'PlayStyle Quick Step']);
  assert.deepEqual(evo.eligible, ['111', '222']);
  assert.equal(evo.levels[0].objectives[0].title, 'Play 1 match in Squad Battles');
  assert.equal(evo.requirements.length, 5);
});

test('live evo staat bovenaan, daarna categorie-volgorde', () => {
  const rewards = { ...studge, id: 1, category: 'Rewards', isActive: false };
  const live = { ...studge, id: 2, category: 'Rewards', isActive: true, playerItemId: '999', currentLevel: 2 };
  const { items } = mapEvolutions({ enabled: true, categories: [{ name: 'Evolutions' }, { name: 'Rewards' }], slots: [rewards, studge, live] });
  assert.deepEqual(items.map((e) => e.ea_slot_id), [2, 2939, 1]);
  assert.equal(items[0].player_ea_item_id, '999');
});

test('academy uitgeschakeld geeft lege lijst', () => {
  assert.deepEqual(mapEvolutions({ enabled: false }).items, []);
});
