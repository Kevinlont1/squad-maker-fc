<?php
/**
 * Eén stat-cel: waarde inclusief evo's, gemarkeerd als een evo 'm verhoogd heeft.
 * @var array $player speler uit PlayerRepository (met 'boosts' en 'base')
 * @var string $stat bv. 'pace'
 */
$boost = $player['boosts'][$stat] ?? 0;
?>
<?php if ($boost): ?>
    <td class="stat-boosted" title="Basis <?= (int) $player['base'][$stat] ?>, evo <?= sprintf('%+d', $boost) ?>"><?= (int) $player[$stat] ?><small><?= sprintf('%+d', $boost) ?></small></td>
<?php else: ?>
    <td><?= (int) $player[$stat] ?></td>
<?php endif; ?>
