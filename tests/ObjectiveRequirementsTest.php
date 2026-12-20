<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/ObjectiveRequirements.php';
require_once __DIR__ . '/../src/ChemistryOptimizer.php';

function objective_players(): array
{
    $p = static fn(string $name, string $club, string $league, string $nation, int $shooting = 80, array $positions = ['ST']) => [
        'name' => $name, 'club' => $club, 'league' => $league, 'nation' => $nation, 'overall_rating' => 80,
        'pace' => 85, 'shooting' => $shooting, 'passing' => 75, 'dribbling' => 80, 'defending' => 40, 'physical' => 75,
        'gk_rating' => null, 'positions' => $positions, 'card_rarity' => 1, 'card_type' => 'Rare',
    ];
    return [
        $p('A', 'Arsenal', 'Premier League', 'England', 95), $p('B', 'Spurs', 'Premier League', 'Netherlands', 70),
        $p('C', 'Manchester Utd', 'Premier League', 'Portugal', 94), $p('D', 'Club América', 'Liga BBVA MX', 'Mexico', 60),
        $p('E', 'Juventus FC', 'Serie A Enilive', 'United States', 93), $p('F', 'Chelsea', 'Barclays Women’s Super League', 'England', 65),
    ];
}

return [
    'objective-eisen: verschillende schrijfwijzen worden herkend en gekoppeld aan je club' => function () {
        $parser = new ObjectiveRequirements(objective_players());
        $texts = static fn(string $description) => array_column($parser->parse($description)['requirements'], 'text');
        assert_same(['min. 3 spelers uit de Liga BBVA MX'], $texts('Win 3 matches with min. 3 Liga BBVA MX players in your starting 11.'));
        assert_same(['min. 2 spelers uit United States'], $texts('Play 3 matches while having at least 2 players from USA in your starting 11.'));
        assert_same(['min. 1 speler van club Manchester Utd'], $texts('Score 10 goals in any FUT game mode using a player from Manchester United (Premier League).'));
        assert_same(['min. 1 speler van club Arsenal', 'min. 1 speler van club Spurs'],
            $texts('Assist with a cross in 4 separate matches while having min 1 player from both Premier League Arsenal and Spurs in your starting 11 in any FUT game mode.'));
        assert_same(['min. 1 speler uit de Serie A Enilive'], $texts('Score 3 goals using players from the Serie A.'));
        assert_same(['min. 1 speler uit de Premier League', 'min. 1 speler uit de Barclays Women’s Super League'],
            $texts("Score 5 goals while having at least 1 player from any Premier League team and 1 player from any Women's Super League team in your starting 11."));
        assert_same(['min. 1 speler van club Chelsea'], $texts('Play 10 matches with min. 1 Men’s Chelsea player in your starting 11.'));
        assert_same([], $texts('Win 10 Rivals matches.'));
        assert_same(['alleen First Owned-spelers'], $parser->parse('Win 25 matches with a starting squad of First Owned players.')['unsupported']);
    },

    'objective-eisen: de opstelling haalt het minimum, ook met zwakkere spelers' => function () {
        $slots = [['position' => 'ST', 'x' => 30, 'y' => 10], ['position' => 'ST', 'x' => 50, 'y' => 10], ['position' => 'ST', 'x' => 70, 'y' => 10]];
        $requirements = [['field' => 'league', 'value' => 'Liga BBVA MX', 'min' => 1], ['field' => 'nation', 'value' => 'Netherlands', 'min' => 1]];
        $result = ChemistryOptimizer::bestLineup(objective_players(), $slots, 0, null, $requirements);
        $names = array_map(static fn($a) => $a['player']['name'], $result['assignments']);
        sort($names);
        assert_same(['A', 'B', 'D'], $names, 'de sterkste (A) plus wie nodig is voor de eisen');
        assert_same(0, $result['requirements_shortfall']);
    },
];
