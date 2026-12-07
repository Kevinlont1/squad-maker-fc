<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/ChemistryOptimizer.php';

/** Drie spitsplekken; losse toppers uit verschillende landen tegen iets zwakkere landgenoten. */
function chemopt_players(): array
{
    $p = static fn(string $name, string $nation, int $shooting, array $extra = []) => $extra + [
        'name' => $name, 'overall_rating' => 80, 'pace' => 85, 'shooting' => $shooting, 'passing' => 75,
        'dribbling' => 80, 'defending' => 40, 'physical' => 75, 'gk_rating' => null, 'positions' => ['ST'],
        'club' => $name . ' FC', 'league' => $name . ' League', 'nation' => $nation,
    ];
    return [
        $p('Topper A', 'Brazil', 95), $p('Topper B', 'Spain', 94), $p('Topper C', 'Italy', 93),
        $p('NL 1', 'Netherlands', 88), $p('NL 2', 'Netherlands', 87), $p('NL 3', 'Netherlands', 86),
    ];
}

function chemopt_slots(): array
{
    return [['position' => 'ST', 'x' => 30, 'y' => 10], ['position' => 'ST', 'x' => 50, 'y' => 10], ['position' => 'ST', 'x' => 70, 'y' => 10]];
}

return [
    'chemistry meewegen: kiest landgenoten als het doel anders niet gehaald wordt' => function () {
        $plain = Optimizer::bestLineup(chemopt_players(), chemopt_slots());
        assert_same(0, Chemistry::forLineup($plain['assignments'])['total'], 'zonder chemistry: de drie toppers, 0 chem');

        $result = ChemistryOptimizer::bestLineup(chemopt_players(), chemopt_slots(), 3);
        $names = array_map(static fn($a) => $a['player']['name'], $result['assignments']);
        sort($names);
        assert_same(['NL 1', 'NL 2', 'NL 3'], $names);
        assert_same(3, $result['chemistry']);
        assert_same(3, Chemistry::forLineup($result['assignments'])['total']);
    },

    'chemistry meewegen: vastgezette speler blijft staan' => function () {
        $players = chemopt_players();
        $players[0]['always_starter'] = 1;   // Topper A moet erin
        $result = ChemistryOptimizer::bestLineup($players, chemopt_slots(), 3);
        $names = array_map(static fn($a) => $a['player']['name'], $result['assignments']);
        assert_same(true, in_array('Topper A', $names, true));
        // Met Topper A erbij zijn 2 landgenoten het hoogst haalbare (1+1 = 2 chem).
        assert_same(2, $result['chemistry']);
    },

    'chemistry meewegen: als het doel al gehaald wordt verandert er niets' => function () {
        $result = ChemistryOptimizer::bestLineup(chemopt_players(), chemopt_slots(), 0);
        $plain = Optimizer::bestLineup(chemopt_players(), chemopt_slots());
        assert_same($plain['total_score'], $result['total_score']);
    },
];
