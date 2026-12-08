<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/EvoChain.php';

function chain_card(array $extra = []): array
{
    return $extra + [
        'overall_rating' => 80, 'pace' => 70, 'shooting' => 60, 'passing' => 75, 'dribbling' => 78, 'defending' => 80, 'physical' => 76,
        'positions' => ['CB'], 'weak_foot' => 3, 'skill_moves' => 2, 'playstyles' => 2, 'playstyles_plus' => 0,
        'card_type' => 'Rare', 'card_style' => 'gold',
    ];
}

function chain_evo(string $name, array $requirements, array $levels, bool $repeatable = false): array
{
    static $slot = 100;
    return ['slot_id' => ++$slot, 'name' => $name, 'requirements' => $requirements, 'is_active' => 0, 'repeatable' => $repeatable,
        'levels' => array_map(static fn($rewards) => ['rewards' => $rewards, 'objectives' => []], $levels)];
}

return [
    'evo-eisen: OVR/PAC-max, posities, PlayStyles en kaarttype' => function () {
        $card = chain_card();
        assert_same(true, EvoRequirements::check(['OVR max 82', 'Positie: CB of CDM', 'PAC max 85', 'PlayStyles max 7', 'Geen PlayStyles+'], $card)['ok']);
        assert_same(false, EvoRequirements::checkOne('OVR max 79', $card));
        assert_same(false, EvoRequirements::checkOne('Niet op positie: CB of LB', $card));
        assert_same(true, EvoRequirements::checkOne('Geen kaarttype: Base Icon of Base Hero', $card));
        assert_same(false, EvoRequirements::checkOne('Geen kaarttype: Base Icon of Base Hero', chain_card(['card_style' => 'icon', 'card_type' => 'Icon'])));
        assert_same(null, EvoRequirements::checkOne('PlayStyles max 2', chain_card(['playstyles' => null])), 'onbekend blijft onbekend');
        assert_same(null, EvoRequirements::check(['OVR max 82', 'PlayStyles max 2'], chain_card(['playstyles' => null]))['ok']);
    },

    'evo-schatting: keeper (echte EA-preview Safe as Houses, 70 -> 78) klopt exact' => function () {
        $start = ['overall_rating' => 70, 'pace' => 68, 'shooting' => 65, 'passing' => 66, 'dribbling' => 73, 'defending' => 40, 'physical' => 69,
            'positions' => ['GK'], 'weak_foot' => 4, 'skill_moves' => 1, 'playstyles' => 2, 'playstyles_plus' => 0, 'card_type' => null, 'card_style' => null];
        $evo = chain_evo('Safe as Houses', [], [
            ['+8 OVR (max 84)', 'PlayStyle+ 1v1 Close Down', '+15 Acceleration (max 45)', '+15 Reactions (max 80)', '+8 GK Kicking (max 78)', '+10 GK Reflexes (max 83)'],
            ['PlayStyle Deflector', 'PlayStyle Pinged Pass', '+15 Sprint Speed (max 45)', '+8 GK Diving (max 81)', '+10 GK Handling (max 84)', '+15 Positioning (max 86)'],
        ]);
        $after = EvoChain::estimate($start, $evo);
        foreach (['overall_rating' => 78, 'pace' => 76, 'shooting' => 75, 'passing' => 74, 'dribbling' => 83, 'defending' => 45, 'physical' => 84, 'playstyles' => 4, 'playstyles_plus' => 1] as $field => $expected) {
            assert_same($expected, $after[$field], $field);
        }
    },

    'evo-schatting: OVR-cap, sub-stats naar hoofdstats en nieuwe positie' => function () {
        $evo = chain_evo('Test', [], [['+3 OVR (max 82)', '+10 Sprint Speed (max 90)', '+10 Acceleration (max 75)', 'Positie RB']]);
        $after = EvoChain::estimate(chain_card(), $evo);
        assert_same(82, $after['overall_rating'], 'OVR stopt op de max');
        // Sprint +10 (70->80) * 0.55 = 5.5, Acceleration +5 (70->75, max) * 0.45 = 2.25 -> PAC 70 + 7.75 = 78
        assert_same(78, $after['pace']);
        assert_same(['CB', 'RB'], $after['positions']);
    },

    'evo-chain: na een evo vallen evo\'s met een te lage OVR-max af' => function () {
        $big = chain_evo('Grote boost', ['OVR max 82'], [['+5 OVR (max 86)']]);
        $small = chain_evo('Kleine boost', ['OVR max 83'], [['+2 OVR (max 85)']]);
        $rbOnly = chain_evo('Alleen RB', ['Positie: RB'], [['+1 OVR (max 90)']]);
        $card = chain_card();

        $first = EvoChain::nextOptions($card, [$big, $small, $rbOnly], []);
        assert_same(['Grote boost', 'Kleine boost'], array_map(static fn($o) => $o['evo']['name'], $first));

        $steps = EvoChain::run($card, [$big]);
        assert_same(85, $steps[0]['after']['overall_rating']);
        assert_same([], EvoChain::nextOptions($steps[0]['after'], [$big, $small, $rbOnly], [$big['slot_id']]), 'OVR 85 is te hoog voor de rest');
    },
];
