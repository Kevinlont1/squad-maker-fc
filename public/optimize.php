<?php
require_once __DIR__ . '/_bootstrap.php';

$players = PlayerRepository::all();
$formations = Formations::all();

$formationParam = $_GET['formation'] ?? 'auto';
$defendersParam = $_GET['defenders'] ?? '';
$wantAi = isset($_GET['ai']);

$result = null;
$error = null;
$aiText = null;
$aiError = null;

if ($players) {
    try {
        if ($formationParam === 'auto' || !isset($formations[$formationParam])) {
            $candidateFormations = $formations;
            if ($defendersParam !== '') {
                $candidateFormations = Formations::filterByDefenderCount($formations, (int) $defendersParam);
            }
            $result = Optimizer::bestFormation($players, $candidateFormations);
        } else {
            $result = Optimizer::bestLineup($players, $formations[$formationParam]);
            $result['formation'] = $formationParam;
        }
    } catch (InvalidArgumentException $e) {
        $error = $e->getMessage();
    }

    if ($wantAi && $result) {
        if (!AiAdvisor::isConfigured()) {
            $aiError = 'Geen ANTHROPIC_API_KEY ingesteld in .env — de opstelling zelf werkt wel, maar er is geen AI-toelichting beschikbaar.';
        } else {
            try {
                $aiText = AiAdvisor::explain($result);
            } catch (RuntimeException $e) {
                $aiError = $e->getMessage();
            }
        }
    }
}

$pageTitle = 'Opstelling berekenen';
require __DIR__ . '/partials/header.php';
?>

<form method="get" action="<?= url('/optimize.php') ?>" class="optimize-form">
    <label class="field">
        Formatie
        <select name="formation">
            <option value="auto" <?= $formationParam === 'auto' ? 'selected' : '' ?>>Automatisch — beste van alle formaties</option>
            <?php foreach (array_keys($formations) as $name): ?>
                <option value="<?= h($name) ?>" <?= $formationParam === $name ? 'selected' : '' ?>><?= h($name) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label class="field">
        Aantal verdedigers <small>(alleen bij "Automatisch")</small>
        <select name="defenders">
            <option value="" <?= $defendersParam === '' ? 'selected' : '' ?>>Geen voorkeur</option>
            <?php foreach (Formations::availableDefenderCounts() as $count): ?>
                <option value="<?= $count ?>" <?= $defendersParam === (string) $count ? 'selected' : '' ?>><?= $count ?> verdedigers</option>
            <?php endforeach; ?>
        </select>
    </label>
    <label class="field-checkbox">
        <input type="checkbox" name="ai" value="1" <?= $wantAi ? 'checked' : '' ?>>
        Vraag ook AI-toelichting
    </label>
    <button type="submit" class="btn btn-primary">Bereken</button>
</form>

<?php if (!$players): ?>
    <p class="empty-state">Je hebt nog geen spelers. <a href="<?= url('/player_form.php') ?>">Voeg eerst spelers toe</a> voordat je een opstelling kunt berekenen.</p>
<?php elseif ($error): ?>
    <p class="error"><?= h($error) ?></p>
<?php elseif ($result): ?>

    <div class="result-summary">
        <h2>Formatie: <?= h($result['formation']) ?></h2>
        <p>Totaalscore: <strong><?= number_format($result['total_score'], 1) ?></strong>
            &middot; gemiddeld <strong><?= number_format($result['average_score'], 1) ?></strong> per positie</p>
    </div>

    <?php if (!empty($result['warnings'])): ?>
        <ul class="warnings">
            <?php foreach ($result['warnings'] as $warning): ?>
                <li><?= h($warning) ?></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <div class="pitch">
        <?php foreach ($result['assignments'] as $slot): ?>
            <div class="pitch-slot" style="left: <?= (float) $slot['x'] ?>%; top: <?= (float) $slot['y'] ?>%;">
                <div class="pitch-slot-position"><?= h($slot['position']) ?></div>
                <?php if ($slot['player']): ?>
                    <div class="pitch-slot-name"><?= h($slot['player']['name']) ?></div>
                    <?php if (!empty($slot['player']['evolutions'])): ?>
                        <div class="pitch-slot-evo" title="<?= h(implode(', ', array_column($slot['player']['evolutions'], 'name'))) ?>">evo &times;<?= count($slot['player']['evolutions']) ?></div>
                    <?php endif; ?>
                    <div class="pitch-slot-score"><?= number_format($slot['score'], 1) ?></div>
                    <?php if ($slot['role']): ?>
                        <div class="pitch-slot-role"><?= h($slot['role']) ?></div>
                    <?php endif; ?>
                <?php else: ?>
                    <div class="pitch-slot-name pitch-slot-empty">leeg</div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>

    <h2>Rollen instellen</h2>
    <p class="hint">Dit is een suggestie op basis van de stats van elke speler — zodra het team bekend is,
        kun je 'm hieronder aanpassen naar wat jij in het tactieken-scherm (FC IQ) wil instellen.
        De Focus (Balanced/Attack/Defend/...) kies je zelf, afhankelijk van hoe aanvallend je wil spelen.</p>
    <div class="table-wrap">
        <table class="players-table">
            <thead>
                <tr><th>Positie</th><th>Speler</th><th>Rol</th></tr>
            </thead>
            <tbody>
            <?php foreach ($result['assignments'] as $slot): ?>
                <?php if ($slot['player']): ?>
                    <?php $roleOptions = PositionCompatibility::roleNamesFor($slot['position']); ?>
                    <tr>
                        <td><span class="badge badge-primary"><?= h($slot['position']) ?></span></td>
                        <td class="player-name"><?= h($slot['player']['name']) ?>
                            <?php $player = $slot['player']; require __DIR__ . '/partials/evo_badges.php'; ?>
                        </td>
                        <td>
                            <?php if ($roleOptions): ?>
                                <select class="role-select" name="role_slot_<?= (int) $slot['slot_index'] ?>">
                                    <?php foreach ($roleOptions as $roleName): ?>
                                        <option value="<?= h($roleName) ?>" <?= $roleName === $slot['role'] ? 'selected' : '' ?>><?= h($roleName) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            <?php else: ?>
                                —
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endif; ?>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php if ($wantAi): ?>
        <section class="ai-advice">
            <h2>AI-toelichting</h2>
            <?php if ($aiError): ?>
                <p class="error"><?= h($aiError) ?></p>
            <?php elseif ($aiText): ?>
                <div class="ai-text"><?= nl2br(h($aiText)) ?></div>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php if (!empty($result['bench'])): ?>
        <h2>Bank (<?= count($result['bench']) ?>)</h2>
        <div class="table-wrap">
            <table class="players-table">
                <thead>
                    <tr>
                        <th>Naam</th><th>OVR</th><th>Posities</th>
                        <th>PAC</th><th>SHO</th><th>PAS</th><th>DRI</th><th>DEF</th><th>PHY</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($result['bench'] as $player): ?>
                    <tr>
                        <td class="player-name"><?= h($player['name']) ?>
                            <?php require __DIR__ . '/partials/evo_badges.php'; ?>
                        </td>
                        <td class="rating"><?= (int) $player['overall_rating'] ?></td>
                        <td><?= h(implode(', ', $player['positions'])) ?></td>
                        <?php foreach (['pace', 'shooting', 'passing', 'dribbling', 'defending', 'physical'] as $stat): ?>
                            <?php require __DIR__ . '/partials/stat_cell.php'; ?>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <?php if (!empty($result['skipped_formations'])): ?>
        <details class="skipped">
            <summary>Overgeslagen formaties (<?= count($result['skipped_formations']) ?>)</summary>
            <ul>
                <?php foreach ($result['skipped_formations'] as $name => $reason): ?>
                    <li><?= h($name) ?>: <?= h($reason) ?></li>
                <?php endforeach; ?>
            </ul>
        </details>
    <?php endif; ?>

<?php endif; ?>

<?php require __DIR__ . '/partials/footer.php'; ?>
