<?php
/**
 * Voorkant van een spelerskaart in het ontwerp van de kaartsoort (CardStyle).
 * @var array $player speler uit PlayerRepository::all()
 * @var bool|null $cardLarge true = grote versie (in de detailweergave)
 * @var bool|null $cardShowBoosts true = toon "+N" bij stats met een boost ($player['boosts'])
 * @var array|null $cardLabels andere statnamen, bv. DIV/HAN/... voor keepers
 * @var bool|null $cardMini true = kleine versie voor op het veld (opstelling)
 */
$cardStyle = CardStyle::for($player);
$cardStatLabels = $cardLabels ?? ['pace' => 'PAC', 'shooting' => 'SHO', 'passing' => 'PAS', 'dribbling' => 'DRI', 'defending' => 'DEF', 'physical' => 'PHY'];
?>
<div class="fut-card fut-<?= h($cardStyle['key']) ?><?= $cardStyle['rare'] ? ' is-rare' : '' ?><?= !empty($cardLarge) ? ' fut-card-large' : '' ?><?= !empty($cardMini) ? ' fut-card-mini' : '' ?>"
     <?= $cardStyle['hue'] !== null ? 'style="--card-hue: ' . (int) $cardStyle['hue'] . '"' : '' ?>>
    <span class="fut-shine" aria-hidden="true"></span>
    <div class="fut-top">
        <div class="fut-rating">
            <strong><?= (int) $player['overall_rating'] ?></strong>
            <span><?= h($player['primary_position']) ?></span>
        </div>
        <?php if (!empty($player['always_starter'])): ?><span class="fut-flag" title="Altijd in de basis">&starf;</span><?php endif; ?>
    </div>
    <div class="fut-name"><?= h($player['name']) ?></div>
    <?php if (empty($cardMini)): ?><div class="fut-type"><?= h($cardStyle['label']) ?></div><?php endif; ?>
    <dl class="fut-stats">
        <?php foreach ($cardStatLabels as $stat => $label): ?>
            <div<?= !empty($player['boosts'][$stat]) ? ' class="is-boosted" title="' . (!empty($cardShowBoosts) ? 'Door de evo' : 'Met geplande evo') . ' ' . sprintf('%+d', $player['boosts'][$stat]) . '"' : '' ?>>
                <dt><?= $label ?></dt><dd><?= (int) $player[$stat] ?><?php if (!empty($cardShowBoosts) && !empty($player['boosts'][$stat])): ?><small><?= sprintf('%+d', $player['boosts'][$stat]) ?></small><?php endif; ?></dd>
            </div>
        <?php endforeach; ?>
    </dl>
</div>
