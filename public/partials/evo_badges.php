<?php
/** @var array $player speler uit PlayerRepository (met 'evolutions') */
foreach ($player['evolutions'] ?? [] as $evo): ?>
    <span class="badge badge-evo" title="<?= h(EvolutionRepository::describe($evo)) ?>">evo · <?= h($evo['name']) ?></span>
<?php endforeach;
