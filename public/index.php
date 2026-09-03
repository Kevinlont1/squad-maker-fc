<?php
require_once __DIR__ . '/_bootstrap.php';

$players = PlayerRepository::all();
$pageTitle = 'Spelers (' . count($players) . ')';
require __DIR__ . '/partials/header.php';
?>

<?php if (isset($_GET['deleted'])): ?>
    <p class="flash">Speler verwijderd.</p>
<?php endif; ?>

<?php if (!$players): ?>
    <p class="empty-state">
        Nog geen spelers toegevoegd. <a href="<?= url('/player_form.php') ?>">Voeg je eerste speler toe</a>.
    </p>
<?php else: ?>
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
                <tr>
                    <td class="player-name">
                        <?= h($player['name']) ?>
                        <?php if (!empty($player['always_starter'])): ?>
                            <span class="badge badge-starter" title="Altijd in de basis">&starf; basis</span>
                        <?php endif; ?>
                    </td>
                    <td class="rating"><?= (int) $player['overall_rating'] ?></td>
                    <td>
                        <?php foreach ($player['positions'] as $code): ?>
                            <span class="badge <?= $code === $player['primary_position'] ? 'badge-primary' : '' ?>"
                                  title="<?= h(PositionCompatibility::LABELS[$code] ?? $code) ?>"><?= h($code) ?></span>
                        <?php endforeach; ?>
                    </td>
                    <td><?= (int) $player['pace'] ?></td>
                    <td><?= (int) $player['shooting'] ?></td>
                    <td><?= (int) $player['passing'] ?></td>
                    <td><?= (int) $player['dribbling'] ?></td>
                    <td><?= (int) $player['defending'] ?></td>
                    <td><?= (int) $player['physical'] ?></td>
                    <td><?= h($player['club']) ?></td>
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
<?php endif; ?>

<?php require __DIR__ . '/partials/footer.php'; ?>
