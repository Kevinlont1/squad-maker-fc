<?php
require_once __DIR__ . '/_bootstrap.php';

$evolutions = EvolutionRepository::all();
$pageTitle = 'Evolutions (' . count($evolutions) . ')';
require __DIR__ . '/partials/header.php';
?>

<?php if (isset($_GET['deleted'])): ?>
    <p class="flash">Evolution verwijderd.</p>
<?php elseif (isset($_GET['saved'])): ?>
    <p class="flash">Evolution opgeslagen.</p>
<?php endif; ?>

<p class="hint">Maak hier de evolutions aan die je gebruikt, met de boosts die ze geven. Daarna vink je bij een speler aan welke evo's erop staan.</p>

<?php if (!$evolutions): ?>
    <p class="empty-state">
        Nog geen evolutions. <a href="<?= url('/evolution_form.php') ?>">Maak je eerste evolution aan</a>.
    </p>
<?php else: ?>
    <div class="table-wrap">
        <table class="players-table">
            <thead>
                <tr>
                    <th>Naam</th>
                    <?php foreach (EvolutionRepository::SHORT_LABELS as $label): ?>
                        <th><?= h($label) ?></th>
                    <?php endforeach; ?>
                    <th>Extra posities</th>
                    <th>Spelers</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($evolutions as $evo): ?>
                <tr>
                    <td class="player-name">
                        <?= h($evo['name']) ?>
                        <?php if ($evo['notes']): ?><br><small class="dim"><?= h($evo['notes']) ?></small><?php endif; ?>
                    </td>
                    <?php foreach (EvolutionRepository::STAT_BOOSTS as $column): ?>
                        <?php $boost = (int) $evo[$column]; ?>
                        <td class="<?= $boost > 0 ? 'stat-boosted' : 'dim' ?>"><?= $boost ? sprintf('%+d', $boost) : '–' ?></td>
                    <?php endforeach; ?>
                    <td>
                        <?php foreach ($evo['positions'] as $code): ?>
                            <span class="badge badge-evo"><?= h($code) ?></span>
                        <?php endforeach; ?>
                    </td>
                    <td><?= (int) $evo['player_count'] ?></td>
                    <td class="actions">
                        <a href="<?= url('/evolution_form.php') ?>?id=<?= (int) $evo['id'] ?>">Bewerk</a>
                        <form method="post" action="<?= url('/delete_evolution.php') ?>" onsubmit="return confirm('Evolution <?= h(addslashes($evo['name'])) ?> verwijderen? Hij verdwijnt ook van alle spelers.');" style="display:inline">
                            <input type="hidden" name="id" value="<?= (int) $evo['id'] ?>">
                            <button type="submit" class="link-danger">Verwijder</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<p><a class="btn btn-primary" href="<?= url('/evolution_form.php') ?>">+ Nieuwe evolution</a></p>

<?php require __DIR__ . '/partials/footer.php'; ?>
