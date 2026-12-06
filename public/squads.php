<?php
require_once __DIR__ . '/_bootstrap.php';

$squads = EaDataRepository::squads();
$scannedAt = EaDataRepository::lastScannedAt('squads');

$playersByEaId = [];
foreach (PlayerRepository::all() as $player) {
    if (!empty($player['ea_item_id'])) {
        $playersByEaId[(string) $player['ea_item_id']] = $player;
    }
}

$selectedId = isset($_GET['squad']) ? (int) $_GET['squad'] : null;
$selected = null;
foreach ($squads as $squad) {
    if ($selectedId === null ? (int) $squad['is_active'] === 1 : (int) $squad['squad_id'] === $selectedId) {
        $selected = $squad;
        break;
    }
}
$selected ??= $squads[0] ?? null;
$analysis = $selected ? SquadAnalysis::analyze($selected, $playersByEaId) : null;

/** Naam van een speler op EA-kaart-ID, of een nette melding als hij niet in de app staat. */
function squad_player_name(?string $eaId, array $playersByEaId): string
{
    if (!$eaId) {
        return '–';
    }
    return isset($playersByEaId[$eaId]) ? $playersByEaId[$eaId]['name'] : 'onbekende kaart';
}

$pageTitle = 'Squads';
require __DIR__ . '/partials/header.php';
?>

<?php if (!$squads): ?>
    <p class="empty-state">Nog geen squads uit EA. <a href="<?= url('/club.php') ?>">Scan je club</a> om je opgeslagen squads hier te zien.</p>
<?php else: ?>
    <p class="hint">Je opgeslagen squads uit EA (<?= h(time_ago((string) $scannedAt)) ?>). Per squad zie je wat de optimizer in <strong>dezelfde formatie</strong> met jouw club zou opstellen. De score is de positiescore van de app (stats per positie); chemistry telt daarin niet mee.</p>

    <div class="squad-tabs">
        <?php foreach ($squads as $squad): ?>
            <a class="squad-tab <?= (int) $squad['squad_id'] === (int) $selected['squad_id'] ? 'is-current' : '' ?>"
               href="<?= url('/squads.php') ?>?squad=<?= (int) $squad['squad_id'] ?>">
                <strong><?= h($squad['name']) ?></strong>
                <span><?= h($squad['formation']) ?> &middot; <?= (int) $squad['rating'] ?> OVR &middot; <?= (int) $squad['chemistry'] ?> chem</span>
                <?php if ((int) $squad['is_active'] === 1): ?><span class="badge badge-primary">actief</span><?php endif; ?>
            </a>
        <?php endforeach; ?>
    </div>

    <?php if ($analysis['missing']): ?>
        <p class="error"><?= (int) $analysis['missing'] ?> speler(s) uit deze squad staan niet in de app (bijvoorbeeld leenspelers die je niet hebt geïmporteerd). Hun score telt als 0.</p>
    <?php endif; ?>

    <div class="squad-compare">
        <section>
            <h2>Jouw squad <small class="dim"><?= h($selected['formation']) ?></small></h2>
            <p class="result-summary">Positiescore <strong><?= number_format($analysis['total'], 1) ?></strong>
                &middot; EA-rating <strong><?= (int) $selected['rating'] ?></strong> &middot; chemistry <strong><?= (int) $selected['chemistry'] ?>/33</strong></p>
            <div class="pitch">
                <?php foreach ($analysis['starters'] as $starter): ?>
                    <div class="pitch-slot" style="left: <?= (float) $starter['x'] ?>%; top: <?= (float) $starter['y'] ?>%;">
                        <div class="pitch-slot-position"><?= h($starter['position'] ?? '?') ?></div>
                        <div class="pitch-slot-name"><?= h(squad_player_name($starter['ea_item_id'] ?? null, $playersByEaId)) ?><?= (string) ($starter['ea_item_id'] ?? '') === (string) $selected['captain_ea_item_id'] ? ' (C)' : '' ?></div>
                        <?php if ($starter['score'] !== null): ?><div class="pitch-slot-score"><?= number_format($starter['score'], 1) ?></div><?php endif; ?>
                        <?php if ($starter['chemistry'] !== null): ?>
                            <div class="chem-dots" title="Chemistry <?= (int) $starter['chemistry'] ?>/3"><?= str_repeat('&#9679;', (int) $starter['chemistry']) . str_repeat('&#9675;', max(0, 3 - (int) $starter['chemistry'])) ?></div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>

        <section>
            <h2>Beste in <?= h($selected['formation']) ?></h2>
            <?php if ($analysis['best_error']): ?>
                <p class="error"><?= h($analysis['best_error']) ?></p>
            <?php elseif ($analysis['best']): ?>
                <?php $difference = $analysis['best']['total_score'] - $analysis['total']; ?>
                <p class="result-summary">Positiescore <strong><?= number_format($analysis['best']['total_score'], 1) ?></strong>
                    <?php if ($difference > 0.05): ?>&middot; <span class="stat-boosted">+<?= number_format($difference, 1) ?></span> t.o.v. jouw squad<?php else: ?>&middot; jouw squad is al optimaal<?php endif; ?></p>
                <div class="pitch">
                    <?php foreach ($analysis['best']['assignments'] as $assignment): ?>
                        <?php $changed = (string) ($assignment['player']['ea_item_id'] ?? '') !== (string) ($analysis['starters'][$assignment['slot_index']]['ea_item_id'] ?? ''); ?>
                        <div class="pitch-slot <?= $changed ? 'is-changed' : '' ?>" style="left: <?= (float) $assignment['x'] ?>%; top: <?= (float) $assignment['y'] ?>%;">
                            <div class="pitch-slot-position"><?= h($assignment['position']) ?></div>
                            <div class="pitch-slot-name"><?= h($assignment['player']['name'] ?? 'leeg') ?></div>
                            <?php if ($assignment['score'] !== null): ?><div class="pitch-slot-score"><?= number_format($assignment['score'], 1) ?></div><?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </div>

    <?php if ($analysis['swaps'] || $analysis['moves']): ?>
        <div class="squad-changes">
            <?php if ($analysis['swaps']): ?>
                <section>
                    <h2>Erin (<?= count($analysis['swaps']) ?>)</h2>
                    <ul class="plain-list">
                        <?php foreach ($analysis['swaps'] as $swap): ?>
                            <li><span class="badge badge-primary"><?= h($swap['position']) ?></span>
                                <a href="<?= url('/player_form.php') ?>?id=<?= (int) $swap['suggested']['id'] ?>"><strong><?= h($swap['suggested']['name']) ?></strong></a>
                                <span class="stat-boosted"><?= $swap['suggested_score'] !== null ? number_format($swap['suggested_score'], 1) : '–' ?></span></li>
                        <?php endforeach; ?>
                    </ul>
                </section>
                <section>
                    <h2>Eruit (<?= count($analysis['out']) ?>)</h2>
                    <ul class="plain-list">
                        <?php foreach ($analysis['out'] as $starter): ?>
                            <li><span class="badge"><?= h($starter['position'] ?? '?') ?></span> <?= h($starter['player']['name']) ?>
                                <span class="dim"><?= $starter['score'] !== null ? number_format($starter['score'], 1) : '–' ?></span></li>
                        <?php endforeach; ?>
                    </ul>
                </section>
            <?php endif; ?>
            <?php if ($analysis['moves']): ?>
                <section>
                    <h2>Andere plek (<?= count($analysis['moves']) ?>)</h2>
                    <ul class="plain-list">
                        <?php foreach ($analysis['moves'] as $move): ?>
                            <li><?= h($move['suggested']['name']) ?> &rarr; <span class="badge badge-primary"><?= h($move['position']) ?></span>
                                <span class="stat-boosted"><?= $move['suggested_score'] !== null ? number_format($move['suggested_score'], 1) : '–' ?></span></li>
                        <?php endforeach; ?>
                    </ul>
                </section>
            <?php endif; ?>
        </div>
        <p class="hint">Check in EA wat deze wijzigingen met je chemistry doen; die telt hier niet mee.</p>
    <?php endif; ?>

    <h2>Bank en reserves</h2>
    <div class="bench-lists">
        <div>
            <h3>Wissels (<?= count($selected['subs']) ?>)</h3>
            <ul class="plain-list"><?php foreach ($selected['subs'] as $eaId): ?><li><?= h(squad_player_name($eaId, $playersByEaId)) ?><?php if (isset($playersByEaId[$eaId])): ?> <span class="dim"><?= (int) $playersByEaId[$eaId]['base']['overall_rating'] ?> &middot; <?= h(implode('/', $playersByEaId[$eaId]['base_positions'])) ?></span><?php endif; ?></li><?php endforeach; ?></ul>
        </div>
        <div>
            <h3>Reserves (<?= count($selected['reserves']) ?>)</h3>
            <ul class="plain-list"><?php foreach ($selected['reserves'] as $eaId): ?><li><?= h(squad_player_name($eaId, $playersByEaId)) ?><?php if (isset($playersByEaId[$eaId])): ?> <span class="dim"><?= (int) $playersByEaId[$eaId]['base']['overall_rating'] ?> &middot; <?= h(implode('/', $playersByEaId[$eaId]['base_positions'])) ?></span><?php endif; ?></li><?php endforeach; ?></ul>
        </div>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/partials/footer.php'; ?>
