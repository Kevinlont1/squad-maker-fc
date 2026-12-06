<?php
require_once __DIR__ . '/_bootstrap.php';

$scan = null;
$scanError = null;
try {
    $scan = ClubImport::loadScan();
} catch (RuntimeException $e) {
    $scanError = $e->getMessage();
}

$includeLoans = isset($_GET['loans']);
$plan = $scan ? ClubImport::plan($scan['players'], PlayerRepository::all(), $includeLoans) : null;

$pageTitle = 'Club scannen';
require __DIR__ . '/partials/header.php';
?>

<p class="hint">Eén scan haalt alles uit EA FC Ultimate Team: je spelers, evolutions, squads en objectives. De scanner leest alleen: hij koopt, verkoopt of verplaatst niets.
    Je ziet eerst wat er verandert, en pas als je op <strong>Importeren</strong> klikt wordt het opgeslagen.</p>

<div class="scan-steps">
    <section class="scan-step">
        <h2><span class="step-nr">1</span> EA webapp openen</h2>
        <p class="hint">De scanner gebruikt een eigen Chrome-venster. De eerste keer log je daar in, daarna onthoudt het je login.</p>
        <form method="post" action="<?= url('/club_action.php') ?>">
            <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
            <button type="submit" name="action" value="open_chrome" class="btn">Open EA webapp</button>
        </form>
    </section>

    <section class="scan-step">
        <h2><span class="step-nr">2</span> Club scannen</h2>
        <p class="hint">Wacht tot je in de webapp op het Home-scherm bent. Scannen duurt ongeveer 15 seconden.</p>
        <form method="post" action="<?= url('/club_action.php') ?>" class="js-busy">
            <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
            <button type="submit" name="action" value="scan" class="btn btn-primary" data-busy-text="Scannen...">Scan mijn club</button>
        </form>
        <?php if ($scan): ?>
            <p class="scan-meta">
                Laatste scan: <strong><?= h(time_ago($scan['scanned_at'])) ?></strong>
                &middot; <?= (int) $scan['counts']['players'] ?> spelers
                &middot; <?= (int) $scan['counts']['loans'] ?> leenspelers
                &middot; <?= (int) $scan['counts']['ea_evolved'] ?> met EA-evo
                <?php if ($scan['evolutions'] !== null): ?>
                    &middot; <?= count($scan['evolutions']['items']) ?> evolutions
                    (<?= count(array_filter($scan['evolutions']['items'], static fn($e) => !empty($e['is_active']))) ?> live)
                <?php endif; ?>
                <?php if ($scan['squads'] !== null): ?>&middot; <?= count($scan['squads']) ?> squads<?php endif; ?>
                <?php if ($scan['objectives'] !== null): ?>&middot; <?= count($scan['objectives']['groups']) ?> objective-groepen<?php endif; ?>
            </p>
        <?php endif; ?>
    </section>
</div>

<?php if ($scanError): ?>
    <p class="error"><?= h($scanError) ?></p>
<?php elseif (!$scan): ?>
    <p class="empty-state">Nog geen scan gedaan. Volg stap 1 en 2 hierboven.</p>
<?php else: ?>
    <?php if (empty($scan['complete'])): ?>
        <p class="error">Deze scan is mogelijk onvolledig (niet alle pagina's konden gelezen worden). Spelers die ontbreken worden hieronder als "niet meer in je club" getoond, scan liever opnieuw.</p>
    <?php endif; ?>
    <?php if (!empty($scan['problems'])): ?>
        <details class="skipped">
            <summary><?= count($scan['problems']) ?> kaarten konden niet gelezen worden en worden overgeslagen</summary>
            <ul><?php foreach ($scan['problems'] as $problem): ?><li><?= h($problem) ?></li><?php endforeach; ?></ul>
        </details>
    <?php endif; ?>

    <h2><span class="step-nr">3</span> Controleren en importeren</h2>

    <form method="get" action="<?= url('/club.php') ?>" class="inline-toggle">
        <label class="field-checkbox">
            <input type="checkbox" name="loans" value="1" <?= $includeLoans ? 'checked' : '' ?> onchange="this.form.submit()">
            Leenspelers ook importeren (<?= (int) $scan['counts']['loans'] ?>)
        </label>
    </form>

    <div class="plan-summary">
        <div class="plan-stat plan-new"><strong><?= count($plan['new']) ?></strong><span>nieuw</span></div>
        <div class="plan-stat plan-changed"><strong><?= count($plan['changed']) ?></strong><span>gewijzigd</span></div>
        <div class="plan-stat"><strong><?= count($plan['unchanged']) ?></strong><span>ongewijzigd</span></div>
        <div class="plan-stat plan-missing"><strong><?= count($plan['missing']) ?></strong><span>niet meer in club</span></div>
    </div>

    <form method="post" action="<?= url('/club_action.php') ?>" class="js-busy">
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="fingerprint" value="<?= h($scan['fingerprint']) ?>">
        <?php if ($includeLoans): ?><input type="hidden" name="include_loans" value="1"><?php endif; ?>

        <?php if ($plan['changed']): ?>
            <h3>Gewijzigd (<?= count($plan['changed']) ?>)</h3>
            <div class="table-wrap">
                <table class="players-table">
                    <thead><tr><th>Speler</th><th>Wijzigingen</th></tr></thead>
                    <tbody>
                    <?php foreach ($plan['changed'] as $change): ?>
                        <tr>
                            <td class="player-name"><?= h($change['card']['name']) ?> <span class="dim"><?= (int) $change['card']['overall_rating'] ?></span></td>
                            <td class="changes">
                                <?php foreach ($change['changes'] as $field => [$old, $new]): ?>
                                    <span class="change-chip <?= is_int($old) && is_int($new) ? ($new > $old ? 'up' : 'down') : '' ?>">
                                        <?= h(ClubImport::COMPARED[$field]) ?>
                                        <?= h(ClubImport::format($field, $old)) ?> &rarr; <strong><?= h(ClubImport::format($field, $new)) ?></strong>
                                    </span>
                                <?php endforeach; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <?php if ($plan['missing']): ?>
            <h3>Niet meer in je club (<?= count($plan['missing']) ?>)</h3>
            <p class="hint">Deze spelers zaten eerder in je club maar staan niet in deze scan (verkocht, ingeleverd in een SBC of leenperiode voorbij). Aangevinkt = verwijderen bij importeren.</p>
            <div class="table-wrap">
                <table class="players-table">
                    <thead><tr><th><input type="checkbox" checked class="js-toggle-all" aria-label="Alles aan/uit"></th><th>Speler</th><th>OVR</th><th>Posities</th><th>Club</th></tr></thead>
                    <tbody>
                    <?php foreach ($plan['missing'] as $player): ?>
                        <tr>
                            <td><input type="checkbox" name="delete_ids[]" value="<?= (int) $player['id'] ?>" checked class="js-delete"></td>
                            <td class="player-name"><?= h($player['name']) ?></td>
                            <td class="rating"><?= (int) $player['overall_rating'] ?></td>
                            <td><?= h(implode('/', $player['positions'])) ?></td>
                            <td><?= h($player['club']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <?php if ($plan['new']): ?>
            <details class="plan-details" <?= count($plan['new']) <= 25 ? 'open' : '' ?>>
                <summary>Nieuw (<?= count($plan['new']) ?>)</summary>
                <div class="table-wrap">
                    <table class="players-table">
                        <thead><tr><th>Speler</th><th>OVR</th><th>Posities</th><th>PAC</th><th>SHO</th><th>PAS</th><th>DRI</th><th>DEF</th><th>PHY</th><th>Club</th></tr></thead>
                        <tbody>
                        <?php foreach ($plan['new'] as $card): ?>
                            <tr>
                                <td class="player-name">
                                    <?= h($card['name']) ?>
                                    <?php if (!empty($card['ea_evolved'])): ?><span class="badge badge-ea-evo" title="EA-evo: <?= (int) $card['ea_base_rating'] ?> &rarr; <?= (int) $card['overall_rating'] ?>">EA-evo</span><?php endif; ?>
                                    <?php if (!empty($card['is_loan'])): ?><span class="badge">leen</span><?php endif; ?>
                                </td>
                                <td class="rating"><?= (int) $card['overall_rating'] ?></td>
                                <td><?= h(implode('/', $card['positions'])) ?></td>
                                <?php foreach (['pace', 'shooting', 'passing', 'dribbling', 'defending', 'physical'] as $stat): ?>
                                    <td><?= (int) $card[$stat] ?></td>
                                <?php endforeach; ?>
                                <td><?= h($card['club']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </details>
        <?php endif; ?>

        <?php if ($plan['skipped_loans']): ?>
            <p class="hint"><?= (int) $plan['skipped_loans'] ?> leenspelers worden niet geïmporteerd (vink hierboven aan om ze mee te nemen).</p>
        <?php endif; ?>

        <?php if ($plan['new'] || $plan['changed'] || $plan['missing'] || $plan['unchanged']): ?>
            <div class="form-actions">
                <button type="submit" name="action" value="import" class="btn btn-primary" data-busy-text="Importeren...">
                    Importeren
                </button>
                <span class="hint">Wat je zelf hebt ingesteld blijft staan: "altijd in de basis", notities en geplande evolutions.
                    <?php if ($scan['evolutions'] !== null): ?>Het evolutions-overzicht wordt ook bijgewerkt.<?php endif; ?></span>
            </div>
        <?php endif; ?>
    </form>
<?php endif; ?>

<script>
// Knop uitschakelen tijdens scannen/importeren (voorkomt dubbel klikken).
document.querySelectorAll('form.js-busy').forEach((form) => {
    form.addEventListener('submit', (event) => {
        const button = event.submitter;
        if (!button) return;
        const hidden = document.createElement('input');
        hidden.type = 'hidden';
        hidden.name = button.name;
        hidden.value = button.value;
        form.appendChild(hidden);
        button.disabled = true;
        if (button.dataset.busyText) button.textContent = button.dataset.busyText;
    });
});
document.querySelectorAll('.js-toggle-all').forEach((toggle) => {
    toggle.addEventListener('change', () => {
        document.querySelectorAll('.js-delete').forEach((box) => { box.checked = toggle.checked; });
    });
});
</script>

<?php require __DIR__ . '/partials/footer.php'; ?>
