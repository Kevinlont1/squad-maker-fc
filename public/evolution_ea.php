<?php
require_once __DIR__ . '/_bootstrap.php';

$evo = EaEvolutionRepository::find((int) ($_GET['slot'] ?? 0));
if (!$evo) {
    http_response_code(404);
    echo 'Evolution niet gevonden. Misschien is hij verlopen; scan je club opnieuw.';
    exit;
}

$playersByEaId = [];
foreach (PlayerRepository::all() as $player) {
    if (!empty($player['ea_item_id'])) {
        $playersByEaId[(string) $player['ea_item_id']] = $player;
    }
}
$eligibleIds = EaEvolutionRepository::eligibleBySlot()[(int) $evo['slot_id']] ?? [];
$candidates = EaEvolutionRepository::candidates($evo, $eligibleIds, $playersByEaId);
$evoSlotId = (int) $evo['slot_id'];
$previews = EaEvolutionRepository::previewsForSlot($evoSlotId);

// Exact resultaat van één speler tonen (na "Bekijk exact" of via de link in de tabel).
$selectedItem = (string) ($_GET['item'] ?? '');
$selectedPlayer = $playersByEaId[$selectedItem] ?? null;
$selectedPreview = isset($previews[$selectedItem], $selectedPlayer)
    ? EaEvolutionRepository::withCurrentCard($previews[$selectedItem], $selectedPlayer)
    : null;
$plannedName = $selectedPlayer ? mb_substr($evo['name'] . ' – ' . $selectedPlayer['name'], 0, 100) : null;
$alreadyPlanned = $selectedPlayer && in_array($plannedName, array_column($selectedPlayer['evolutions'], 'name'), true);

const PREVIEW_STATS = ['overall_rating' => 'OVR', 'pace' => 'PAC', 'shooting' => 'SHO', 'passing' => 'PAS', 'dribbling' => 'DRI', 'defending' => 'DEF', 'physical' => 'PHY'];

$pageTitle = $evo['name'];
require __DIR__ . '/partials/header.php';
?>

<p><a href="<?= url('/evolutions.php') ?>#beschikbaar">&larr; Alle evolutions</a></p>

<?php if ($evo['done']): ?>
    <div class="evo-done-banner">
        <span>&#10003; <?= !empty($evo['marked_done']) ? 'Je hebt deze evolution afgevinkt als gedaan.' : 'Volgens EA kun je deze evolution niet meer doen.' ?>
            Hij staat niet meer bij de beschikbare evolutions en in de evo-chain.</span>
        <?php $doneBack = url('/evolution_ea.php') . '?slot=' . (int) $evo['slot_id']; require __DIR__ . '/partials/evo_done_button.php'; ?>
    </div>
<?php elseif (empty($evo['is_active'])): ?>
    <div class="evo-done-banner is-open">
        <span class="hint">Heb je deze evolution al gedaan? Vink hem af, dan verdwijnt hij uit de lijsten en de evo-chain.</span>
        <?php $doneBack = url('/evolution_ea.php') . '?slot=' . (int) $evo['slot_id']; require __DIR__ . '/partials/evo_done_button.php'; ?>
    </div>
<?php endif; ?>

<?php if ($selectedPlayer): ?>
    <section class="preview-card" id="resultaat">
        <h2><?= h($selectedPlayer['name']) ?> in <?= h($evo['name']) ?></h2>
        <p class="chain-cta">
            <a class="btn btn-small" href="<?= url('/evo_chain.php') ?>?item=<?= rawurlencode($selectedItem) ?>&amp;chain=<?= $evoSlotId ?>">Verder evolueren &rarr;</a>
            <span class="hint">Bekijk welke evolutions <?= h($selectedPlayer['name']) ?> na deze evo nog kan doen (evo-chain).</span>
        </p>
        <?php if (!$selectedPreview): ?>
            <p class="hint">Nog niet opgevraagd. EA rekent het exacte resultaat uit, inclusief alle sub-stats.</p>
            <form method="post" action="<?= url('/evolution_preview.php') ?>" class="js-busy">
                <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                <input type="hidden" name="slot" value="<?= $evoSlotId ?>">
                <input type="hidden" name="item" value="<?= h($selectedItem) ?>">
                <button type="submit" name="action" value="fetch" class="btn btn-primary" data-busy-text="Ophalen bij EA...">Bekijk exact resultaat</button>
            </form>
        <?php else: ?>
            <p class="hint">Volgens EA, opgevraagd <?= h(time_ago($selectedPreview['fetched_at'])) ?>. Per level zie je de kaart na het afronden van dat level.</p>
            <div class="table-wrap">
                <table class="players-table preview-table">
                    <thead>
                        <tr><th></th><?php foreach (PREVIEW_STATS as $label): ?><th><?= $label ?></th><?php endforeach; ?><th>Posities</th><th>WF</th><th>SM</th><th>PS / PS+</th></tr>
                    </thead>
                    <tbody>
                        <?php
                        $rows = [['label' => 'Nu', 'card' => $selectedPreview['base'], 'is_base' => true]];
                        foreach ($selectedPreview['levels'] as $index => $level) {
                            $rows[] = ['label' => 'Level ' . ($index + 1), 'card' => $level, 'is_base' => false];
                        }
                        ?>
                        <?php foreach ($rows as $index => $row): ?>
                            <?php $card = $row['card']; $isLast = $index === count($rows) - 1; ?>
                            <tr class="<?= $isLast ? 'is-final' : '' ?>">
                                <td class="player-name"><?= h($row['label']) ?></td>
                                <?php foreach (array_keys(PREVIEW_STATS) as $stat): ?>
                                    <?php $diff = $row['is_base'] ? 0 : (int) $card[$stat] - (int) $selectedPreview['base'][$stat]; ?>
                                    <td class="<?= $diff > 0 ? 'stat-boosted' : '' ?><?= $stat === 'overall_rating' ? ' rating' : '' ?>"><?= (int) $card[$stat] ?><?php if ($diff > 0): ?><small>+<?= $diff ?></small><?php endif; ?></td>
                                <?php endforeach; ?>
                                <td><?= h(implode('/', $card['positions'])) ?></td>
                                <td><?= ($card['weak_foot'] ?? null) !== null ? (int) $card['weak_foot'] . '★' : '–' ?></td>
                                <td><?= ($card['skill_moves'] ?? null) !== null ? (int) $card['skill_moves'] . '★' : '–' ?></td>
                                <td><?= ($card['playstyles'] ?? null) !== null ? (int) $card['playstyles'] . ' / ' . (int) $card['playstyles_plus'] : '–' ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="form-actions">
                <?php if ($alreadyPlanned): ?>
                    <span class="flash">Staat al als geplande evo op <?= h($selectedPlayer['name']) ?>.</span>
                <?php else: ?>
                    <form method="post" action="<?= url('/evolution_preview.php') ?>" class="js-busy">
                        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                        <input type="hidden" name="slot" value="<?= $evoSlotId ?>">
                        <input type="hidden" name="item" value="<?= h($selectedItem) ?>">
                        <button type="submit" name="action" value="plan" class="btn btn-primary">Plan deze evo</button>
                    </form>
                    <span class="hint">Zet de eindkaart als geplande evo op <?= h($selectedPlayer['name']) ?>, zodat de opstelling en je squads ermee rekenen.</span>
                <?php endif; ?>
                <form method="post" action="<?= url('/evolution_preview.php') ?>" class="js-busy">
                    <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                    <input type="hidden" name="slot" value="<?= $evoSlotId ?>">
                    <input type="hidden" name="item" value="<?= h($selectedItem) ?>">
                    <button type="submit" name="action" value="fetch" class="btn" data-busy-text="Ophalen...">Opnieuw opvragen</button>
                </form>
            </div>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?php if ($evo['description']): ?><p class="hint"><?= h($evo['description']) ?></p><?php endif; ?>

<div class="evo-columns">
    <div>
        <h3>Eisen</h3>
        <ul class="evo-reqs">
            <?php foreach ($evo['requirements'] as $requirement): ?><li><?= h($requirement) ?></li><?php endforeach; ?>
        </ul>
        <?php if ($evo['ends_at']): ?>
            <p class="dim">Starten tot <?= h(date('d-m-Y H:i', strtotime($evo['enroll_ends_at'] ?: $evo['ends_at']))) ?>,
                afronden tot <?= h(date('d-m-Y H:i', strtotime($evo['ends_at']))) ?></p>
        <?php endif; ?>
    </div>
    <div>
        <h3>Beloningen</h3>
        <?php foreach ($evo['levels'] as $level): ?>
            <?php if (!$level['rewards'] && !$level['objectives']) continue; ?>
            <div class="evo-level">
                <strong>Level <?= (int) $level['level'] ?></strong>
                <?php foreach ($level['rewards'] as $reward): ?><span class="change-chip"><?= h($reward) ?></span><?php endforeach; ?>
                <?php foreach ($level['objectives'] as $objective): ?><div class="evo-objective">&#9675; <?= h($objective['title']) ?></div><?php endforeach; ?>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<h2>Spelers uit je club die kunnen (<?= count($candidates) ?>)</h2>
<?php if (!$candidates): ?>
    <p class="empty-state">Geen van je spelers voldoet aan de eisen.</p>
<?php else: ?>
    <p class="hint">Volgens EA's eigen eisencontrole. "Verwacht OVR" telt alleen de OVR-boosts van de evo op (tot de max); grootste winst eerst.</p>
    <?php require __DIR__ . '/partials/evo_candidates.php'; ?>
<?php endif; ?>

<?php require __DIR__ . '/partials/footer.php'; ?>
