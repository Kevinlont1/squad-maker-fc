<?php
require_once __DIR__ . '/_bootstrap.php';

$id = isset($_GET['id']) ? (int) $_GET['id'] : null;
$player = $id ? PlayerRepository::find($id) : null;

if ($id && !$player) {
    http_response_code(404);
    echo 'Speler niet gevonden.';
    exit;
}

$defaults = [
    'name' => '', 'overall_rating' => 75,
    'pace' => 70, 'shooting' => 70, 'passing' => 70, 'dribbling' => 70, 'defending' => 70, 'physical' => 70,
    'gk_rating' => '', 'always_starter' => 0, 'club' => '', 'league' => '', 'nation' => '', 'notes' => '',
    'positions' => [], 'primary_position' => '',
];
$values = $player ? array_merge($defaults, $player) : $defaults;

$pageTitle = $player ? 'Speler bewerken: ' . $player['name'] : 'Nieuwe speler';
require __DIR__ . '/partials/header.php';
?>

<form method="post" action="<?= url('/save_player.php') ?>" class="player-form">
    <?php if ($id): ?>
        <input type="hidden" name="id" value="<?= (int) $id ?>">
    <?php endif; ?>

    <div class="form-grid">
        <label class="field field-wide">
            Naam
            <input type="text" name="name" required value="<?= h($values['name']) ?>">
        </label>

        <label class="field">
            Overall rating (kaart)
            <input type="number" name="overall_rating" min="1" max="99" required value="<?= (int) $values['overall_rating'] ?>">
        </label>

        <label class="field">
            Keeper-rating <small>(alleen invullen als GK aangevinkt is)</small>
            <input type="number" name="gk_rating" min="1" max="99" value="<?= h((string) $values['gk_rating']) ?>">
        </label>
    </div>

    <label class="field-checkbox">
        <input type="checkbox" name="always_starter" value="1" <?= !empty($values['always_starter']) ? 'checked' : '' ?>>
        Altijd in de basis — deze speler moet sowieso opgesteld staan, ongeacht wat de optimizer anders zou kiezen
    </label>

    <h2>Hoofdstats</h2>
    <p class="hint">Dit zijn de 6 stats die bepalen hoe goed een speler op elke positie scoort — vul ze zo nauwkeurig mogelijk in van de kaart.</p>
    <div class="form-grid stats-grid">
        <?php foreach (['pace' => 'Pace', 'shooting' => 'Shooting', 'passing' => 'Passing', 'dribbling' => 'Dribbling', 'defending' => 'Defending', 'physical' => 'Physical'] as $key => $label): ?>
            <label class="field">
                <?= h($label) ?>
                <input type="number" name="<?= $key ?>" min="1" max="99" required value="<?= (int) $values[$key] ?>">
            </label>
        <?php endforeach; ?>
    </div>

    <h2>Posities</h2>
    <p class="hint">Vink alle posities aan die deze speler kan spelen (inclusief eventuele extra positie via een evolution) en kies daarna de hoofdpositie.</p>
    <div class="positions-grid">
        <?php foreach (PositionCompatibility::LABELS as $code => $label): ?>
            <label class="position-check">
                <input type="checkbox" name="positions[]" value="<?= $code ?>" <?= in_array($code, $values['positions'], true) ? 'checked' : '' ?>>
                <?= h($code) ?> <small><?= h($label) ?></small>
            </label>
        <?php endforeach; ?>
    </div>

    <label class="field">
        Hoofdpositie
        <select name="primary_position" required>
            <option value="">- kies -</option>
            <?php foreach (PositionCompatibility::LABELS as $code => $label): ?>
                <option value="<?= $code ?>" <?= $values['primary_position'] === $code ? 'selected' : '' ?>><?= h($code) ?> - <?= h($label) ?></option>
            <?php endforeach; ?>
        </select>
    </label>

    <h2>Extra info <small>(optioneel)</small></h2>
    <div class="form-grid">
        <label class="field">
            Club
            <input type="text" name="club" value="<?= h($values['club']) ?>">
        </label>
        <label class="field">
            Land
            <input type="text" name="nation" value="<?= h($values['nation']) ?>">
        </label>
        <label class="field">
            Competitie
            <input type="text" name="league" value="<?= h($values['league']) ?>">
        </label>
        <label class="field field-wide">
            Notities
            <input type="text" name="notes" value="<?= h($values['notes']) ?>">
        </label>
    </div>

    <div class="form-actions">
        <button type="submit" class="btn btn-primary"><?= $id ? 'Wijzigingen opslaan' : 'Speler toevoegen' ?></button>
        <a href="<?= url('/index.php') ?>" class="btn">Annuleren</a>
    </div>
</form>

<?php require __DIR__ . '/partials/footer.php'; ?>
