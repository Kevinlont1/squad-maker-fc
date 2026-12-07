<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Chemistry.php';

function chem_player(string $club, string $league, string $nation, array $positions = ['CM']): array
{
    return ['name' => $club . $nation, 'club' => $club, 'league' => $league, 'nation' => $nation, 'positions' => $positions, 'overall_rating' => 80];
}

return [
    'teamrating: echte EA-squad (11 basis + 7 wissels) geeft 86, net als EA' => function () {
        $starters = [89, 81, 84, 87, 85, 88, 90, 84, 86, 85, 87];
        $subs = [87, 84, 85, 84, 86, 87, 86];
        assert_same(86, Chemistry::teamRating([...$starters, ...$subs]));
        assert_same(87, Chemistry::teamRating($starters));
    },

    'chemistry: club-, competitie- en landpunten opgeteld en afgekapt op 3' => function () {
        $lineup = [
            ['position' => 'CM', 'player' => chem_player('AZ', 'Eredivisie', 'Netherlands')],
            ['position' => 'CM', 'player' => chem_player('AZ', 'Eredivisie', 'Netherlands')],
            ['position' => 'CM', 'player' => chem_player('Ajax', 'Eredivisie', 'Belgium')],
            ['position' => 'CM', 'player' => chem_player('Spurs', 'Premier League', 'England')],
        ];
        $chem = Chemistry::forLineup($lineup);
        // AZ: club 2 (1) + Eredivisie 3 (1) + NL 2 (1) = 3; Ajax: alleen Eredivisie (1); Spurs: niets.
        assert_same([3, 3, 1, 0], $chem['per_slot']);
        assert_same(7, $chem['total']);
    },

    'chemistry: buiten positie is 0 en telt niet mee voor anderen' => function () {
        $lineup = [
            ['position' => 'CM', 'player' => chem_player('AZ', 'Eredivisie', 'Netherlands')],
            ['position' => 'ST', 'player' => chem_player('AZ', 'Eredivisie', 'Netherlands', ['CM'])],
        ];
        assert_same([0, 0], Chemistry::forLineup($lineup)['per_slot']);
    },

    'chemistry: Icon heeft altijd 3 en telt mee voor elke competitie' => function () {
        $icon = ['name' => 'Icon', 'club' => 'ICON', 'league' => 'Icons', 'nation' => 'Norway', 'positions' => ['CM']];
        $lineup = [
            ['position' => 'CM', 'player' => $icon],
            ['position' => 'CM', 'player' => chem_player('Como', 'Serie A', 'Argentina')],
            ['position' => 'CM', 'player' => chem_player('Milan', 'Serie A', 'USA')],
        ];
        // Serie A: 2 spelers + Icon = 3 -> 1 punt.
        assert_same([3, 1, 1], Chemistry::forLineup($lineup)['per_slot']);
    },
];
