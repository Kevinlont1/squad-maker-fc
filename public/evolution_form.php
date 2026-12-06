<?php
require_once __DIR__ . '/_bootstrap.php';

$id = isset($_GET['id']) ? (int) $_GET['id'] : null;
$evolution = $id ? EvolutionRepository::find($id) : null;

if ($id && !$evolution) {
    http_response_code(404);
    echo 'Evolution niet gevonden.';
    exit;
}

$defaults = ['name' => '', 'notes' => '', 'positions' => []];
foreach (EvolutionRepository::STAT_BOOSTS as $column) {
    $defaults[$column] = 0;
}
$values = $evolution ? array_merge($defaults, $evolution) : $defaults;

$pageTitle = $evolution ? 'Evolution bewerken: ' . $evolution['name'] : 'Nieuwe evolution';
require __DIR__ . '/partials/header.php';
?>

<form method="post" action="<?= url('/save_evolution.php') ?>" class="player-form">
    <?php if ($id): ?>
        <input type="hidden" name="id" value="<?= (int) $id ?>">
    <?php endif; ?>

    <div class="form-grid">
        <label class="field field-wide">
            Naam
            <input type="text" name="name" required maxlength="100" value="<?= h($values['name']) ?>" placeholder="bv. Pace Merchant">
        </label>
    </div>

    <h2>Boosts</h2>
    <p class="hint">Hoeveel punten deze evo bij elke stat optelt. Laat op 0 wat niet verandert. De keeper-boost telt alleen bij spelers met een keeper-rating.</p>
    <div class="form-grid stats-grid">
        <?php foreach (EvolutionRepository::STAT_BOOSTS as $stat => $column): ?>
            <label class="field">
                <?= h(EvolutionRepository::SHORT_LABELS[$stat]) ?>
                <input type="number" name="<?= $column ?>" min="-20" max="50" value="<?= (int) $values[$column] ?>">
            </label>
        <?php endforeach; ?>
    </div>

    <h2>Extra posities</h2>
    <p class="hint">Posities die deze evo vrijspeelt. Ze komen automatisch bij elke speler met deze evo.</p>
    <div class="positions-grid">
        <?php foreach (PositionCompatibility::LABELS as $code => $label): ?>
            <label class="position-check">
                <input type="checkbox" name="positions[]" value="<?= $code ?>" <?= in_array($code, $values['positions'], true) ? 'checked' : '' ?>>
                <?= h($code) ?> <small><?= h($label) ?></small>
            </label>
        <?php endforeach; ?>
    </div>

    <div class="form-grid">
        <label class="field field-wide">
            Notities <small>(optioneel, bv. playstyles of eisen)</small>
            <input type="text" name="notes" maxlength="255" value="<?= h($values['notes']) ?>">
        </label>
    </div>

    <div class="form-actions">
        <button type="submit" class="btn btn-primary"><?= $id ? 'Wijzigingen opslaan' : 'Evolution toevoegen' ?></button>
        <a href="<?= url('/evolutions.php') ?>" class="btn">Annuleren</a>
    </div>
</form>

<?php require __DIR__ . '/partials/footer.php'; ?>
