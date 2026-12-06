<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/SquadAnalysis.php';

function squad_test_player(string $eaId, string $name, array $positions, int $shooting, int $ovr = 80): array
{
    return [
        'id' => (int) $eaId, 'ea_item_id' => $eaId, 'name' => $name, 'overall_rating' => $ovr,
        'pace' => 80, 'shooting' => $shooting, 'passing' => 70, 'dribbling' => 75, 'defending' => 40, 'physical' => 70,
        'gk_rating' => in_array('GK', $positions, true) ? $ovr : null, 'positions' => $positions, 'always_starter' => 0,
        'base' => ['overall_rating' => $ovr], 'base_positions' => $positions,
    ];
}

return [
    'squad-analyse: score van je squad en voorgestelde wissel in dezelfde formatie' => function () {
        $players = [
            '1' => squad_test_player('1', 'Keeper', ['GK'], 20, 85),
            '2' => squad_test_player('2', 'Zwakke spits', ['ST'], 60),
            '3' => squad_test_player('3', 'Goede spits', ['ST'], 92),
        ];
        $squad = ['starters' => [
            ['slot' => 0, 'position' => 'GK', 'ea_position_id' => 0, 'ea_item_id' => '1', 'chemistry' => 3],
            ['slot' => 1, 'position' => 'ST', 'ea_position_id' => 25, 'ea_item_id' => '2', 'chemistry' => 2],
        ]];

        $result = SquadAnalysis::analyze($squad, $players);

        assert_same([50, 92], [$result['starters'][0]['x'], $result['starters'][0]['y']], 'keeper op de juiste plek');
        assert_same(0, $result['missing']);
        assert_same(1, count($result['swaps']));
        assert_same('Goede spits', $result['swaps'][0]['suggested']['name']);
        assert_same(true, $result['best']['total_score'] > $result['total']);
        assert_same('Zwakke spits', $result['out'][0]['player']['name']);
        assert_same(0, count($result['moves']));
    },

    'squad-analyse: kaart die niet in de app staat telt als ontbrekend' => function () {
        $players = ['1' => squad_test_player('1', 'Keeper', ['GK'], 20, 85), '3' => squad_test_player('3', 'Spits', ['ST'], 90)];
        $squad = ['starters' => [
            ['slot' => 0, 'position' => 'GK', 'ea_position_id' => 0, 'ea_item_id' => '1', 'chemistry' => 3],
            ['slot' => 1, 'position' => 'ST', 'ea_position_id' => 25, 'ea_item_id' => '999', 'chemistry' => 0],
        ]];
        $result = SquadAnalysis::analyze($squad, $players);
        assert_same(1, $result['missing']);
        assert_same(null, $result['starters'][1]['score']);
    },
];
