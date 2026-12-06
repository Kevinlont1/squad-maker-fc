<?php
/**
 * Tabel met spelers die aan een EA-evolution voldoen.
 * @var array[] $candidates uit EaEvolutionRepository::candidates()
 */
?>
<div class="table-wrap">
    <table class="players-table">
        <thead><tr><th>Speler</th><th>OVR</th><th>Verwacht OVR</th><th>Posities</th><th>PAC</th><th>SHO</th><th>PAS</th><th>DRI</th><th>DEF</th><th>PHY</th><th>Club</th></tr></thead>
        <tbody>
        <?php foreach ($candidates as $candidate): ?>
            <?php $player = $candidate['player']; ?>
            <tr>
                <td class="player-name">
                    <a href="<?= url('/player_form.php') ?>?id=<?= (int) $player['id'] ?>"><?= h($player['name']) ?></a>
                    <?php if (!empty($player['ea_evolved'])): ?><span class="badge badge-ea-evo">EA-evo</span><?php endif; ?>
                    <?php if (!empty($player['is_loan'])): ?><span class="badge">leen</span><?php endif; ?>
                </td>
                <td class="rating"><?= (int) $player['base']['overall_rating'] ?></td>
                <td class="<?= $candidate['gain'] > 0 ? 'stat-boosted' : 'dim' ?>"><?= (int) $candidate['expected'] ?><?php if ($candidate['gain'] > 0): ?><small>+<?= (int) $candidate['gain'] ?></small><?php endif; ?></td>
                <td><?= h(implode('/', $player['base_positions'])) ?></td>
                <?php foreach (['pace', 'shooting', 'passing', 'dribbling', 'defending', 'physical'] as $stat): ?>
                    <td><?= (int) $player['base'][$stat] ?></td>
                <?php endforeach; ?>
                <td><?= h($player['club']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
