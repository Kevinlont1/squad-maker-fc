<?php
require_once __DIR__ . '/_bootstrap.php';

$players = PlayerRepository::all();
$extraPlayers = EaDataRepository::extraPlayers();
$extrasScannedAt = EaDataRepository::lastScannedAt('extras');
$pageTitle = 'Spelers (' . count($players) . ')';
require __DIR__ . '/partials/header.php';
?>

<?php if (isset($_GET['deleted'])): ?>
    <p class="flash">Speler verwijderd.</p>
<?php endif; ?>

<?php if (!$players): ?>
    <p class="empty-state">
        Nog geen spelers. <a href="<?= url('/club.php') ?>">Scan je EA-club</a> of <a href="<?= url('/player_form.php') ?>">voeg zelf een speler toe</a>.
    </p>
<?php else: ?>
    <div class="filter-bar">
        <input type="search" id="filter-text" placeholder="Zoek op naam, club, competitie of land" aria-label="Zoeken">
        <select id="filter-position" aria-label="Positie">
            <option value="">Alle posities</option>
            <?php foreach (PositionCompatibility::LABELS as $code => $label): ?>
                <option value="<?= h($code) ?>"><?= h($code) ?> - <?= h($label) ?></option>
            <?php endforeach; ?>
        </select>
        <label class="field-checkbox"><input type="checkbox" id="filter-loans"> Leenspelers verbergen</label>
        <span class="hint" id="filter-count"></span>
        <a class="btn btn-small filter-bar-end" href="<?= url('/player_form.php') ?>">+ Speler toevoegen</a>
    </div>

    <div class="table-wrap">
        <table class="players-table">
            <thead>
                <tr>
                    <th>Naam</th>
                    <th>OVR</th>
                    <th>Posities</th>
                    <th>PAC</th>
                    <th>SHO</th>
                    <th>PAS</th>
                    <th>DRI</th>
                    <th>DEF</th>
                    <th>PHY</th>
                    <th>Club</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($players as $player): ?>
                <tr data-search="<?= h(mb_strtolower(implode(' ', [$player['name'], $player['club'], $player['league'], $player['nation']]))) ?>"
                    data-positions="<?= h(implode(' ', $player['positions'])) ?>"
                    data-loan="<?= !empty($player['is_loan']) ? '1' : '0' ?>">
                    <td class="player-name">
                        <?= h($player['name']) ?>
                        <?php if (!empty($player['always_starter'])): ?>
                            <span class="badge badge-starter" title="Altijd in de basis">&starf; basis</span>
                        <?php endif; ?>
                        <?php if (!empty($player['ea_evolved'])): ?>
                            <span class="badge badge-ea-evo" title="Geëvolueerd in EA: <?= (int) $player['ea_base_rating'] ?> &rarr; <?= (int) $player['base']['overall_rating'] ?>. Deze stats zitten al in de kaart.">EA-evo</span>
                        <?php endif; ?>
                        <?php if (!empty($player['is_loan'])): ?>
                            <span class="badge" title="Leenspeler">leen</span>
                        <?php endif; ?>
                        <?php if ($player['evolutions']): ?>
                            <br><?php require __DIR__ . '/partials/evo_badges.php'; ?>
                        <?php endif; ?>
                    </td>
                    <?php if (!empty($player['boosts']['overall_rating'])): ?>
                        <td class="rating stat-boosted" title="Basis <?= (int) $player['base']['overall_rating'] ?>, evo <?= sprintf('%+d', $player['boosts']['overall_rating']) ?>"><?= (int) $player['overall_rating'] ?><small><?= sprintf('%+d', $player['boosts']['overall_rating']) ?></small></td>
                    <?php else: ?>
                        <td class="rating"><?= (int) $player['overall_rating'] ?></td>
                    <?php endif; ?>
                    <td>
                        <?php foreach ($player['positions'] as $code): ?>
                            <?php $isEvo = in_array($code, $player['evo_positions'], true); ?>
                            <span class="badge <?= $code === $player['primary_position'] ? 'badge-primary' : ($isEvo ? 'badge-evo' : '') ?>"
                                  title="<?= h(PositionCompatibility::LABELS[$code] ?? $code) ?><?= $isEvo ? ' (via evolution)' : '' ?>"><?= h($code) ?></span>
                        <?php endforeach; ?>
                    </td>
                    <?php foreach (['pace', 'shooting', 'passing', 'dribbling', 'defending', 'physical'] as $stat): ?>
                        <?php require __DIR__ . '/partials/stat_cell.php'; ?>
                    <?php endforeach; ?>
                    <td class="dim"><?= h($player['club']) ?></td>
                    <td class="actions">
                        <a href="<?= url('/player_form.php') ?>?id=<?= (int) $player['id'] ?>">Bewerk</a>
                        <form method="post" action="<?= url('/delete_player.php') ?>" onsubmit="return confirm('Speler <?= h(addslashes($player['name'])) ?> verwijderen?');" style="display:inline">
                            <input type="hidden" name="id" value="<?= (int) $player['id'] ?>">
                            <button type="submit" class="link-danger">Verwijder</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <p>
        <a class="btn btn-primary" href="<?= url('/optimize.php') ?>">Bereken beste opstelling &rarr;</a>
    </p>

    <script>
    (function () {
        const text = document.getElementById('filter-text');
        const position = document.getElementById('filter-position');
        const loans = document.getElementById('filter-loans');
        const count = document.getElementById('filter-count');
        const rows = [...document.querySelectorAll('.players-table tbody tr')];

        function apply() {
            const q = text.value.trim().toLowerCase();
            const pos = position.value;
            let visible = 0;
            rows.forEach((row) => {
                const show = (!q || row.dataset.search.includes(q))
                    && (!pos || row.dataset.positions.split(' ').includes(pos))
                    && !(loans.checked && row.dataset.loan === '1');
                row.hidden = !show;
                if (show) visible++;
            });
            count.textContent = visible === rows.length ? '' : `${visible} van ${rows.length}`;
        }

        [text, position, loans].forEach((el) => el.addEventListener('input', apply));
    })();
    </script>
<?php endif; ?>

<?php if ($extrasScannedAt): ?>
    <h2 id="sbc-opslag">SBC-opslag en niet toegewezen (<?= count($extraPlayers) ?>)</h2>
    <?php if (!$extraPlayers): ?>
        <p class="empty-state">Geen spelers in je SBC-opslag of bij niet toegewezen.</p>
    <?php else: ?>
        <?php $duplicateCount = count(array_filter($extraPlayers, static fn($p) => !empty($p['in_club']))); ?>
        <p class="hint">Kaarten buiten je club, uit de laatste scan (<?= h(time_ago($extrasScannedAt)) ?>). Ze tellen niet mee in de opstelling,
            wel in de SBC-teller bij de objectives.<?= $duplicateCount ? ' ' . $duplicateCount . ' daarvan heb je al in je club (dubbel).' : '' ?></p>
        <div class="table-wrap">
            <table class="players-table">
                <thead><tr><th>Naam</th><th>OVR</th><th>Posities</th><th>Kaartsoort</th><th>Waar</th><th>Club</th></tr></thead>
                <tbody>
                <?php foreach ($extraPlayers as $extra): ?>
                    <tr>
                        <td class="player-name"><?= h($extra['name']) ?>
                            <?php if (!empty($extra['in_club'])): ?><span class="badge badge-starter" title="Deze speler staat ook in je club">dubbel</span><?php endif; ?>
                        </td>
                        <td class="rating"><?= (int) $extra['overall_rating'] ?></td>
                        <td><?= h(implode(', ', $extra['positions'])) ?></td>
                        <td class="dim"><?= h(CardStyle::for($extra)['label']) ?></td>
                        <td><?= $extra['location'] === 'unassigned' ? 'Niet toegewezen' : 'SBC-opslag' ?></td>
                        <td class="dim"><?= h((string) $extra['club']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
<?php endif; ?>

<?php require __DIR__ . '/partials/footer.php'; ?>
