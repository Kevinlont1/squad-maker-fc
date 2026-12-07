<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Optimizer.php';

function optimizer_player(string $name, array $positions, int $pace, int $shooting, array $extra = []): array
{
    return $extra + [
        'name' => $name, 'overall_rating' => 80, 'pace' => $pace, 'shooting' => $shooting, 'passing' => 75,
        'dribbling' => 80, 'defending' => 40, 'physical' => 70, 'gk_rating' => null, 'positions' => $positions,
    ];
}

function optimizer_slots(): array
{
    return [
        ['position' => 'LW', 'x' => 18, 'y' => 16],
        ['position' => 'ST', 'x' => 50, 'y' => 8],
        ['position' => 'RW', 'x' => 82, 'y' => 16],
    ];
}

return [
    'vaste positie: speler komt op de gekozen positie, ook als een andere plek beter zou scoren' => function () {
        $players = [
            optimizer_player('Spits', ['ST'], 80, 92, ['always_starter' => 1, 'locked_position' => 'LW']),
            optimizer_player('Linksbuiten', ['LW'], 92, 80),
            optimizer_player('Rechtsbuiten', ['RW'], 92, 80),
            optimizer_player('Reserve', ['ST'], 70, 70),
        ];
        $result = Optimizer::bestLineup($players, optimizer_slots());
        $byPosition = array_column(array_map(static fn($a) => [$a['position'], $a['player']['name']], $result['assignments']), 1, 0);
        assert_same('Spits', $byPosition['LW']);
        assert_same('Rechtsbuiten', $byPosition['RW']);
    },

    'vaste positie die niet in de formatie zit geeft een duidelijke fout' => function () {
        $players = [
            optimizer_player('Spits', ['ST'], 80, 92, ['always_starter' => 1, 'locked_position' => 'CDM']),
            optimizer_player('A', ['LW'], 90, 80), optimizer_player('B', ['RW'], 90, 80),
        ];
        try {
            Optimizer::bestLineup($players, optimizer_slots());
            throw new RuntimeException('verwachtte een fout');
        } catch (InvalidArgumentException $e) {
            assert_same(true, str_contains($e->getMessage(), 'geen CDM'));
        }
    },

    'twee spelers vast op dezelfde enkele positie kan niet' => function () {
        $players = [
            optimizer_player('A', ['ST'], 80, 92, ['always_starter' => 1, 'locked_position' => 'ST']),
            optimizer_player('B', ['ST'], 80, 90, ['always_starter' => 1, 'locked_position' => 'ST']),
            optimizer_player('C', ['LW'], 90, 80),
        ];
        try {
            Optimizer::bestLineup($players, optimizer_slots());
            throw new RuntimeException('verwachtte een fout');
        } catch (InvalidArgumentException $e) {
            assert_same(true, str_contains($e->getMessage(), 'maar 1 ST-plek'));
        }
    },

    'automatische formatie slaat formaties zonder de vaste positie over' => function () {
        $players = [
            optimizer_player('Spits', ['ST'], 80, 92, ['always_starter' => 1, 'locked_position' => 'LW']),
            optimizer_player('A', ['ST'], 90, 80), optimizer_player('B', ['RW'], 90, 80),
        ];
        $formations = [
            'zonder LW' => [['position' => 'ST', 'x' => 50, 'y' => 8], ['position' => 'RW', 'x' => 82, 'y' => 16], ['position' => 'CAM', 'x' => 50, 'y' => 30]],
            'met LW' => optimizer_slots(),
        ];
        $result = Optimizer::bestFormation($players, $formations);
        assert_same('met LW', $result['formation']);
        assert_same(true, isset($result['skipped_formations']['zonder LW']));
    },
];
