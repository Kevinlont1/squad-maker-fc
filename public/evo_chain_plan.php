<?php
require_once __DIR__ . '/_bootstrap.php';

// Zet een evo-chain om naar geplande evo's op de speler (één per stap).

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed');
}
require_csrf();

$eaItemId = (string) ($_POST['item'] ?? '');
$player = null;
foreach (PlayerRepository::all() as $candidate) {
    if ((string) ($candidate['ea_item_id'] ?? '') === $eaItemId) {
        $player = $candidate;
        break;
    }
}
$evos = [];
foreach (array_map('intval', explode(',', (string) ($_POST['chain'] ?? ''))) as $slot) {
    $evo = $slot > 0 ? EaEvolutionRepository::find($slot) : null;
    if ($evo) {
        $evos[] = $evo;
    }
}
$back = url('/evo_chain.php') . '?item=' . rawurlencode($eaItemId) . ($evos ? '&chain=' . implode(',', array_column($evos, 'slot_id')) : '');

if (!$player || !$evos) {
    flash('error', 'Deze chain kon niet gepland worden. Kies de speler en evolutions opnieuw.');
    header('Location: ' . $back);
    exit;
}

$previews = EaEvolutionRepository::previewsForItem($eaItemId);
$exactFirst = isset($previews[(int) $evos[0]['slot_id']])
    ? EaEvolutionRepository::withCurrentCard($previews[(int) $evos[0]['slot_id']], $player)
    : null;
$steps = EvoChain::run(EvoChain::startCard($player, $previews), $evos, $exactFirst);

$existingByName = array_column(EvolutionRepository::all(), 'id', 'name');
$columns = ['overall_rating' => 'overall_boost', 'pace' => 'pace_boost', 'shooting' => 'shooting_boost', 'passing' => 'passing_boost',
    'dribbling' => 'dribbling_boost', 'defending' => 'defending_boost', 'physical' => 'physical_boost'];
foreach ($steps as $index => $step) {
    $name = mb_substr($step['evo']['name'] . ' – ' . $player['name'], 0, 100);
    $data = [
        'name' => $name,
        'notes' => $step['exact']
            ? 'Exact volgens EA (evo-chain, stap ' . ($index + 1) . ')'
            : 'Geschat door de app (evo-chain, stap ' . ($index + 1) . ')',
        'gk_boost' => 0,
    ];
    foreach ($columns as $stat => $column) {
        $data[$column] = max(0, (int) $step['after'][$stat] - (int) $step['before'][$stat]);
    }
    if (!empty($player['gk_rating'])) {
        $data['gk_boost'] = $data['overall_boost'];
    }
    $positions = array_values(array_diff($step['after']['positions'], $step['before']['positions']));
    $id = EvolutionRepository::save(isset($existingByName[$name]) ? (int) $existingByName[$name] : null, $data, $positions);
    EvolutionRepository::attachToPlayer((int) $player['id'], $id);
}

flash('ok', sprintf(
    '%d evo%s gepland op %s (eindkaart %d OVR). De opstelling en squads rekenen ermee; weghalen kan via het spelersformulier.',
    count($steps),
    count($steps) === 1 ? '' : "'s",
    $player['name'],
    (int) $steps[count($steps) - 1]['after']['overall_rating']
));
header('Location: ' . $back);
exit;
