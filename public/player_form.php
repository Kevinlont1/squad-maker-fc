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
// Het formulier toont altijd de basiskaart; de evo's komen er via de vinkjes bovenop.
$values = $player
    ? array_merge($defaults, $player, $player['base'], ['positions' => $player['base_positions']])
    : $defaults;
$selectedEvolutionIds = $player ? array_map(static fn($e) => (int) $e['id'], $player['evolutions']) : [];
$allEvolutions = EvolutionRepository::all();
$eaOptions = !empty($player['ea_item_id']) ? EaEvolutionRepository::availableForItem((string) $player['ea_item_id']) : [];

$pageTitle = $player ? 'Speler bewerken: ' . $player['name'] : 'Nieuwe speler';
require __DIR__ . '/partials/header.php';
?>

<form method="post" action="<?= url('/save_player.php') ?>" class="player-form">
    <?php if ($id): ?>
        <input type="hidden" name="id" value="<?= (int) $id ?>">
    <?php endif; ?>

    <?php if (!empty($player['ea_item_id'])): ?>
        <p class="notice">
            Deze speler komt uit je EA-club<?= !empty($player['last_scanned_at']) ? ' (laatst gescand ' . h(date('d-m-Y H:i', strtotime($player['last_scanned_at']))) . ')' : '' ?>.
            Naam, stats, posities en club worden bij de volgende scan weer gelijkgezet met EA.
            "Altijd in de basis", notities en evolutions blijven wel staan.
            <?php if (!empty($player['ea_evolved'])): ?>
                <br>Deze kaart is in EA al geëvolueerd (<?= (int) $player['ea_base_rating'] ?> &rarr; <?= (int) $player['base']['overall_rating'] ?>); die stats zitten al in de kaart hieronder. Evolutions die je hier aanvinkt komen daar bovenop, handig om een volgende evo te plannen.
            <?php endif; ?>
        </p>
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
    <p class="hint">Dit zijn de 6 stats die bepalen hoe goed een speler op elke positie scoort. Vul de stats van de basiskaart in, dus zonder evolutions: die vink je hieronder aan.</p>
    <div class="form-grid stats-grid">
        <?php foreach (['pace' => 'Pace', 'shooting' => 'Shooting', 'passing' => 'Passing', 'dribbling' => 'Dribbling', 'defending' => 'Defending', 'physical' => 'Physical'] as $key => $label): ?>
            <label class="field">
                <?= h($label) ?>
                <input type="number" name="<?= $key ?>" min="1" max="99" required value="<?= (int) $values[$key] ?>">
            </label>
        <?php endforeach; ?>
    </div>

    <h2>Posities</h2>
    <p class="hint">Vink de posities aan die op de basiskaart staan en kies de hoofdpositie. Posities die een evolution vrijspeelt komen er hieronder automatisch bij.</p>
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

    <h2>Evolutions</h2>
    <?php if (!$allEvolutions): ?>
        <p class="hint">Nog geen evolutions aangemaakt. <a href="<?= url('/evolution_form.php') ?>">Maak er eerst een aan</a> om 'm hier aan te kunnen vinken.</p>
    <?php else: ?>
        <p class="hint">Vink de evolutions aan die je op deze speler hebt gezet. De boosts tellen op bij de basiskaart (max 99) en de optimizer rekent met het resultaat.</p>
        <div class="evo-grid">
            <?php foreach ($allEvolutions as $evo): ?>
                <label class="evo-check">
                    <input type="checkbox" name="evolutions[]" value="<?= (int) $evo['id'] ?>"
                        <?= in_array((int) $evo['id'], $selectedEvolutionIds, true) ? 'checked' : '' ?>
                        data-boosts="<?= h(json_encode(array_map(static fn($c) => (int) $evo[$c], EvolutionRepository::STAT_BOOSTS))) ?>"
                        data-positions="<?= h(json_encode($evo['positions'])) ?>">
                    <span>
                        <strong><?= h($evo['name']) ?></strong>
                        <small><?= h(EvolutionRepository::describe($evo)) ?></small>
                    </span>
                </label>
            <?php endforeach; ?>
        </div>

        <div class="evo-preview" id="evo-preview" hidden>
            <div class="evo-preview-title">Met evolutions</div>
            <div class="evo-preview-stats" id="evo-preview-stats"></div>
            <div class="evo-preview-positions" id="evo-preview-positions"></div>
        </div>
    <?php endif; ?>

    <?php if ($eaOptions): ?>
        <h2>Kan in deze EA-evolutions (<?= count($eaOptions) ?>)</h2>
        <p class="hint">Volgens EA's eigen eisen, uit je laatste club-scan. Details op de <a href="<?= url('/evolutions.php') ?>#beschikbaar">Evolutions-pagina</a>.</p>
        <ul class="evo-options">
            <?php foreach ($eaOptions as $option): ?>
                <li>
                    <strong><?= h($option['name']) ?></strong>
                    <span class="dim"><?= h($option['category']) ?></span>
                    <?php if ($option['ovr_boost'] > 0): ?>
                        <span class="badge badge-evo">+<?= (int) $option['ovr_boost'] ?> OVR<?= $option['ovr_cap'] !== null ? ' tot ' . (int) $option['ovr_cap'] : '' ?></span>
                    <?php endif; ?>
                    <?php if ($option['ends_at']): ?><span class="dim"><?= h(until_text($option['enroll_ends_at'] ?: $option['ends_at'])) ?></span><?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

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
        <a href="<?= url('/players.php') ?>" class="btn">Annuleren</a>
    </div>
</form>

<script>
// Live preview: basiskaart + aangevinkte evo's, zelfde rekenregel als EvolutionRepository::applyTo().
(function () {
    const form = document.querySelector('.player-form');
    const preview = document.getElementById('evo-preview');
    if (!form || !preview) return;

    const labels = <?= json_encode(EvolutionRepository::SHORT_LABELS) ?>;
    const statsBox = document.getElementById('evo-preview-stats');
    const posBox = document.getElementById('evo-preview-positions');

    function render() {
        const evos = [...form.querySelectorAll('input[name="evolutions[]"]:checked')];
        preview.hidden = evos.length === 0;
        if (!evos.length) return;

        const boosts = {};
        const extraPositions = [];
        const basePositions = [...form.querySelectorAll('input[name="positions[]"]:checked')].map(i => i.value);
        const primary = form.querySelector('select[name="primary_position"]').value;
        if (primary && !basePositions.includes(primary)) basePositions.push(primary);

        evos.forEach(input => {
            const b = JSON.parse(input.dataset.boosts);
            Object.keys(b).forEach(k => { boosts[k] = (boosts[k] || 0) + b[k]; });
            JSON.parse(input.dataset.positions).forEach(p => {
                if (!basePositions.includes(p) && !extraPositions.includes(p)) extraPositions.push(p);
            });
        });

        statsBox.innerHTML = '';
        Object.keys(labels).forEach(stat => {
            const field = form.querySelector(`[name="${stat}"]`);
            if (!field || field.value === '') return;
            const base = parseInt(field.value, 10);
            const value = Math.max(1, Math.min(99, base + (boosts[stat] || 0)));
            const diff = value - base;
            const cell = document.createElement('div');
            cell.className = 'evo-preview-stat' + (diff ? ' is-boosted' : '');
            cell.innerHTML = `<span>${labels[stat]}</span><strong>${value}</strong>` + (diff ? `<small>${diff > 0 ? '+' : ''}${diff}</small>` : '');
            statsBox.appendChild(cell);
        });

        posBox.textContent = '';
        if (extraPositions.length) {
            posBox.append('Extra posities: ');
            extraPositions.forEach(p => {
                const badge = document.createElement('span');
                badge.className = 'badge badge-evo';
                badge.textContent = p;
                posBox.appendChild(badge);
            });
        }
    }

    form.addEventListener('input', render);
    form.addEventListener('change', render);
    render();
})();
</script>

<?php require __DIR__ . '/partials/footer.php'; ?>
