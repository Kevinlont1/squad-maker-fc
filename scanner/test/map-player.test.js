const test = require('node:test');
const assert = require('node:assert/strict');
const { mapPlayer, mapClub } = require('../lib/map-player');
const { toPositionCode } = require('../lib/positions');

// Gebaseerd op echte items uit de webapp (Summerville met EA-evo, van der Sar als keeper).
const summerville = {
  id: 948853207949, definitionId: 12345, name: 'Summerville', knownAs: '---',
  rating: 86, baseRating: 78, preferredPosition: 27, possiblePositions: [12, 16, 23, 27], upgradePositions: [],
  attributes: [89, 80, 80, 86, 36, 54], baseAttributes: [89, 74, 70, 82, 36, 54],
  teamName: 'West Ham', leagueName: 'Premier League', nationName: 'Netherlands',
  limitedUse: false, evolved: true, evoInProgress: false,
};
const vanDerSar = {
  id: 1, name: 'van der Sar', knownAs: '---', rating: 89, baseRating: 89, preferredPosition: 0,
  possiblePositions: [0], attributes: [86, 89, 82, 89, 55, 93], isGK: true, limitedUse: false,
};

test('posities: geverifieerde EA-ID\'s en zijposities', () => {
  assert.equal(toPositionCode(0), 'GK');
  assert.equal(toPositionCode(27), 'LW');
  assert.equal(toPositionCode(4), 'CB');
  assert.equal(toPositionCode(26), 'ST');
  assert.equal(toPositionCode('cam'), 'CAM');
  assert.equal(toPositionCode(99), null);
});

test('evo-speler: actuele stats en rating, met basisrating erbij', () => {
  const { player, problem } = mapPlayer(summerville);
  assert.equal(problem, null);
  assert.equal(player.ea_item_id, '948853207949');
  assert.equal(player.overall_rating, 86);
  assert.equal(player.shooting, 80);
  assert.equal(player.passing, 80);
  assert.equal(player.ea_base_rating, 78);
  assert.equal(player.ea_evolved, true);
  assert.equal(player.primary_position, 'LW');
  assert.deepEqual(player.positions, ['RM', 'LM', 'RW', 'LW']);
  assert.equal(player.gk_rating, null);
  assert.equal(player.club, 'West Ham');
});

test('kaartsoort: rareflag en EA-naam, leeg als ze ontbreken', () => {
  const { player } = mapPlayer({ ...summerville, rareflag: 12, rarityName: ' Icon ' });
  assert.equal(player.card_rarity, 12);
  assert.equal(player.card_type, 'Icon');
  const plain = mapPlayer(summerville).player;
  assert.equal(plain.card_rarity, null);
  assert.equal(plain.card_type, null);
});

test('kaartsoort: versleutelde naam uit de webapp wordt genegeerd', () => {
  const { player } = mapPlayer({ ...summerville, rareflag: 161, rarityName: '9Éö±\u0005\u000b\u0016èçW¢ñ3\u0016.Éòº\u0012r' });
  assert.equal(player.card_rarity, 161);
  assert.equal(player.card_type, null);
  assert.equal(mapPlayer({ ...summerville, rareflag: 69, rarityName: 'Ads & Sponsorships' }).player.card_type, 'Ads & Sponsorships');
});

test('keeper krijgt gk_rating', () => {
  const { player } = mapPlayer(vanDerSar);
  assert.equal(player.primary_position, 'GK');
  assert.equal(player.gk_rating, 89);
  assert.equal(player.ea_evolved, false);
});

test('evo die een positie toevoegt, en voorkeurspositie die niet in de lijst staat', () => {
  const { player } = mapPlayer({ ...summerville, possiblePositions: [12], upgradePositions: [18], preferredPosition: 25 });
  assert.deepEqual(player.positions, ['ST', 'RM', 'CAM']);
});

test('knownAs wint van name als die gevuld is', () => {
  const { player } = mapPlayer({ ...summerville, knownAs: 'Crysencio' });
  assert.equal(player.name, 'Crysencio');
});

test('onleesbare items worden overgeslagen met een reden', () => {
  assert.match(mapPlayer({ ...summerville, attributes: [1, 2] }).problem, /stats ontbreken/);
  assert.match(mapPlayer({ ...summerville, name: '', knownAs: '---', firstName: '', lastName: '' }).problem, /geen naam/);
  assert.match(mapPlayer({ ...summerville, preferredPosition: 99, possiblePositions: [99] }).problem, /geen bekende positie/);
});

test('mapClub ontdubbelt op kaart-ID en sorteert op rating', () => {
  const { players, problems } = mapClub([vanDerSar, summerville, summerville, { ...summerville, id: 0 }]);
  assert.deepEqual(players.map((p) => p.name), ['van der Sar', 'Summerville']);
  assert.equal(problems.length, 1);
});

test('extras: SBC-opslag en niet toegewezen, met dubbel-markering', () => {
  const { mapExtras } = require('../lib/map-player');
  const base = {
    definitionId: 1, name: 'Watkins', rating: 83, preferredPosition: 25, possiblePositions: [25],
    attributes: [80, 82, 70, 78, 40, 80], isGK: false, rareflag: 1,
  };
  const extras = mapExtras([
    { ...base, id: 11, location: 'unassigned', inClub: false },
    { ...base, id: 12, name: 'Cucurella', rating: 86, preferredPosition: 7, possiblePositions: [7], location: 'storage', inClub: true },
    { ...base, id: 12, location: 'storage', inClub: true },
  ]);
  assert.equal(extras.length, 2, 'dubbele kaart-ID één keer');
  assert.equal(extras[0].name, 'Cucurella', 'hoogste rating eerst');
  assert.equal(extras[0].location, 'storage');
  assert.equal(extras[0].in_club, true);
  assert.equal(extras[1].location, 'unassigned');
  assert.equal(extras[1].in_club, false);
});
