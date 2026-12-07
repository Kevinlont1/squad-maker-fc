<?php
/**
 * Eén stat-cel: waarde inclusief evo's, gemarkeerd als een evo 'm verhoogd heeft.
 * Zonder evo krijgt de waarde een kleur naar niveau (zoals op een FUT-kaart).
 * @var array $player speler uit PlayerRepository (met 'boosts' en 'base')
 * @var string $stat bv. 'pace'
 */
$boost = $player['boosts'][$stat] ?? 0;
$value = (int) $player[$stat];
$tier = match (true) {
    $value >= 85 => 'stat-elite',
    $value >= 75 => 'stat-good',
    $value >= 65 => 'stat-ok',
    default => 'stat-low',
};
?>
<?php if ($boost): ?>
    <td class="stat stat-boosted" title="Basis <?= (int) $player['base'][$stat] ?>, evo <?= sprintf('%+d', $boost) ?>"><?= $value ?><small><?= sprintf('%+d', $boost) ?></small></td>
<?php else: ?>
    <td class="stat <?= $tier ?>"><?= $value ?></td>
<?php endif; ?>
