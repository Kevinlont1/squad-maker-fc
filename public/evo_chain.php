<?php
require_once __DIR__ . '/_bootstrap.php';

// Evo-chain: meerdere evolutions na elkaar op één kaart. ?item=EA-kaart-ID&chain=slot1,slot2,...

$eaItemId = (string) ($_GET['item'] ?? '');
$player = null;
foreach (PlayerRepository::all() as $candidate) {
    if ((string) ($candidate['ea_item_id'] ?? '') === $eaItemId) {
        $player = $candidate;
        break;
    }
}
if (!$player) {
    http_response_code(404);
    $pageTitle = 'Evo-chain';
    require __DIR__ . '/partials/header.php';
    echo '<p class="empty-state">Speler niet gevonden. Kies een speler via <a href="' . url('/evolutions.php') . '#speler-zoeken">Evolutions &rarr; Speler opzoeken</a>.</p>';
    require __DIR__ . '/partials/footer.php';
    exit;
}

$playerRecord = $player;
$allEvos = EaEvolutionRepository::all();
// Evo's die je al gedaan hebt komen niet in de keuzes (wel als ze al in de chain staan).
$openEvos = array_values(array_filter($allEvos, static fn($e) => !$e['done']));
$evosBySlot = [];
foreach ($allEvos as $evo) {
    $evosBySlot[(int) $evo['slot_id']] = $evo;
}
$chainSlots = array_values(array_filter(
    array_map('intval', explode(',', (string) ($_GET['chain'] ?? ''))),
    static fn(int $slot) => isset($evosBySlot[$slot])
));
$chainEvos = array_map(static fn(int $slot) => $evosBySlot[$slot], $chainSlots);

$previews = EaEvolutionRepository::previewsForItem($eaItemId);
$start = EvoChain::startCard($player, $previews);
$exactFirst = $chainSlots && isset($previews[$chainSlots[0]])
    ? EaEvolutionRepository::withCurrentCard($previews[$chainSlots[0]], $player)
    : null;
$steps = EvoChain::run($start, $chainEvos, $exactFirst);
$final = $steps ? $steps[count($steps) - 1]['after'] : $start;

// Mogelijke volgende evo's. Voor de eerste stap weten we het zeker uit EA's eigen eisencontrole.
$options = EvoChain::nextOptions($final, $openEvos, $chainSlots);
if (!$chainSlots) {
    $eligible = [];
    foreach (EaEvolutionRepository::eligibleBySlot() as $slot => $ids) {
        if (in_array($eaItemId, $ids, true)) {
            $eligible[$slot] = true;
        }
    }
    $options = array_values(array_filter($options, static fn($o) => isset($eligible[(int) $o['evo']['slot_id']])));
    foreach ($options as &$option) {
        $option['sure'] = true;
        $option['unknown'] = [];
    }
    unset($option);
}

$chainUrl = static fn(array $slots): string => url('/evo_chain.php') . '?item=' . rawurlencode($eaItemId)
    . ($slots ? '&chain=' . implode(',', $slots) : '');
const CHAIN_STATS = ['pace' => 'PAC', 'shooting' => 'SHO', 'passing' => 'PAS', 'dribbling' => 'DRI', 'defending' => 'DEF', 'physical' => 'PHY'];
const CHAIN_GK_STATS = ['pace' => 'DIV', 'shooting' => 'HAN', 'passing' => 'KIC', 'dribbling' => 'REF', 'defending' => 'SPD', 'physical' => 'POS'];
$statLabels = in_array('GK', $start['positions'], true) ? CHAIN_GK_STATS : CHAIN_STATS;

$pageTitle = 'Evo-chain: ' . $player['name'];
require __DIR__ . '/partials/header.php';
?>

<p><a href="<?= url('/evolutions.php') ?>?speler=<?= rawurlencode($player['name']) ?>#speler-zoeken">&larr; Evolutions van <?= h($player['name']) ?></a></p>

<p class="hint">Kies een evolution en kijk welke evolutions de kaart daarna nog kan doen. Stap 1 is exact als je het resultaat bij EA hebt opgevraagd;
    de stappen daarna schat de app (EA rekent alleen met kaarten die echt bestaan). OVR klopt vrijwel altijd, de andere stats kunnen een paar punten afwijken.</p>

<div class="chain">
    <div class="chain-card is-start">
        <span class="chain-label">Nu</span>
        <b class="chain-ovr"><?= (int) $start['overall_rating'] ?></b>
        <span class="chain-pos"><?= h(implode('/', $start['positions'])) ?></span>
    </div>

    <?php foreach ($steps as $index => $step): ?>
        <?php $before = $step['before']; $after = $step['after']; $gain = $after['overall_rating'] - $before['overall_rating']; ?>
        <div class="chain-arrow" aria-hidden="true">&rarr;</div>
        <div class="chain-card<?= $step['requirements']['ok'] === false ? ' is-invalid' : '' ?>">
            <span class="chain-label">Stap <?= $index + 1 ?> &middot; <?= $step['exact'] ? '<span class="chain-exact">exact (EA)</span>' : '<span class="chain-estimate">geschat</span>' ?></span>
            <a class="chain-name" href="<?= url('/evolution_ea.php') ?>?slot=<?= (int) $step['evo']['slot_id'] ?>&amp;item=<?= rawurlencode($eaItemId) ?>#resultaat"><?= h($step['evo']['name']) ?></a>
            <b class="chain-ovr"><?= (int) $after['overall_rating'] ?><?php if ($gain > 0): ?><small>+<?= $gain ?></small><?php endif; ?></b>
            <span class="chain-pos"><?= h(implode('/', $after['positions'])) ?></span>
            <div class="chain-stats">
                <?php foreach ($statLabels as $stat => $label): ?>
                    <?php $diff = $after[$stat] - $before[$stat]; ?>
                    <span class="<?= $diff > 0 ? 'is-up' : '' ?>"><?= $label ?> <?= (int) $after[$stat] ?><?= $diff > 0 ? '<small>+' . $diff . '</small>' : '' ?></span>
                <?php endforeach; ?>
            </div>
            <?php if ($step['requirements']['ok'] === false): ?>
                <p class="chain-warning">Voldoet hier niet aan: <?= h(implode(', ', array_column(array_filter($step['requirements']['checks'], static fn($c) => $c['ok'] === false), 'text'))) ?></p>
            <?php endif; ?>
            <div class="chain-actions">
                <?php if ($index === 0 && !$step['exact']): ?>
                    <a href="<?= url('/evolution_ea.php') ?>?slot=<?= (int) $step['evo']['slot_id'] ?>&amp;item=<?= rawurlencode($eaItemId) ?>#resultaat" title="Vraag het exacte resultaat op bij EA">exact opvragen</a>
                <?php endif; ?>
                <a href="<?= h($chainUrl(array_slice($chainSlots, 0, $index))) ?>" title="Deze stap en alles erna weghalen">&times; weghalen</a>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<?php if ($steps): ?>
    <?php
    $totalGain = $final['overall_rating'] - $start['overall_rating'];
    $exactCount = count(array_filter($steps, static fn($s) => $s['exact']));
    $newPositions = array_values(array_diff($final['positions'], $start['positions']));
    // Kaart zoals hij nu is, en de eindkaart in evo-ontwerp met de boosts gemarkeerd.
    $asCard = static function (array $card, bool $evolved) use ($player, $start): array {
        $result = $player;
        foreach (['overall_rating', 'pace', 'shooting', 'passing', 'dribbling', 'defending', 'physical'] as $stat) {
            $result[$stat] = (int) $card[$stat];
        }
        $result['primary_position'] = in_array($player['primary_position'] ?? '', $card['positions'], true)
            ? $player['primary_position'] : ($card['positions'][0] ?? '');
        $result['always_starter'] = 0;
        $result['boosts'] = [];
        if ($evolved) {
            $result['ea_evolved'] = 1;
            foreach (['pace', 'shooting', 'passing', 'dribbling', 'defending', 'physical'] as $stat) {
                $result['boosts'][$stat] = (int) $card[$stat] - (int) $start[$stat];
            }
        }
        return $result;
    };
    $cardLabels = $statLabels;
    $cardShowBoosts = true;
    ?>
    <section class="chain-showcase" aria-label="Kaart voor en na de chain">
        <figure class="chain-showcase-card">
            <?php $player = $asCard($start, false); $cardLarge = false; require __DIR__ . '/partials/player_card.php'; ?>
            <figcaption>Nu</figcaption>
        </figure>
        <div class="chain-showcase-arrow" aria-hidden="true">
            <span><?= $totalGain > 0 ? '+' . $totalGain : '±0' ?></span>
            <b>&rarr;</b>
            <small><?= count($steps) ?> evo<?= count($steps) === 1 ? '' : "'s" ?></small>
        </div>
        <figure class="chain-showcase-card is-final">
            <?php $player = $asCard($final, true); $cardLarge = true; require __DIR__ . '/partials/player_card.php'; ?>
            <figcaption>Na de chain<?= $exactCount === count($steps) ? ' &middot; exact (EA)' : ' &middot; geschat' ?></figcaption>
        </figure>
        <?php $player = $playerRecord; ?>
        <dl class="chain-facts">
            <div><dt>OVR</dt><dd><?= (int) $start['overall_rating'] ?> &rarr; <strong><?= (int) $final['overall_rating'] ?></strong><?php if ($totalGain > 0): ?> <span class="chain-up">+<?= $totalGain ?></span><?php endif; ?></dd></div>
            <div><dt>Evolutions</dt><dd><?= count($steps) ?> <span class="dim">(<?= $exactCount ?> exact, <?= count($steps) - $exactCount ?> geschat)</span></dd></div>
            <div><dt>Posities</dt><dd><?= h(implode(' / ', $final['positions'])) ?><?php if ($newPositions): ?> <span class="chain-up">nieuw: <?= h(implode(', ', $newPositions)) ?></span><?php endif; ?></dd></div>
            <?php if (($final['playstyles'] ?? null) !== null): ?>
                <div><dt>PlayStyles</dt><dd><?= (int) $final['playstyles'] ?> / <?= (int) $final['playstyles_plus'] ?>+
                    <?php $psGain = ((int) $final['playstyles'] + (int) $final['playstyles_plus']) - ((int) $start['playstyles'] + (int) $start['playstyles_plus']); ?>
                    <?php if ($psGain > 0): ?><span class="chain-up">+<?= $psGain ?></span><?php endif; ?></dd></div>
            <?php endif; ?>
            <?php if ($exactCount < count($steps)): ?>
                <p class="hint">Geschatte stats kunnen een paar punten afwijken; OVR klopt vrijwel altijd.</p>
            <?php endif; ?>
        </dl>
    </section>
    <form method="post" action="<?= url('/evo_chain_plan.php') ?>" class="form-actions">
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="item" value="<?= h($eaItemId) ?>">
        <input type="hidden" name="chain" value="<?= h(implode(',', $chainSlots)) ?>">
        <button type="submit" class="btn btn-primary">Plan deze chain</button>
        <span class="hint">Zet elke stap als geplande evo op <?= h($player['name']) ?>, zodat de opstelling en je squads met de eindkaart rekenen.</span>
    </form>
<?php endif; ?>

<?php
$useful = array_values(array_filter($options, static fn($o) => $o['useful']));
$cosmetic = array_values(array_filter($options, static fn($o) => !$o['useful']));
?>
<h2><?= $steps ? 'Daarna mogelijk' : 'Kies de eerste evolution' ?> (<?= count($useful) ?>)</h2>
<?php if (!$options): ?>
    <p class="empty-state"><?= $steps ? 'Met deze kaart past geen andere beschikbare evolution meer.' : 'Deze speler kan nu in geen enkele beschikbare evolution.' ?></p>
<?php else: ?>
    <p class="hint"><?= $steps
        ? 'Evolutions waarvan de kaart na de vorige stap aan alle eisen voldoet. Bij "controleren" kon de app niet alles nagaan (bv. het aantal PlayStyles); check dat in EA.'
        : "Volgens EA's eigen eisencontrole." ?> Grootste OVR-winst eerst.</p>
    <?php if ($useful): ?>
        <?php $rows = $useful; require __DIR__ . '/partials/evo_chain_options.php'; ?>
    <?php else: ?>
        <p class="empty-state">Geen evolutions meer die de kaart sterker maken.</p>
    <?php endif; ?>
    <?php if ($cosmetic): ?>
        <details class="skipped">
            <summary>Alleen uiterlijk of beloning, geen statwinst (<?= count($cosmetic) ?>)</summary>
            <?php $rows = $cosmetic; require __DIR__ . '/partials/evo_chain_options.php'; ?>
        </details>
    <?php endif; ?>
<?php endif; ?>

<?php require __DIR__ . '/partials/footer.php'; ?>
