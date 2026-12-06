<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/ClubImport.php';
require_once __DIR__ . '/../src/EvolutionRepository.php';

/** Gescande kaart zoals scanner/scan.js hem wegschrijft. */
function card(array $overrides = []): array
{
    return array_merge([
        'ea_item_id' => '948853207949', 'ea_definition_id' => 1, 'name' => 'Summerville',
        'overall_rating' => 86, 'pace' => 89, 'shooting' => 80, 'passing' => 80, 'dribbling' => 86, 'defending' => 36, 'physical' => 54,
        'gk_rating' => null, 'primary_position' => 'LW', 'positions' => ['RM', 'LM', 'RW', 'LW'],
        'club' => 'West Ham', 'league' => 'Premier League', 'nation' => 'Netherlands',
        'is_loan' => false, 'ea_evolved' => true, 'ea_base_rating' => 78,
    ], $overrides);
}

/** Speler zoals PlayerRepository::all() hem teruggeeft (DB-rij + evo's toegepast). */
function stored(array $card, array $overrides = [], array $evolutions = []): array
{
    $row = array_merge([
        'id' => 7, 'ea_item_id' => (int) $card['ea_item_id'], 'name' => $card['name'],
        'overall_rating' => $card['overall_rating'], 'pace' => $card['pace'], 'shooting' => $card['shooting'],
        'passing' => $card['passing'], 'dribbling' => $card['dribbling'], 'defending' => $card['defending'],
        'physical' => $card['physical'], 'gk_rating' => $card['gk_rating'], 'club' => $card['club'],
        'league' => $card['league'], 'nation' => $card['nation'], 'is_loan' => 0, 'always_starter' => 1, 'notes' => 'mijn notitie',
        'positions' => array_reverse($card['positions']), 'primary_position' => $card['primary_position'],
    ], $overrides);

    return EvolutionRepository::applyTo($row, $evolutions);
}

return [
    'nieuwe kaart komt in "new"' => function () {
        $plan = ClubImport::plan([card()], [], false);
        assert_same(1, count($plan['new']));
        assert_same(0, count($plan['changed']));
    },

    'zelfde kaart (posities in andere volgorde) is ongewijzigd' => function () {
        $plan = ClubImport::plan([card()], [stored(card())], false);
        assert_same(1, count($plan['unchanged']));
        assert_same(0, count($plan['changed']));
    },

    'EA-evo voortgang wordt als wijziging gezien' => function () {
        $old = card(['overall_rating' => 84, 'shooting' => 76]);
        $plan = ClubImport::plan([card()], [stored($old)], false);
        assert_same(1, count($plan['changed']));
        assert_same(['overall_rating' => [84, 86], 'shooting' => [76, 80]], $plan['changed'][0]['changes']);
    },

    'geplande app-evolutions tellen niet mee in de vergelijking' => function () {
        $evo = ['id' => 1, 'name' => 'Pace', 'overall_boost' => 2, 'pace_boost' => 5, 'shooting_boost' => 0, 'passing_boost' => 0,
            'dribbling_boost' => 0, 'defending_boost' => 0, 'physical_boost' => 0, 'gk_boost' => 0, 'positions' => ['ST']];
        $plan = ClubImport::plan([card()], [stored(card(), [], [$evo])], false);
        assert_same(1, count($plan['unchanged']), 'evo-boosts en evo-posities mogen geen wijziging opleveren');
    },

    'speler die niet meer in de scan staat komt in "missing"' => function () {
        $plan = ClubImport::plan([], [stored(card())], false);
        assert_same(7, $plan['missing'][0]['id']);
    },

    'handmatig toegevoegde spelers (zonder EA-ID) worden nooit als missing gezien' => function () {
        $plan = ClubImport::plan([], [stored(card(), ['ea_item_id' => null])], false);
        assert_same(0, count($plan['missing']));
    },

    'nieuwe leenspelers alleen met vinkje' => function () {
        $loan = card(['ea_item_id' => '1', 'is_loan' => true]);
        assert_same(1, ClubImport::plan([$loan], [], false)['skipped_loans']);
        assert_same(1, count(ClubImport::plan([$loan], [], true)['new']));
    },

    'bestaande leenspeler blijft bijgewerkt worden, ook zonder vinkje' => function () {
        $loan = card(['is_loan' => true]);
        $plan = ClubImport::plan([$loan], [stored($loan, ['is_loan' => 1])], false);
        assert_same(1, count($plan['unchanged']));
    },

    'format geeft leesbare waarden' => function () {
        assert_same('RM/LW', ClubImport::format('positions', ['RM', 'LW']));
        assert_same('–', ClubImport::format('club', null));
        assert_same('ja', ClubImport::format('is_loan', true));
    },

    'loadScan filtert ongeldige kaarten en weigert onbekend formaat' => function () {
        $file = tempnam(sys_get_temp_dir(), 'scan');
        file_put_contents($file, json_encode(['version' => 1, 'scanned_at' => 'x', 'players' => [
            card(), card(['ea_item_id' => 'abc']), card(['pace' => 120]), card(['primary_position' => 'XX']),
        ]]));
        assert_same(1, count(ClubImport::loadScan($file)['players']));

        file_put_contents($file, json_encode(['version' => 99, 'players' => []]));
        try {
            ClubImport::loadScan($file);
            throw new LogicException('had moeten falen');
        } catch (RuntimeException $e) {
            assert_same(true, str_contains($e->getMessage(), 'onbekend formaat'));
        } finally {
            unlink($file);
        }
    },

    'loadScan neemt evolutions mee (v2) en accepteert oude scans zonder (v1)' => function () {
        $file = tempnam(sys_get_temp_dir(), 'scan');
        file_put_contents($file, json_encode(['version' => 2, 'scanned_at' => 'x', 'players' => [card()],
            'evolutions' => ['enabled' => true, 'items' => [['ea_slot_id' => 1, 'name' => 'Evo']]]]));
        assert_same(1, count(ClubImport::loadScan($file)['evolutions']['items']));

        file_put_contents($file, json_encode(['version' => 1, 'scanned_at' => 'x', 'players' => [card()]]));
        assert_same(null, ClubImport::loadScan($file)['evolutions']);
        unlink($file);
    },
];
