<?php
/**
 * Tabel met spelers die aan een EA-evolution voldoen.
 * @var array[] $candidates uit EaEvolutionRepository::candidates()
 * @var int $evoSlotId de evolution
 * @var array<string, array|true> $previews EA-kaart-ID => preview (of true als alleen bekend is dát hij er is)
 */
$previews ??= [];
?>
<div class="table-wrap">
    <table class="players-table">
        <thead><tr><th>Speler</th><th>OVR</th><th>Verwacht OVR</th><th>Exact (EA)</th><th>Posities</th><th>PAC</th><th>SHO</th><th>PAS</th><th>DRI</th><th>DEF</th><th>PHY</th><th>Club</th></tr></thead>
        <tbody>
        <?php foreach ($candidates as $candidate): ?>
            <?php
            $player = $candidate['player'];
            $eaId = (string) $player['ea_item_id'];
            $preview = $previews[$eaId] ?? null;
            $detailUrl = url('/evolution_ea.php') . '?slot=' . (int) $evoSlotId . '&item=' . rawurlencode($eaId) . '#resultaat';
            ?>
            <tr>
                <td class="player-name">
                    <a href="<?= url('/player_form.php') ?>?id=<?= (int) $player['id'] ?>"><?= h($player['name']) ?></a>
                    <?php if (!empty($player['ea_evolved'])): ?><span class="badge badge-ea-evo">EA-evo</span><?php endif; ?>
                    <?php if (!empty($player['is_loan'])): ?><span class="badge">leen</span><?php endif; ?>
                </td>
                <td class="rating"><?= (int) $player['base']['overall_rating'] ?></td>
                <td class="<?= $candidate['gain'] > 0 ? 'stat-boosted' : 'dim' ?>"><?= (int) $candidate['expected'] ?><?php if ($candidate['gain'] > 0): ?><small>+<?= (int) $candidate['gain'] ?></small><?php endif; ?></td>
                <td>
                    <?php if (is_array($preview)): ?>
                        <?php $exactGain = $preview['final']['overall_rating'] - (int) $player['base']['overall_rating']; ?>
                        <a class="stat-boosted" href="<?= h($detailUrl) ?>" title="Bekijk de kaart per level"><?= (int) $preview['final']['overall_rating'] ?><small><?= sprintf('%+d', $exactGain) ?></small></a>
                    <?php elseif ($preview === true): ?>
                        <a href="<?= h($detailUrl) ?>">bekijk</a>
                    <?php else: ?>
                        <form method="post" action="<?= url('/evolution_preview.php') ?>" class="js-busy inline-form">
                            <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                            <input type="hidden" name="slot" value="<?= (int) $evoSlotId ?>">
                            <input type="hidden" name="item" value="<?= h($eaId) ?>">
                            <button type="submit" name="action" value="fetch" class="btn btn-small btn-inline" data-busy-text="Ophalen..." title="Vraagt EA's exacte resultaat op (±3 sec, Chrome met de EA webapp moet open staan)">Bekijk exact</button>
                        </form>
                    <?php endif; ?>
                </td>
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
