<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/EvolutionHistory.php';

return [
    'geschiedenis: live evo bijwerken, nieuwe toevoegen, verdwenen afronden' => function () {
        $open = [
            ['id' => 1, 'ea_item_id' => '100', 'slot_id' => 10], // loopt nog
            ['id' => 2, 'ea_item_id' => '200', 'slot_id' => 20], // niet meer live: afgerond
        ];
        $live = [
            ['ea_item_id' => '100', 'slot_id' => 10, 'name' => 'A', 'current_level' => 3, 'total_levels' => 5],
            ['ea_item_id' => '300', 'slot_id' => 30, 'name' => 'B', 'current_level' => 1, 'total_levels' => 2],
        ];
        $plan = EvolutionHistory::plan($open, $live);
        assert_same([1], array_keys($plan['update']));
        assert_same(['300'], array_column($plan['insert'], 'ea_item_id'));
        assert_same([2], $plan['finish']);
    },

    'geschiedenis: dezelfde speler in een andere evo is een nieuwe regel' => function () {
        $open = [['id' => 1, 'ea_item_id' => '100', 'slot_id' => 10]];
        $live = [['ea_item_id' => '100', 'slot_id' => 11, 'name' => 'Volgende', 'current_level' => 1, 'total_levels' => 3]];
        $plan = EvolutionHistory::plan($open, $live);
        assert_same([], $plan['update']);
        assert_same(1, count($plan['insert']));
        assert_same([1], $plan['finish']);
    },
];
