<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/EaEvolutionRepository.php';

function candidate_player(string $name, int $ovr): array
{
    return ['id' => crc32($name), 'name' => $name, 'overall_rating' => $ovr, 'base' => ['overall_rating' => $ovr]];
}

return [
    'verwachte OVR: boost tot de cap, nooit omlaag' => function () {
        $evo = ['ovr_boost' => 7, 'ovr_cap' => 85];
        assert_same(82, EaEvolutionRepository::expectedOvr(75, $evo));
        assert_same(85, EaEvolutionRepository::expectedOvr(80, $evo));
        assert_same(87, EaEvolutionRepository::expectedOvr(87, $evo), 'speler boven de cap houdt zijn OVR');
        assert_same(83, EaEvolutionRepository::expectedOvr(76, ['ovr_boost' => 7, 'ovr_cap' => null]));
    },

    'kandidaten: grootste winst eerst, onbekende kaarten overgeslagen' => function () {
        $evo = ['ovr_boost' => 10, 'ovr_cap' => 84];
        $players = ['1' => candidate_player('A', 82), '2' => candidate_player('B', 70), '3' => candidate_player('C', 76)];
        $list = EaEvolutionRepository::candidates($evo, ['1', '2', '3', '999'], $players);
        assert_same(['B', 'C', 'A'], array_map(static fn($c) => $c['player']['name'], $list));
        assert_same([10, 8, 2], array_column($list, 'gain'));
    },

    'kandidaten: bij gelijke winst de hoogste uitkomst eerst' => function () {
        $evo = ['ovr_boost' => 5, 'ovr_cap' => null];
        $players = ['1' => candidate_player('Laag', 70), '2' => candidate_player('Hoog', 80)];
        $list = EaEvolutionRepository::candidates($evo, ['1', '2'], $players);
        assert_same('Hoog', $list[0]['player']['name']);
    },
];
