<?php
/**
 * Tabel met evo's die een kaart hierna kan doen (evo-chain).
 * @var array[] $rows uit EvoChain::nextOptions()
 * @var array $final de kaart vóór deze evo's
 * @var array<string, string> $statLabels veld => label
 * @var callable $chainUrl fn(int[] $slots): string
 * @var int[] $chainSlots
 */
?>
<div class="table-wrap">
    <table class="players-table">
        <thead><tr><th>Evolution</th><th>OVR daarna</th><th>Stats</th><th>Extra</th><th>Eisen</th><th>Starten kan tot</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($rows as $option): ?>
            <?php $evo = $option['evo']; $enrollEnd = $evo['enroll_ends_at'] ?: $evo['ends_at']; ?>
            <tr>
                <td class="player-name">
                    <a href="<?= url('/evolution_ea.php') ?>?slot=<?= (int) $evo['slot_id'] ?>"><?= h($evo['name']) ?></a>
                    <?php if ($evo['repeatable']): ?><span class="badge" title="Herhaalbaar">herhaalbaar</span><?php endif; ?>
                    <div class="dim"><?= h($evo['category'] ?? '') ?></div>
                </td>
                <td class="<?= $option['gain'] > 0 ? 'stat-boosted' : 'dim' ?>"><?= (int) $option['after']['overall_rating'] ?><?php if ($option['gain'] > 0): ?><small>+<?= (int) $option['gain'] ?></small><?php endif; ?></td>
                <td class="chain-stat-gains">
                    <?php foreach ($statLabels as $stat => $label): ?>
                        <?php $diff = $option['after'][$stat] - $final[$stat]; ?>
                        <?php if ($diff > 0): ?><span><?= $label ?> +<?= $diff ?></span><?php endif; ?>
                    <?php endforeach; ?>
                    <?php if ($option['stat_gain'] <= 0): ?><span class="dim">–</span><?php endif; ?>
                </td>
                <td>
                    <?php foreach ($option['new_positions'] as $position): ?><span class="badge badge-primary">+<?= h($position) ?></span><?php endforeach; ?>
                    <?php foreach ($option['extras'] as $extra): ?><span class="badge badge-evo"><?= h($extra) ?></span><?php endforeach; ?>
                    <?php if (!$option['new_positions'] && !$option['extras']): ?><span class="dim">–</span><?php endif; ?>
                </td>
                <td>
                    <?php if ($option['sure']): ?>
                        <span class="badge badge-primary">voldoet</span>
                    <?php else: ?>
                        <span class="badge badge-starter" title="Niet te controleren: <?= h(implode(', ', $option['unknown'])) ?>">controleren</span>
                    <?php endif; ?>
                </td>
                <td class="dim"><?= $enrollEnd ? h(date('d-m-Y', strtotime($enrollEnd))) : '–' ?></td>
                <td class="actions"><a class="btn btn-small" href="<?= h($chainUrl([...$chainSlots, (int) $evo['slot_id']])) ?>">+ Toevoegen</a></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
