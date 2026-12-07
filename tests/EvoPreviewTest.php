<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/EaEvolutionRepository.php';

/** Echte preview: Eriksson in Semiconductor. */
function eriksson_preview(): array
{
    $card = static fn(int $ovr, array $s, array $pos = ['CB']) => [
        'overall_rating' => $ovr, 'pace' => $s[0], 'shooting' => $s[1], 'passing' => $s[2], 'dribbling' => $s[3],
        'defending' => $s[4], 'physical' => $s[5], 'positions' => $pos, 'weak_foot' => 3, 'skill_moves' => 2, 'playstyles' => 4, 'playstyles_plus' => 0,
    ];
    return [
        'base' => $card(83, [54, 46, 72, 66, 84, 82]),
        'levels' => [$card(86, [76, 46, 79, 70, 86, 84], ['CB', 'RB'])],
        'final' => $card(86, [76, 46, 79, 70, 86, 84], ['CB', 'RB']),
        'fetched_at' => '2026-12-07 10:00:00',
    ];
}

return [
    'preview wordt een geplande evo met exacte boosts en nieuwe posities' => function () {
        $plan = EaEvolutionRepository::planFromPreview(['name' => 'Semiconductor'], ['name' => 'Eriksson', 'gk_rating' => null], eriksson_preview());
        assert_same('Semiconductor – Eriksson', $plan['data']['name']);
        assert_same(3, $plan['data']['overall_boost']);
        assert_same(22, $plan['data']['pace_boost']);
        assert_same(0, $plan['data']['shooting_boost']);
        assert_same(7, $plan['data']['passing_boost']);
        assert_same(2, $plan['data']['physical_boost']);
        assert_same(0, $plan['data']['gk_boost']);
        assert_same(['RB'], $plan['positions']);
        assert_same(true, str_contains($plan['data']['notes'], '07-12-2026'));
    },

    'al geëvolueerde kaart: startkaart is de huidige kaart, niet EA\'s oude basiskaart' => function () {
        // Echte situatie (Dijkstra): EA's preview geeft als start nog de kaart van vóór de EA-evo (70),
        // terwijl de kaart in de club 81 is. De levels bouwen voort op de 81-kaart.
        $card = static fn(int $ovr, array $s) => [
            'overall_rating' => $ovr, 'pace' => $s[0], 'shooting' => $s[1], 'passing' => $s[2], 'dribbling' => $s[3],
            'defending' => $s[4], 'physical' => $s[5], 'positions' => ['CB'], 'weak_foot' => 3, 'skill_moves' => 2, 'playstyles' => 2, 'playstyles_plus' => 0,
        ];
        $preview = [
            'base' => $card(70, [83, 53, 64, 70, 61, 66]),
            'levels' => [$card(86, [83, 77, 86, 86, 81, 81])],
            'final' => $card(86, [83, 77, 86, 86, 81, 81]),
            'fetched_at' => '2026-12-07 10:00:00',
        ];
        $player = [
            'name' => 'Dijkstra', 'gk_rating' => null, 'ea_evolved' => 1,
            'base' => ['overall_rating' => 81, 'pace' => 83, 'shooting' => 53, 'passing' => 70, 'dribbling' => 76, 'defending' => 79, 'physical' => 79],
            'base_positions' => ['CB', 'RB'],
        ];

        $current = EaEvolutionRepository::withCurrentCard($preview, $player);
        assert_same(81, $current['base']['overall_rating']);
        assert_same(79, $current['base']['defending']);
        assert_same(['CB', 'RB'], $current['base']['positions']);
        assert_same(null, $current['base']['weak_foot']);

        $plan = EaEvolutionRepository::planFromPreview(['name' => 'Semiconductor'], $player, $preview);
        assert_same(5, $plan['data']['overall_boost']);
        assert_same(2, $plan['data']['defending_boost']);
        assert_same(16, $plan['data']['passing_boost']);
        assert_same([], $plan['positions']);
    },

    'bij een keeper telt de OVR-winst ook als keeper-boost' => function () {
        $plan = EaEvolutionRepository::planFromPreview(['name' => 'Safe as Houses'], ['name' => 'Keeper', 'gk_rating' => 80], eriksson_preview());
        assert_same(3, $plan['data']['gk_boost']);
    },
];
