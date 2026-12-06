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

$pageTitle = $evo['name'];
require __DIR__ . '/partials/header.php';
?>

<p><a href="<?= url('/evolutions.php') ?>#beschikbaar">&larr; Alle evolutions</a></p>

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
